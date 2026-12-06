<?php

namespace App\Http\Controllers;

use App\Enums\PredictionType;
use App\Http\Requests\WeatherPredictionRequest;
use App\Models\AnalyticsRun;
use App\Models\RiceProduction;
use App\Models\User;
use App\Services\Analytics\AnalyticsDispatcher;
use App\Services\Prediction\PredictionDateValidator;
use App\Services\Prediction\MunicipalYieldForecastService;
use App\Services\Prediction\PredictionOrchestrator;
use App\Services\Prediction\ShortTermOutlookService;
use App\Services\Weather\FarmerDashboardWeatherService;
use App\Services\Weather\MonthlyWeatherCalendarService;
use App\Services\WeatherApiService;
use App\Support\LianBarangays;
use App\Support\MaoLanguage;
use App\Support\MaoScope;
use App\Support\PredictionWording;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;

class WeatherPredictionController extends Controller
{
    private const LIAN_MUNICIPAL_PREVIEW_LABEL = 'Lian, Batangas municipal preview';

    /**
     * One Predictions page for every role (2026-10), from saved data only:
     *   - weather: [This Week] = days 1–7 or [Next 2 Weeks] = days 1–14 of the stored daily forecast (DailyForecastService);
     *     days it does not reach are "Tantiya" from the monthly model;
     *   - yield: this season's expected yield (auto-detected season). A farmer sees their own stored estimate (farm area
     *     and type from the profile); MAO and IT see the trained municipality model for All of Lian, or saved farmer
     *     estimates when a barangay filter is selected.
     * Farmers read words (no millimetres); MAO and IT also see numbers. MAO can pick a barangay; IT can open the
     * technical details. No date or month picker, no provider call, no model run.
     */
    public function index(Request $request, \App\Services\Weather\DailyForecastService $daily, \App\Services\Prediction\SeasonYield $seasonYield, \App\Services\Analytics\FarmerDashboardService $farmerHome, MunicipalYieldForecastService $municipalYield): View
    {
        $user = $request->user();
        $role = $user->role;
        if ($role === User::ROLE_MAO) {
            app()->setLocale(MaoLanguage::of($user));
        }
        $range = $request->query('range') === '2weeks' ? '2weeks' : 'week';

        $scopedBarangays = $role === User::ROLE_MAO ? MaoScope::barangays($user) : null;
        $requestedBarangay = LianBarangays::canonicalName(is_string($request->query('barangay')) ? $request->query('barangay') : null);
        if ($scopedBarangays !== null) {
            $requestedBarangay = $requestedBarangay !== null && in_array($requestedBarangay, $scopedBarangays, true)
                ? $requestedBarangay
                : (count($scopedBarangays) === 1 ? $scopedBarangays[0] : null);
        }

        $barangay = match ($role) {
            User::ROLE_FARMER => $user->registeredBarangay(),
            User::ROLE_MAO => $requestedBarangay,
            default => null,
        };

        $profile = $role === User::ROLE_FARMER ? $user->farmerProfile : null;
        $forecast = $daily->forLocation($barangay, $range === '2weeks' ? 14 : 7);

        return view('weather-predictions.index', [
            'role' => $role,
            'isFarmer' => $role === User::ROLE_FARMER,
            'maoScoped' => $scopedBarangays !== null,
            'range' => $range,
            'barangay' => $barangay,
            'barangays' => $role === User::ROLE_MAO ? ($scopedBarangays ?? LianBarangays::all()) : [],
            'forecast' => $forecast,
            // Farmers (2026-10): one plain answer for the week at the top, and one word per day.
            'plain' => $role === User::ROLE_FARMER ? self::plainForecast($forecast) : null,
            'yield' => $role === User::ROLE_FARMER
                ? $farmerHome->seasonEstimate($user)
                : ($barangay === null ? $municipalYield->current(CarbonImmutable::now('Asia/Manila')) : $this->averageEstimate($barangay, $seasonYield)),
            'profileFarm' => $profile ? [
                'area' => (float) ($profile->farm_area ?? 0) > 0 ? (float) $profile->farm_area : null,
                'type' => $profile->farm_type ? __('farmer.my_farm.water.'.strtolower((string) $profile->farm_type)) : null,
            ] : null,
            'technical' => null,
            // SQA 2026-12-05 (TC-WPR-001): staff see the monthly rainfall and temperature outlook, labelled as a prediction.
            ...($role === User::ROLE_MAO ? $this->monthlyOutlook() : ['weatherCalendar' => null, 'monthlyOutlook' => null]),
            // Farmer – Naicel (2026-10): yesterday's forecast to ask the farmer about, once; null when answered or not saved.
            'forecastSurvey' => $role === User::ROLE_FARMER ? rescue(fn () => app(\App\Services\Weather\WeatherFeedbackService::class)->pendingDailyPrompt($user), null, false) : null,
        ]);
    }

