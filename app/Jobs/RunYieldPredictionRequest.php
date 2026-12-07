<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use App\Services\Prediction\SeasonYield;
use App\Support\YieldModelClimateWindow;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manuscript – Naicel (2026-10-08), Phase 5: runs one requested rice-yield prediction (the Python model) and stores the
 * result on the request. It always runs on the analytics queue (TC-MYP-005), so no page waits for the model.
 */
class RunYieldPredictionRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $requestId) {}

    /**
     * TC-MYP-005 (2026-12-07): always a queued job, also from a page. It used to run inside the web process after the
     * response (app()->terminating), which kept a PHP worker busy and could not be watched or retried. The queue worker
     * (scripts/iclimate-services.ps1, `queue:work --queue=analytics,...`) picks it up; the request goes queued ->
     * processing -> done (or failed), and the page follows each change (PredictionChanged + the status poll).
     */
    public static function start(YieldPredictionRequest $request): void
    {
        self::dispatch($request->getKey())
            ->onConnection((string) config('services.farming_ai.queue_connection', 'database'))
            ->onQueue((string) config('services.farming_ai.queue', 'analytics'))
            ->afterCommit();
    }

    public function handle(
        RiceYieldPredictionService $model,
        SeasonYield $seasonYield,
        ?\App\Services\Prediction\YieldLocalAdjustment $localAdjustment = null,
        ?\App\Services\Prediction\YieldFarmTypeAdjustment $farmTypeAdjustment = null,
    ): void {
        $localAdjustment ??= app(\App\Services\Prediction\YieldLocalAdjustment::class);
        $farmTypeAdjustment ??= app(\App\Services\Prediction\YieldFarmTypeAdjustment::class);
        $request = YieldPredictionRequest::query()->find($this->requestId);
        if ($request === null || $request->status !== YieldPredictionRequest::QUEUED) {
            return;
        }

        $request->forceFill(['status' => YieldPredictionRequest::PROCESSING])->save();

        try {
            $user = $request->scope === YieldPredictionRequest::SCOPE_FARM ? User::query()->with('farmerProfile')->find($request->user_id) : null;
            $target = CarbonImmutable::parse($request->target_month);
            $area = $request->area_hectares !== null ? (float) $request->area_hectares : null;

            // No model passes the gate: the labelled baseline estimate (an average of past seasons) instead of the model.
            if (\App\Services\Prediction\YieldModelGate::usesBaseline()) {
                $this->finishWithBaseline($request, $target, $area);

                return;
            }

            $result = $model->predictForUser($target, $request->farm_type, $area, $user);
            $yield = $result['yield_tons_per_hectare'] ?? $result['predicted_yield'] ?? null;

            if (! ($result['success'] ?? false) || ! is_numeric($yield)) {
                if (($result['availability'] ?? null) === 'withheld') {
                    // This input is outside what the model was checked on: the baseline estimate instead.
                    $this->finishWithBaseline($request, $target, $area);

                    return;
                }

                $missing = $result['missing_inputs'] ?? [];
                if ($missing !== []) {
                    $window = rescue(fn (): array => YieldModelClimateWindow::features($target), [], false);
                    $thisMonth = CarbonImmutable::now('Asia/Manila')->format('Y-m');
                    $missingMonths = array_values(array_unique(array_merge(
                        (array) ($window['missing_months'] ?? []),
                        (array) ($window['seasonal_missing_months'] ?? []),
                    )));
                    $hasPastMissing = collect($missingMonths)->contains(fn (string $m): bool => $m < $thisMonth);

                    if ($hasPastMissing && ! app()->runningUnitTests()) {
                        rescue(static function (): void {
                            Artisan::call('iclimate:fetch-climate-archive');
                            YieldModelClimateWindow::forget();
                        }, null, false);

                        $result = $model->predictForUser($target, $request->farm_type, $area, $user);
                        $yield = $result['yield_tons_per_hectare'] ?? $result['predicted_yield'] ?? null;
                    } elseif ($hasPastMissing) {
                        rescue(static fn () => Artisan::queue('iclimate:fetch-climate-archive'), null, false);
                    }
                }
            }

            if (! ($result['success'] ?? false) || ! is_numeric($yield)) {
                $missing = $result['missing_inputs'] ?? [];
                $window = $missing !== [] ? rescue(fn (): array => YieldModelClimateWindow::features($target), [], false) : [];
                $thisMonth = CarbonImmutable::now('Asia/Manila')->format('Y-m');
                $missingMonths = array_values(array_unique(array_merge(
                    (array) ($window['missing_months'] ?? []),
                    (array) ($window['seasonal_missing_months'] ?? []),
                )));
                $hasFutureMissing = collect($missingMonths)->contains(fn (string $m): bool => $m >= $thisMonth);

                if ($hasFutureMissing && config('queue.default') !== 'sync') {
                    rescue(static fn () => Artisan::queue('iclimate:refresh-predictions'), null, false);
                }

                Log::warning('Yield prediction did not produce a result.', [
                    'request_id' => $request->getKey(),
                    'missing_inputs' => $missing,
                    'missing_months' => $missingMonths,
                    'api_error' => $result['api_error'] ?? null,
                ]);

                $this->markFailed($request, $missing !== []
                    ? __('yield_request.preparing_weather')
                    : __('yield_request.unavailable_retry'));

                return;
            }

            $modelValue = round((float) $yield, 2);
            $adjustment = $localAdjustment->forRequest(
                $request->barangay,
                $request->farm_type,
                $request->season,
                $modelValue,
            );
            $farmTypeAdj = $farmTypeAdjustment->forRequest(
                $request->farm_type,
                $request->season,
                $adjustment['adjusted_yield'],
            );
            $finalYield = $farmTypeAdj['adjusted_yield'];

            $described = $seasonYield->describe($finalYield, (int) $target->month);
            $request->forceFill([
                'status' => YieldPredictionRequest::DONE,
                'predicted_yield' => $finalYield,
                'total_tons' => $area !== null ? round($finalYield * $area, 2) : null,
                'historical_average' => $described['usual'],
                'impact_level' => match ($described['compare']) {
                    'above' => 'Favorable',
                    'below' => 'At Risk',
                    'typical' => 'Normal',
                    default => null,
                },
                'details' => array_filter([
                    'low' => $result['predicted_yield_low'] ?? $result['low'] ?? null,
                    'high' => $result['predicted_yield_high'] ?? $result['high'] ?? null,
                    'reasons' => $result['reasons'] ?? null,
                    'shap_contributions' => $result['shap_contributions'] ?? null,
                    'uncertainty' => $result['uncertainty'] ?? null,
                    'confidence' => $result['confidence'] ?? $result['prediction_confidence'] ?? null,
                    'source' => $result['source_name'] ?? null,
                    'prediction_source' => $result['prediction_source'] ?? $result['model_source'] ?? null,
                    'fallback' => (bool) ($result['fallback'] ?? $result['api_fallback_used'] ?? false),
                    'forecast_hash' => YieldPredictionRequest::forecastHash($result['weather']['predictions'] ?? null),
                    'model_value' => $adjustment['model_value'],
                    'factor' => $adjustment['factor'],
                    'record_count' => $adjustment['record_count'],
                    'seasons_used' => $adjustment['seasons_used'],
                    'farm_type_model_value' => $farmTypeAdj['model_value'],
                    'farm_type_factor' => $farmTypeAdj['factor'],
                    'farm_type_basis' => $farmTypeAdj['basis'],
                    'farm_type_source' => $farmTypeAdj['source'],
                ], fn ($v) => $v !== null),
                'error' => null,
                'completed_at' => now(),
            ])->save();
            $this->forgetFarmerDashboard($request);
        } catch (Throwable $e) {
            Log::warning('Requested yield prediction failed.', ['request_id' => $request->getKey(), 'message' => $e->getMessage()]);
            $this->markFailed($request, 'The rice-yield model could not be reached. Please try again later.');
        }
    }

    /**
     * Saves the baseline estimate (YieldBaselineEstimate) as the request's result, labelled as an average of past
     * seasons. It has no "usual" comparison or outlook: it is itself the usual yield.
     */
    private function finishWithBaseline(YieldPredictionRequest $request, CarbonImmutable $target, ?float $area): void
    {
        $baseline = app(\App\Services\Prediction\YieldBaselineEstimate::class)
            ->estimate((string) $request->season, $target, $request->barangay, $request->farm_type, $area);
        if ($baseline === null) {
            $this->markFailed($request, __('yield_request.baseline.unavailable'));

            return;
        }

        $request->forceFill([
            'status' => YieldPredictionRequest::DONE,
            'predicted_yield' => $baseline['t_ha'],
            'total_tons' => $baseline['total_tons'],
            'historical_average' => null,
            'impact_level' => null,
            'details' => [
                'method' => \App\Services\Prediction\YieldBaselineEstimate::METHOD,
                'low' => $baseline['low'],
                'high' => $baseline['high'],
                'baseline' => \Illuminate\Support\Arr::except($baseline, ['label']),
                'prediction_source' => 'baseline',
            ],
            'error' => null,
            'completed_at' => now(),
        ])->save();
        $this->forgetFarmerDashboard($request);
    }

    /** TC-FDB-009: the farmer's Home shows this farm's latest stored estimate, so its cached copy is dropped. */
    private function forgetFarmerDashboard(YieldPredictionRequest $request): void
    {
        if ($request->scope !== YieldPredictionRequest::SCOPE_FARM) {
            return;
        }
        rescue(function () use ($request): void {
            $user = User::query()->find($request->user_id);
            if ($user !== null) {
                \App\Services\Analytics\FarmerDashboardService::forgetCached($user);
            }
        }, null, false);
    }

    private function markFailed(YieldPredictionRequest $request, string $reason): void
    {
        $request->forceFill(['status' => YieldPredictionRequest::FAILED, 'error' => $reason, 'completed_at' => now()])->save();
    }
}
