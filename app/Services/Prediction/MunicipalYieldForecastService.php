<?php

namespace App\Services\Prediction;

use App\Jobs\PrepareMunicipalYieldForecast;
use App\Models\FarmerProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Support\InteractiveRequest;
use App\Services\Prediction\PredictionReadMode;
use Throwable;

/**
 * The municipality-wide expected-yield forecast shown for All of Lian.
 *
 * This deliberately does not read farmer dashboard estimates. It runs the
 * same deployed rice-yield model with municipality-level inputs (including
 * the recorded average area used by PredictionEngine when no farmer is
 * supplied), then stores the successful result for the page and warm command.
 */
final class MunicipalYieldForecastService
{
    private const CACHE_PREFIX = 'predictions:municipal-yield:';
    private const FAILURE_PREFIX = 'predictions:municipal-yield-failure:';
    private const LOCK_PREFIX = 'predictions:municipal-yield-lock:';
    private const FRESH_HOURS = 24;

    public function __construct(
        private readonly RiceYieldPredictionService $riceYield,
        private readonly SeasonYield $seasonYield,
    ) {}

    /** @return array<string, mixed> */
    public function current(CarbonImmutable $now): array
    {
        $target = \App\Support\RiceSeason::harvestMonth($now);   // this season's harvest month, as the farm estimates
        $key = self::cacheKey($target);
        $base = ['season' => $this->seasonYield->seasonLabel($now), 'source' => 'municipal_model'];
        $cached = Cache::get($key);

        if (is_array($cached) && is_numeric($cached['yield'] ?? null)) {
            $ranAt = isset($cached['ran_at']) ? CarbonImmutable::parse((string) $cached['ran_at']) : null;
            $stale = $ranAt === null || $ranAt->lt($now->subHours(self::FRESH_HOURS));
            if ($stale && ! is_array(Cache::get(self::failureKey($target)))) {
                $this->queueFor($target);
            }

            return $base + $cached + ['stale' => $stale];
        }

        if (is_array($failure = Cache::get(self::failureKey($target)))) {
            return $base + ['state' => 'error'] + self::failureReason($failure);
        }

        $this->queueFor($target);

        return $base + [
            'state' => 'loading',
            'reason' => __('farmer.predictions.yield_model_preparing'),
        ];
    }