    /**
     * This month's outlook (MonthlyWeatherOutlookService) from the prepared monthly forecast only: a page request never
     * trains the model (ReadPreparedPredictionsOnly), so a month that is not prepared yet shows the historical
     * Ambulong figures and says the estimate is not available, instead of waiting or guessing.
     *
     * @return array{weatherCalendar: array<string, mixed>|null, monthlyOutlook: array<string, mixed>|null}
     */
    private function monthlyOutlook(): array
    {
        $month = \App\Support\BusinessClock::now()->toImmutable()->startOfMonth();
        $prediction = rescue(fn () => app(PredictionOrchestrator::class)->preparedMonthlyWeatherForecasts([$month])[$month->format('Y-m')] ?? null, null, true);

        return rescue(function () use ($month, $prediction): array {
            $calendar = app(\App\Services\Weather\MonthlyWeatherCalendarService::class)->build($month, null, $prediction);

            return ['weatherCalendar' => $calendar, 'monthlyOutlook' => app(\App\Services\Weather\MonthlyWeatherOutlookService::class)->build($calendar)];
        }, ['weatherCalendar' => null, 'monthlyOutlook' => null], true);
    }

    /**
     * Farmers: the week in one sentence (tone good / careful / bad / none, an icon, a headline and what to do) from the
     * first 7 days, plus one everyday word and icon per shown day. Heavy rain or strong wind on any day wins; otherwise
     * rain on most days is good for planting, and no rain at all is a careful week (hot when a day reaches 35 °C).
     *
     * @param  array<string, mixed>  $forecast  DailyForecastService::forLocation()
     * @return array{answer: array<string, string>, days: array<int, array{word: string, icon: string}>}
     */
    public static function plainForecast(array $forecast): array
    {
        $t = fn (string $key, array $replace = []) => __('farmer.predictions.answer.'.$key, $replace);
        $strongWind = (float) config('farmer_dashboard.strong_wind_kmh', \App\Services\Analytics\FarmerDashboardService::STRONG_WIND_KMH);
        $when = fn (int $i, CarbonImmutable $date) => match ($i) {
            0 => $t('today'),
            1 => $t('tomorrow'),
            default => $t('on_day', ['day' => $date->locale(app()->getLocale())->translatedFormat('l')]),
        };

        $days = array_map(function (array $d): array {
            if ($d['kind'] === 'none') {
                return ['word' => __('farmer.home.no_data'), 'icon' => 'info'];
            }
            $key = match (true) {
                ($d['rain_key'] ?? null) === 'heavy' => 'heavy',
                $d['wind_words'] !== null && in_array($d['icon'], ['sun', 'cloud-sun', 'weather'], true) => 'windy',
                default => $d['icon'],
            };

            return ['word' => __('farmer.predictions.words.'.$key), 'icon' => $key === 'windy' ? 'wind' : ($key === 'heavy' ? 'rain' : $d['icon'])];
        }, $forecast['days']);

        $week = array_filter(array_slice($forecast['days'], 0, 7), fn (array $d): bool => $d['kind'] !== 'none');
        $answer = fn (string $key, string $tone, string $icon, array $replace = []) => [
            'key' => $key, 'tone' => $tone, 'icon' => $icon, 'headline' => $t($key.'.headline', $replace), 'action' => $t($key.'.action'),
        ];
        if ($forecast['state'] !== 'ok' || $week === []) {
            return ['answer' => $answer('none', 'none', 'info'), 'days' => $days];
        }
        foreach ($week as $i => $d) {
            if (($d['rain_key'] ?? null) === 'heavy') {
                return ['answer' => $answer('heavy_rain', 'bad', 'storm', ['when' => $when($i, $d['date'])]), 'days' => $days];
            }
            if (($d['wind_kmh'] ?? null) !== null && $d['wind_kmh'] >= $strongWind) {
                return ['answer' => $answer('strong_wind', 'bad', 'wind', ['when' => $when($i, $d['date'])]), 'days' => $days];
            }
        }
        $rainy = count(array_filter($week, fn (array $d): bool => in_array($d['rain_key'] ?? null, ['light', 'moderate'], true)));
        $hot = max(array_map(fn (array $d): float => (float) ($d['high'] ?? 0), $week)) >= 35;   // ponytail: fixed 35 °C "hot day"

        return ['answer' => match (true) {
            $rainy === 0 && $hot => $answer('dry_hot', 'careful', 'heat'),
            $rainy === 0 => $answer('dry', 'careful', 'sun'),
            $rainy * 2 > count($week) => $answer('rainy', 'good', 'rain'),
            default => $answer('mixed', 'good', 'cloud-sun'),
        }, 'days' => $days];
    }

