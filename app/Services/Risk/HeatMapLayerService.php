<?php

namespace App\Services\Risk;

use App\Models\BarangayProfile;
use App\Models\FarmerPlantingSchedule;
use App\Models\HeatmapArea;
use App\Services\Prediction\BarangayYieldForecastService;
use App\Support\LianBarangays;
use App\Support\MaoScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class HeatMapLayerService
{
    public const CACHE_PREFIX = 'heat-map:api:v3:';   // v2 (2026-12-07): drought layer has the drought_prone level
    private const VERSION_KEY = 'heat-map:api-version';

    /** True when the yield layer just built shows the labelled baseline estimate (no model passes the gate). */
    private bool $yieldBaseline = false;

    public function __construct(private readonly BarangayMapLayers $layers) {}

    public function forgetCache(): void
    {
        Cache::increment(self::VERSION_KEY);
    }

    /** @return array<string, mixed> */
    public function get(string $layer, string $period, ?\App\Models\User $user = null, string $locale = 'en'): array
    {
        $locale = $locale === 'fil' ? 'fil' : 'en';   // TC-LOC-001
        $layer = in_array($layer, ['weather_risk', 'flood', 'drought', 'yield'], true) ? $layer : 'weather_risk';
        $period = $period === '2weeks' ? '2weeks' : 'week';
        $scope = MaoScope::barangays($user);
        $scopeKey = $scope === null ? 'all' : sha1(implode('|', $scope));
        // The data token too: a changed rating, barangay profile (flood), planting plan (drought) or yield estimate is
        // shown at once, not after the 10-minute reuse (2026-11-11: the open Heat Map now re-reads on those changes).
        $key = self::CACHE_PREFIX.Cache::get(self::VERSION_KEY, 1).':'.\App\Support\CacheScope::token('heat-map-layers').':'.$layer.':'.$period.':'.$scopeKey.':'.$locale;

        // SQA 2026-12-04 (TC-FDB-006): the risk colours are the weekly rating itself, read fresh like the detail panel
        // and the farmer dashboard, so a 10-minute-old copy can never show another level than they do.
        if ($layer === 'weather_risk') {
            return $this->build($layer, $period, $scope, $locale);
        }

        return Cache::remember($key, now()->addMinutes(10), fn (): array => $this->build($layer, $period, $scope, $locale));
    }

    /** @param array<int, string>|null $scope @return array<string, mixed> */
    private function build(string $layer, string $period, ?array $scope, string $locale = 'en'): array
    {
        $words = fn (string $key): string => trans('farmer.heat_map.layers.map_words.'.$key, [], $locale);
        $days = $period === '2weeks' ? 14 : 7;
        $names = $scope === null ? LianBarangays::all() : array_values(array_filter(LianBarangays::all(), fn (string $name): bool => in_array($name, array_map(fn ($v) => LianBarangays::canonicalName($v) ?? $v, $scope), true)));
        $source = $layer === 'weather_risk' ? $words('weather_source') : $words('forecast_source');
        $rows = [];
        $data = ['updated_at' => null, 'barangays' => []];
        $map = ['generated_at' => null, 'barangays' => []];
        if ($layer === 'weather_risk') {
            // SQA 2026-12-04 (TC-FDB-006): the same rating as the barangay detail panel and the farmer dashboard
            // (BarangayWeekRiskService, This Week / 2 Weeks). Before, the colours came from the stored agricultural-risk
            // snapshot, so the map could say Moderate while the panel and the dashboard said Low (or Severe).
            $week = app(BarangayWeekRiskService::class)->forRange($period);
            $map['generated_at'] = $week['updated_at'] ?? null;
            foreach ($names as $name) {
                $e = $week['barangays'][$name] ?? [];
                $level = (string) ($e['level'] ?? 'nodata');
                if (! in_array($level, ['low', 'moderate', 'high', 'severe'], true)) $level = 'unavailable';
                $reason = (string) ($e['reason'] ?? '');
                $rows[] = $this->row($name, $level, null, [$reason !== '' ? str_replace('_', ' ', ucfirst($reason)) : null], $reason !== '' ? $reason : null,
                    $locale === 'en' ? null : ($level === 'unavailable' ? $words('unavailable') : trans('farmer.heat_map.level.'.$level, [], $locale)));
            }
        } elseif ($layer === 'yield') {
            [$rows, $data['updated_at'], $allClose, $lianWide] = $this->yieldRows($names, $period, $locale);
            // TC-HMP-005: the labelled baseline is never described as a model estimate.
            $source = $this->yieldBaseline
                ? trans('farmer.heat_map.layers.yield_source_baseline', [], $locale)
                : $words('yield_source_model');
        } else {
            $data = $this->layers->layers($locale, $period)[$layer] ?? ['barangays' => [], 'updated_at' => null, 'source' => $source, 'labels' => []];
            if (! empty($data['source'])) {
                $source = (string) $data['source'];
            }
            $profiles = $layer === 'flood' && Schema::hasTable('barangay_profiles')
                ? BarangayProfile::query()->get()->keyBy(fn (BarangayProfile $profile): string => LianBarangays::canonicalName($profile->barangay) ?? $profile->barangay)
                : collect();
            $storedFlood = $layer === 'flood' && Schema::hasTable('heatmap_areas')
                ? HeatmapArea::query()->get()->keyBy(fn (HeatmapArea $area): string => LianBarangays::canonicalName($area->barangay) ?? $area->barangay)
                : collect();
            $fallbackUpdated = null;
            foreach ($names as $name) {
                $e = $data['barangays'][$name] ?? []; $level = (string) ($e['level'] ?? 'unavailable');
                $profile = $profiles->get($name);
                if ($layer === 'flood' && $profile?->flood_prone) $level = 'flood_prone';
                if ($layer === 'flood' && $level === 'high') $level = 'flood_prone';
                // TC-HMP-004 (2026-12-07): a barangay the MAO marked drought-prone has its own level on the drought layer.
                if ($layer === 'drought' && ! empty($e['prone'])) $level = 'drought_prone';
                if ($level === 'nodata') $level = 'unavailable';
                $stored = $storedFlood->get($name);
                $storedComponent = is_array($stored?->risk_components) ? ($stored->risk_components['flood'] ?? null) : null;
                if ($layer === 'flood' && $level === 'unavailable' && is_array($storedComponent)) {
                    $storedLevel = (string) ($storedComponent['level'] ?? '');
                    $level = match ($storedLevel) {
                        'high', 'flood_prone' => 'flood_prone',
                        'moderate', 'low' => $storedLevel,
                        default => 'unavailable',
                    };
                    if ($level !== 'unavailable') {
                        $fallbackUpdated = max($fallbackUpdated ?? '', (string) ($storedComponent['updated_at'] ?? $stored->updated_at?->toIso8601String()));
                    }
                }
                $rows[] = $this->row($name, $level, null, array_filter([$layer === 'flood' && $profile?->flood_prone ? 'MAO flood-prone attribute' : null, $layer === 'drought' && ! empty($e['prone']) ? 'MAO drought-prone attribute' : null, $level !== 'unavailable' && $storedComponent ? 'Most recent stored flood rating' : null, (string) ($e['meaning'] ?? ''), (string) ($e['action'] ?? '')]), $e['meaning'] ?? ($storedComponent['source'] ?? null), $layer === 'drought' || $locale !== 'en' ? ($data['labels'][$level === 'unavailable' ? 'nodata' : ($level === 'flood_prone' ? 'high' : $level)] ?? null) : null);
            }
            if ($layer === 'flood' && $fallbackUpdated !== null && ($data['updated_at'] ?? null) === null) $data['updated_at'] = $fallbackUpdated;
        }
        $counts = collect($rows)->countBy('level')->all();
        $standing = $layer === 'flood' ? (float) FarmerPlantingSchedule::query()->whereNull('harvested_on')->whereIn('barangay', collect($rows)->where('level', 'flood_prone')->pluck('name'))->sum('farm_area_hectares') : null;
        return ['layer' => $layer, 'period' => $period, 'updated_at' => $data['updated_at'] ?? ($map['generated_at'] ?? null), 'source' => $source, 'summary' => ['count' => count($rows), 'levels' => $counts, 'standing_crop_hectares' => $standing, 'all_close' => $allClose ?? false, 'lian_wide' => $lianWide ?? null, 'basis' => $layer === 'yield' && $this->yieldBaseline ? 'baseline' : null], 'barangays' => $rows];
    }

    /**
     * Expected yield per barangay from the same season model + YieldLocalAdjustment path as /analysis/yield.
     * Bands compare each barangay against Lian's usual yield; if all values are within ±3% of each other,
     * the map flags all_close so it renders a plain notice instead of band colors.
     *
     * @param  array<int, string>  $names
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: bool} rows, newest generation time, all_close flag
     */
    private function yieldRows(array $names, string $period, string $locale = 'en'): array
    {
        $yields = rescue(fn (): array => app(BarangayYieldForecastService::class)->all($period), [], false);
        $resolvedPeriod = $period;
        if ($period !== 'season' && ! collect($names)->contains(fn (string $n): bool => is_numeric($yields[$n]['predicted_yield'] ?? null))) {
            $yields = rescue(fn (): array => app(BarangayYieldForecastService::class)->all('season'), [], false);
            $resolvedPeriod = 'season';
        }
        $seasonYield = app(\App\Services\Prediction\SeasonYield::class);
        $labels = trans('farmer.heat_map.layers.yield_levels', [], $locale);

        $numericValues = collect($names)
            ->map(fn (string $n) => $yields[$n]['predicted_yield'] ?? null)
            ->filter(fn ($v) => is_numeric($v))
            ->map(fn ($v): float => (float) $v);

        $allClose = false;
        if ($numericValues->count() >= 2) {
            $min = (float) $numericValues->min();
            $max = (float) $numericValues->max();
            $avg = (float) $numericValues->avg();
            $allClose = $avg > 0 && (($max - $min) / $avg) <= 0.03;
        }

        $lianWide = null;
        if ($allClose && $numericValues->isNotEmpty()) {
            $avgValue = round((float) $numericValues->avg(), 2);
            $firstPrediction = collect($yields)->first(fn ($p) => is_numeric($p['predicted_yield'] ?? null));
            $monthNum = is_string($firstPrediction['target_month'] ?? null) && strlen($firstPrediction['target_month']) >= 7
                ? (int) substr($firstPrediction['target_month'], 5, 2)
                : (int) now('Asia/Manila')->month;
            $described = $seasonYield->describe($avgValue, $monthNum);
            $seasonName = $firstPrediction['season'] ?? \App\Support\RiceSeason::forMonth($monthNum);
            $farmTypeSplit = app(\App\Services\Prediction\YieldFarmTypeAdjustment::class)->summaryForSeason($seasonName, $avgValue);
            $lianWide = [
                't_ha' => $avgValue,
                'season' => $firstPrediction['season_label'] ?? null,
                'usual' => $described['usual'],
                'compare' => $described['compare'],
                'farm_type_split' => $farmTypeSplit,
            ];
        }

        $rows = [];
        $newest = null;
        foreach ($names as $name) {
            $p = $yields[$name] ?? [];
            $value = is_numeric($p['predicted_yield'] ?? null) ? round((float) $p['predicted_yield'], 2) : null;
            $targetMonthNum = is_string($p['target_month'] ?? null) && strlen($p['target_month']) >= 7
                ? (int) substr($p['target_month'], 5, 2)
                : (int) now('Asia/Manila')->month;

            // TC-HMP-005 (2026-12-07): every barangay with a value is coloured by it (above / near / below Lian's usual
            // yield), also when all values are the same; all_close only adds a note that they share one figure.
            if ($value === null) {
                $class = 'none';
            } else {
                $described = $seasonYield->describe($value, $targetMonthNum);
                $class = match ($described['compare']) {
                    'above' => 'good',
                    'below' => 'low',
                    default => 'fair',
                };
            }

            $level = ['good' => 'low', 'fair' => 'moderate', 'low' => 'high', 'neutral' => 'neutral', 'none' => 'unavailable'][$class];
            $basis = $p['basis'] ?? null;
            $basisLabel = $value !== null ? ($p['basis_label'] ?? 'Lian-wide estimate') : ($labels['nodata'] ?? 'No estimate yet');
            $noRice = $value === null && ($p['no_rice_farms'] ?? false);
            $row = $this->row($name, $level, $value, [$basisLabel], $basisLabel);
            $row['label'] = $value !== null
                ? ($labels[$level] ?? $basisLabel)
                : ($noRice ? trans('farmer.heat_map.layers.yield_no_rice', [], $locale) : ($labels['nodata'] ?? 'No estimate yet'));
            if ($noRice) {
                $row['yield_basis_note'] = $row['label'];
            }
            $seasonYieldValue = is_numeric($p['season_yield'] ?? null) ? round((float) $p['season_yield'], 2) : $value;
            $row['yield'] = [
                't_ha' => $value,
                'class' => $class,
                'basis' => $basis,
                'basis_label' => $basisLabel,
                'adjusted' => (bool) ($p['adjusted'] ?? false),
                'period' => $resolvedPeriod,
                'season_t_ha' => $seasonYieldValue,
                'vs_season' => $value !== null && $seasonYieldValue !== null ? round($value - $seasonYieldValue, 2) : null,
                'farms_used' => (int) ($p['farms_used'] ?? 0),
                'season' => $p['season_label'] ?? null,
                'model_version' => $p['model_version'] ?? null,
                'generated_at' => $value !== null ? ($p['prediction_timestamp'] ?? null) : null,
            ];
            if ($row['yield']['generated_at'] !== null) {
                $newest = max($newest ?? '', (string) $row['yield']['generated_at']);
            }
            $rows[] = $row;
        }

        $this->yieldBaseline = collect($rows)->contains(fn (array $r): bool => ($r['yield']['basis'] ?? null) === \App\Services\Prediction\YieldBaselineEstimate::METHOD);

        return [$rows, $newest, $allClose, $lianWide];
    }

    /** A stable id for a supported rice-farm barangay. */
    public static function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(LianBarangays::canonicalName($name) ?? $name)), '_');
    }

    private function row(string $name, string $level, mixed $score, array $drivers, ?string $detail, ?string $label = null): array
    {
        return ['key' => self::key($name), 'name' => $name, 'level' => $level, 'score' => $score, 'label' => $label ?? str_replace('_', ' ', ucfirst($level)), 'drivers' => array_values(array_filter($drivers)), 'details' => ['reason' => $detail]];
    }
}