    /** Run the shared production model and save only a successful result. */
    public function prepare(CarbonImmutable $target): array
    {
        $target = $target->startOfMonth();
        $key = self::cacheKey($target);
        $startedAt = microtime(true);
        $outcome = 'error';

        try {
            $prediction = $this->riceYield->predictForUser(
                $target,
                FarmerProfile::FARM_TYPE_RAINFED,
                $this->riceYield->municipalityArea(),
                null,
                [],
            );

            if (($prediction['success'] ?? false) !== true || ! is_numeric($prediction['yield_tons_per_hectare'] ?? null)) {
                $this->recordFailure($target, $prediction['api_error'] ?? null, $prediction['missing_inputs'] ?? []);

                return ['state' => 'error'];
            }

            $ranAt = CarbonImmutable::now('Asia/Manila');
            $result = [
                'state' => 'ok',
                'yield' => round((float) $prediction['yield_tons_per_hectare'], 2),
                'usual' => $this->seasonYield->usual($target->month),
                'ran_at' => $ranAt->toIso8601String(),
                'model' => $prediction['model'] ?? 'Random Forest',
                'model_source' => $prediction['model_source'] ?? null,
                'model_version' => $prediction['model_version'] ?? null,
                'area_hectares' => $prediction['farm_area_hectares'] ?? null,
                'input_sources' => $prediction['input_sources'] ?? [],
            ];
            $result += $this->comparison($result['yield'], $result['usual'], $target->month);
            Cache::forever($key, $result);
            Cache::forget(self::failureKey($target));
            $outcome = 'ready';

            return $result;
        } catch (Throwable $exception) {
            $this->recordFailure($target, $exception->getMessage(), []);

            return ['state' => 'error'];
        } finally {
            Log::info('Municipal rice-yield forecast timing.', [
                'target_month' => $target->format('Y-m'),
                'outcome' => $outcome,
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 1),
            ]);
            Cache::forget(self::lockKey($target));
        }
    }

    public function queueFor(CarbonImmutable $target): void
    {
        $target = $target->startOfMonth();
        $lock = self::lockKey($target);
        if (! Cache::add($lock, true, now()->addMinutes(10))) {
            return;
        }

        if (InteractiveRequest::isPageRequest()) {
            $pending = true;
            app()->terminating(function () use ($target, $lock, &$pending): void {
                if (! $pending) {
                    return;
                }
                $pending = false;
                $readOnly = app(PredictionReadMode::class);
                $readOnly->enter();
                try {
                    rescue(fn () => $this->prepare($target), fn () => null);
                } finally {
                    $readOnly->leave();
                    Cache::forget($lock);
                }
            });

            return;
        }

        try {
            PrepareMunicipalYieldForecast::dispatch($target->toDateString())
                ->onConnection((string) config('services.farming_ai.queue_connection', 'database'))
                ->onQueue((string) config('services.farming_ai.queue', 'analytics'));
        } catch (Throwable $exception) {
            Cache::forget($lock);
            throw $exception;
        }
    }

    /** Read-only response for the lightweight card endpoint. Never queues or runs inference. */
    public function status(CarbonImmutable $now): array
    {
        $target = \App\Support\RiceSeason::harvestMonth($now);
        $cached = Cache::get(self::cacheKey($target));
        if (is_array($cached) && is_numeric($cached['yield'] ?? null)) {
            $ranAt = isset($cached['ran_at']) ? CarbonImmutable::parse((string) $cached['ran_at']) : null;
            $stale = $ranAt === null || $ranAt->lt($now->subHours(self::FRESH_HOURS));
            $refreshFailed = is_array(Cache::get(self::failureKey($target)));

            return [
                'status' => 'ready',
                'yield' => (float) $cached['yield'],
                'unit' => 't/ha',
                'generated_at' => $cached['ran_at'] ?? null,
                'stale' => $stale,
                'refreshing' => $stale && ! $refreshFailed,
            ];
        }

        if (is_array($failure = Cache::get(self::failureKey($target)))) {
            $why = self::failureReason($failure);

            return ['status' => 'unavailable', 'message' => $why['reason'], 'needs_climate' => $why['needs_climate'], 'missing_climate_months' => $why['missing_climate_months']];
        }

        return ['status' => 'preparing', 'message' => __('farmer.predictions.yield_model_preparing')];
    }

    /** @return array<string, mixed>|null */
    public function cached(CarbonImmutable $target): ?array
    {
        $value = Cache::get(self::cacheKey($target->startOfMonth()));

        return is_array($value) ? $value : null;
    }

    public static function invalidateMonth(int $year, int $month): void
    {
        $target = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Manila');
        Cache::forget(self::cacheKey($target));
        Cache::forget(self::failureKey($target));
    }

    public static function invalidateCurrent(): void
    {
        $now = CarbonImmutable::now('Asia/Manila');
        self::invalidateMonth($now->year, $now->month);
    }

    private static function cacheKey(CarbonImmutable $target): string
    {
        return self::CACHE_PREFIX.$target->format('Y-m');
    }

    private static function failureKey(CarbonImmutable $target): string
    {
        return self::FAILURE_PREFIX.$target->format('Y-m');
    }

    private static function lockKey(CarbonImmutable $target): string
    {
        return self::LOCK_PREFIX.$target->format('Y-m');
    }

    /** @return array{compare: ?string, compare_label: ?string} */
    private function comparison(float $yield, ?float $usual, int $month): array
    {
        if ($usual === null || $usual <= 0) {
            return ['compare' => null, 'compare_label' => null];
        }

        $described = $this->seasonYield->describe($yield, $month);

        return [
            'compare' => $described['compare'],
            'compare_label' => $described['compare_label'],
        ];
    }

    private function recordFailure(CarbonImmutable $target, mixed $error, array $missing): void
    {
        // Missing climate inputs are named by the months they need (observed months that are over; none is made up),
        // so the Forecast page can say which months to add instead of "temporarily unavailable".
        $climateMonths = array_intersect($missing, self::climateInputs()) === [] ? [] : self::missingClimateMonths($target);
        Log::warning('Municipal rice-yield forecast was not produced.', [
            'target_month' => $target->format('Y-m'),
            'reason' => $error,
            'missing_inputs' => $missing,
            'missing_climate_months' => $climateMonths,
        ]);
        // A failure is short-lived so a later data/model recovery is retried.
        Cache::put(self::failureKey($target), ['at' => now()->toIso8601String(), 'missing_inputs' => array_values($missing),
            'missing_climate_months' => $climateMonths], now()->addMinutes(30));
    }

    /** RF v2's required weather inputs: all from the target month's own stored weather forecast (PredictionEngine). */
    private const CLIMATE_INPUTS_V2 = ['rainfall', 'tmax', 'tmin', 'rh'];

    /** @return list<string> the configured model's required inputs that depend on climate data */
    private static function climateInputs(): array
    {
        return PredictionEngine::usesV2Model() ? self::CLIMATE_INPUTS_V2 : self::CLIMATE_INPUTS;
    }

    /** The earlier model's inputs that come from the monthly climate history (YieldModelClimateWindow). */
    private const CLIMATE_INPUTS = ['previous_rainfall', 'previous_temp', 'previous_humidity', 'previous_wind_speed',
        'rainfall_6m', 'temp_3m', 'temp_6m', 'seasonal_rainfall', 'seasonal_temp'];

    /**
     * RF v2: the target month itself. Earlier model: months (Y-m) before the target that have no usable climate record: no entered Climate Record, no station month,
     * no archive month, and over already (so a forecast may not stand in).
     *
     * @return list<string>
     */
    private static function missingClimateMonths(CarbonImmutable $target): array
    {
        if (PredictionEngine::usesV2Model()) {
            return [$target->format('Y-m')];          // v2 reads no earlier months: only the target month's weather is missing
        }

        return rescue(function () use ($target): array {
            $window = \App\Support\YieldModelClimateWindow::features($target, []);
            $months = array_merge($window['missing_months'], $window['seasonal_missing_months']);

            return collect($months)->reject(fn (string $m): bool => $m === $target->format('Y-m'))->unique()->sort()->values()->all();
        }, [], false);
    }

    /**
     * The failure in words for the Forecast page: which climate months are missing, or the general "unavailable".
     * Months that are over need recorded values (Climate Records: needs_climate); months that are not over yet need the
     * stored monthly weather forecast (iclimate:refresh-predictions prepares it).
     *
     * @param  array<string, mixed>|null  $failure
     * @return array{reason: string, needs_climate: bool, missing_climate_months: list<string>, missing_forecast_months: list<string>}
     */
    private static function failureReason(?array $failure): array
    {
        $months = collect($failure['missing_climate_months'] ?? []);
        if ($months->isEmpty()) {
            return ['reason' => __('farmer.predictions.yield_unavailable'), 'needs_climate' => false, 'missing_climate_months' => [], 'missing_forecast_months' => []];
        }
        $thisMonth = CarbonImmutable::now('Asia/Manila')->format('Y-m');
        [$future, $past] = $months->partition(fn (string $m): bool => $m >= $thisMonth);
        $list = function ($months): string {
            $names = $months->values()->map(fn (string $m): string => CarbonImmutable::parse($m.'-01')->locale(app()->getLocale())->translatedFormat('F Y'));

            return $names->count() > 1 ? $names->slice(0, -1)->implode(', ').' '.(app()->getLocale() === 'fil' ? 'at' : 'and').' '.$names->last() : (string) $names->first();
        };
        $reason = collect([
            __('farmer.predictions.yield_needs_climate'),
            $past->isNotEmpty() ? __('farmer.predictions.yield_needs_observed', ['months' => $list($past)]) : null,
            $future->isNotEmpty() ? __('farmer.predictions.yield_needs_forecast', ['months' => $list($future)]) : null,
        ])->filter()->implode(' ');

        return ['reason' => $reason, 'needs_climate' => $past->isNotEmpty(), 'missing_climate_months' => $past->values()->all(), 'missing_forecast_months' => $future->values()->all()];
    }
}