    public function municipalityYieldStatus(Request $request, MunicipalYieldForecastService $municipalYield): JsonResponse
    {
        abort_unless(in_array($request->user()->role, [User::ROLE_MAO], true), 403);

        return response()->json($municipalYield->status(CarbonImmutable::now('Asia/Manila')));
    }

    /**
     * MAO / IT: a barangay filter keeps the historical saved-estimate view. All of Lian is handled by the
     * municipality model service above.
     *
     * @return array<string, mixed>
     */
    private function averageEstimate(?string $barangay, \App\Services\Prediction\SeasonYield $seasonYield): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        // One saved estimate per farm (each farm in its own barangay), read with one query for the farms.
        $estimates = \App\Services\Analytics\FarmerDashboardService::storedEstimates($barangay);
        $base = ['season' => $seasonYield->seasonLabel($now)];
        if ($estimates->isEmpty()) {
            return $base + ['state' => 'nodata', 'reason' => __('farmer.predictions.yield_none_staff')];
        }
        $average = (float) $estimates->avg(fn (array $e): float => (float) ($e['yield_tons_per_hectare'] ?? $e['predicted_yield']));
        $ranAt = $estimates->pluck('ran_at')->filter()->sort()->last();

        return $base + ['state' => 'ok', 'count' => $estimates->count()]
            + $seasonYield->describe($average, \App\Support\RiceSeason::harvestMonth($now)->month)
            + ['ran_at' => $ranAt ? CarbonImmutable::parse($ranAt)->timezone('Asia/Manila') : null];
    }

    /**
     * IT only: what made the numbers — the monthly weather model's version, last run and confidence, and the active
     * rice-yield model's registered version and test metrics (RMSE, MAE, R²). A value that was never recorded says so.
     *
     * @return array<string, mixed>
     */
    private function technicalDetails(?MunicipalYieldForecastService $municipalYield = null): array
    {
        $month = \App\Support\BusinessClock::now()->toImmutable()->startOfMonth();
        $weather = rescue(fn () => app(PredictionOrchestrator::class)->preparedMonthlyWeatherForecasts([$month])[$month->format('Y-m')] ?? null, null, false);
        $model = rescue(fn () => \App\Models\MlModel::query()->where('purpose', \App\Models\MlModel::PURPOSE_RICE_YIELD)->where('is_active', true)->first(), null, false);
        $municipalRun = $municipalYield?->cached(\App\Support\RiceSeason::harvestMonth($month));
        $lastYieldRun = $municipalRun['ran_at'] ?? \App\Services\Analytics\FarmerDashboardService::storedEstimates()->pluck('ran_at')->filter()->sort()->last();

        return [
            'weather' => [
                'model' => 'Monthly weather Random Forest',
                'version' => $weather['weather_model'] ?? \App\Services\MachineLearning\MonthlyWeatherRandomForest::MODEL_VERSION,
                'last_run' => ! empty($weather['generated_at']) ? CarbonImmutable::parse($weather['generated_at'])->timezone('Asia/Manila') : null,
                'confidence' => data_get($weather, 'confidence.value'),
                'training' => ($weather['training_period']['from'] ?? null) ? $weather['training_period']['from'].' – '.$weather['training_period']['to'] : null,
                // The monthly model does not store test metrics; they are shown as not recorded rather than invented.
                'rmse' => null, 'mae' => null, 'r2' => null,
            ],
            'yield' => [
                'model' => $model?->name,
                'version' => $model?->version,
                'last_run' => $lastYieldRun ? CarbonImmutable::parse($lastYieldRun)->timezone('Asia/Manila') : null,
                'trained_at' => $model?->trained_at,
                'rmse' => $model?->rmse, 'mae' => $model?->mae, 'r2' => $model?->r2,
            ],
        ];
    }

    public function predict(
        WeatherPredictionRequest $request,
        PredictionDateValidator $dateValidator,
        AnalyticsDispatcher $analytics,
        FarmerDashboardWeatherService $sharedWeather,
    ): RedirectResponse {
        $validated = $request->validated();
        $targetDate = CarbonImmutable::parse($validated['prediction_date']);

        if ($message = $dateValidator->validate($targetDate)) {
            return back()->withErrors(['prediction_date' => $message])->withInput();
        }

        $location = $this->savedLocation($request);

        if (! $location['coordinates']) {
            return back()->withErrors([
                'prediction_date' => 'Add a valid Lian barangay to your profile before requesting a location-based prediction.',
            ])->withInput();
        }

        // Stored weather only (never calls WeatherApiService / Open-Meteo during a request).
        $stored = rescue(fn () => $sharedWeather->stored(), null, false);
        $liveWeather = $stored === null ? null : array_merge($stored, [
            'location' => $location['is_municipal_preview'] ? self::LIAN_MUNICIPAL_PREVIEW_LABEL : $location['label'],
        ]);
        $run = $analytics->dispatch('weather_prediction', [
            'prediction_type' => PredictionType::WEATHER->value,
            'target_date' => $targetDate->toDateString(),
            'location' => $location['label'],
            'barangay' => $location['barangay'],
            'live_weather' => $liveWeather,
        ], $request->user());

        return redirect()->route('weather-predictions.index', ['run' => $run->uuid]);
    }

    /**
     * Farmer-facing yield summary: expected yield, previous yield, plain
     * difference/status and one short recommendation. Built only from values
     * the backend already produced; no new prediction logic.
     *
     * @param  array<string, mixed>  $mlResult
     * @return array<string, mixed>
     */
    private function yieldSummary(array $mlResult, ?string $barangay, CarbonImmutable $targetDate, CarbonImmutable $targetMonth): array
    {
        // A missing yield is not 0 t/ha; without one there is no summary.
        if (! is_numeric($mlResult['predicted_yield'] ?? null)) {
            return [];
        }
        $expected = (float) $mlResult['predicted_yield'];
        $comparison = $barangay ? $this->yieldComparison($expected, $barangay, $targetDate) : null;
        $previous = ($comparison['has_data'] ?? false) ? (float) $comparison['prior_yield'] : null;
        $status = PredictionWording::yieldStatus($expected, $previous);

        return [
            'expected' => $expected,
            'period' => $targetMonth->format('F Y'),
            'previous' => $previous,
            'previous_year' => $comparison['year'] ?? ($targetDate->year - 1),
            'barangay' => $barangay,
            'status' => $status,
            'recommendation' => $mlResult['planting_advisory'] ?? data_get($mlResult, 'decision_support.overall_recommendation.planting'),
            'irrigation' => $mlResult['irrigation_recommendation'] ?? null,
            'risk' => PredictionWording::riskLabel($mlResult['risk_level'] ?? null),
        ];
    }

    /**
     * Compares a predicted yield against the same barangay's most recent
     * prior-year RiceProduction record, tiering the result so a meaningful
     * decrease surfaces as an actionable note rather than a bare number.
     *
     * @return array<string, mixed>
     */
    private function yieldComparison(float $currentYield, string $barangay, CarbonImmutable $targetDate): array
    {
        $lastYear = $targetDate->year - 1;
        $prior = RiceProduction::query()
            ->where('barangay', $barangay)
            ->where('year', $lastYear)
            ->whereNotNull('yield_per_hectare')
            ->orderByDesc('id')
            ->first();

        if (! $prior) {
            return [
                'has_data' => false,
                'barangay' => $barangay,
                'year' => $lastYear,
            ];
        }

        $priorYield = (float) $prior->yield_per_hectare;
        $deltaPercent = $priorYield > 0 ? round((($currentYield - $priorYield) / $priorYield) * 100, 1) : null;

        $tier = match (true) {
            $deltaPercent === null => 'unknown',
            $deltaPercent <= -15 => 'significant_decrease',
            $deltaPercent < 0 => 'minor_decrease',
            default => 'stable_or_up',
        };

        $message = match ($tier) {
            'significant_decrease' => 'Yield is trending well below '.$lastYear.' ('.$deltaPercent.'%). Review the irrigation and planting guidance above before finalizing plans.',
            'minor_decrease' => 'Yield is slightly below '.$lastYear.' ('.$deltaPercent.'%). Worth monitoring, but not yet a major concern.',
            'stable_or_up' => 'Yield is stable or improving compared to '.$lastYear.' ('.($deltaPercent >= 0 ? '+' : '').$deltaPercent.'%).',
            default => 'A prior-year record exists, but a percentage comparison could not be computed.',
        };

        return [
            'has_data' => true,
            'barangay' => $barangay,
            'year' => $lastYear,
            'prior_yield' => $priorYield,
            'current_yield' => $currentYield,
            'delta_percent' => $deltaPercent,
            'tier' => $tier,
            'message' => $message,
        ];
    }

    private function runForRequest(Request $request): ?AnalyticsRun
    {
        if (! $request->filled('run')) {
            return null;
        }

        $query = AnalyticsRun::query()
            ->where('requested_by', $request->user()->id)
            ->whereIn('type', ['weather_prediction', 'rice_yield_prediction']);

        $run = $query->where('uuid', $request->query('run'))->firstOrFail();
        // Never show an endless "loading" for a request no worker finished in time.
        $run->expireIfStale();

        return $run;
    }

    /**
     * @return array{barangay: ?string, label: string, coordinates: ?array{0: float, 1: float}, is_municipal_preview: bool}
     */
    /**
     * The shared Lian forecast (the one iclimate:refresh-weather-cache stores for the dashboards), labelled as the
     * municipal preview. Read under its own label it would be a separate cache entry nothing keeps current.
     */
    private function municipalForecast(WeatherApiService $weatherApi): ?array
    {
        $forecast = $weatherApi->forecast();

        return $forecast === null ? null : array_merge($forecast, ['location' => self::LIAN_MUNICIPAL_PREVIEW_LABEL]);
    }

    private function savedLocation(Request $request): array
    {
        $user = $request->user();
        $user->loadMissing('farmerProfile');
        $savedBarangay = $user->farmerProfile?->barangay ?: $user->barangay;
        $barangay = LianBarangays::canonicalName($savedBarangay);

        if (blank($savedBarangay)) {
            return [
                'barangay' => null,
                'label' => self::LIAN_MUNICIPAL_PREVIEW_LABEL,
                'coordinates' => \App\Support\LianLocation::point(),
                'is_municipal_preview' => true,
            ];
        }

        return [
            'barangay' => $barangay,
            'label' => $barangay ? $barangay.', Lian, Batangas' : 'Saved location unavailable',
            'coordinates' => $barangay ? LianBarangays::coordinateFor($barangay) : null,
            'is_municipal_preview' => false,
        ];
    }
}
