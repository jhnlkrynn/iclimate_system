<?php

namespace App\Services\Prediction;

use App\Models\RiceVariety;
use App\Models\YieldPredictionRequest;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Yield & Input Calculator (Yield Prediction and the MAO's Yield Forecast). Three separate sources, never mixed:
 *  - expected yield: the same model path as a yield request (RunYieldPredictionRequest). The model does not know the
 *    variety, so every row has the same expected harvest;
 *  - varieties: ranked by the trial yield in the NSIC catalogue (rice_varieties.yield_typical);
 *  - seeds and fertilizer: official rates in config/rice_inputs.php.
 */
class YieldCalculator
{
    public const NONE = 'none';

    public const MODEL = 'model';

    private const TTL_HOURS = 3;

    private const RETRY_MINUTES = 5;

    public function __construct(
        private readonly RiceYieldPredictionService $model,
        private readonly YieldBaselineEstimate $baseline,
        private readonly YieldLocalAdjustment $localAdjustment,
        private readonly YieldFarmTypeAdjustment $farmTypeAdjustment,
    ) {}

    public static function cacheKey(string $season, string $farmType, ?string $barangay, float $area): string
    {
        return 'yield-calculator:v1:'.sha1(implode('|', [
            $season, $farmType, $barangay ?? '', number_format($area, 2, '.', ''),
            YieldPredictionRequest::targetMonthFor($season)->toDateString(),
            YieldModelGate::mode(), (string) config('prediction.rice_yield.model_path'),
        ]));
    }

    /** @return array{method: string, t_ha: ?float, low?: ?float, high?: ?float}|null  null while no run has finished yet */
    public function cached(string $season, string $farmType, ?string $barangay, float $area): ?array
    {
        $hit = Cache::get(self::cacheKey($season, $farmType, $barangay, $area));

        return is_array($hit) ? $hit : null;
    }

    /** @return array{method: string, t_ha: ?float, low?: ?float, high?: ?float} */
    public function run(string $season, string $farmType, ?string $barangay, float $area): array
    {
        try {
            $estimate = $this->estimate($season, $farmType, $barangay, $area);
        } catch (Throwable $e) {
            Log::warning('Yield calculator estimate failed.', ['season' => $season, 'farm_type' => $farmType, 'message' => $e->getMessage()]);
            $estimate = null;
        }
        $estimate ??= ['method' => self::NONE, 't_ha' => null];
        Cache::put(self::cacheKey($season, $farmType, $barangay, $area), $estimate,
            $estimate['t_ha'] === null ? now()->addMinutes(self::RETRY_MINUTES) : now()->addHours(self::TTL_HOURS));

        return $estimate;
    }

    private function estimate(string $season, string $farmType, ?string $barangay, float $area): ?array
    {
        $target = YieldPredictionRequest::targetMonthFor($season);

        if (! YieldModelGate::usesBaseline()) {
            $result = $this->model->predictForUser($target, $farmType, $area, null);
            $yield = $result['yield_tons_per_hectare'] ?? $result['predicted_yield'] ?? null;
            if (($result['success'] ?? false) && is_numeric($yield) && (float) $yield > 0) {
                $local = $this->localAdjustment->forRequest($barangay, $farmType, $season, round((float) $yield, 2));
                $final = $this->farmTypeAdjustment->forRequest($farmType, $season, $local['adjusted_yield']);

                return [
                    'method' => self::MODEL,
                    't_ha' => (float) $final['adjusted_yield'],
                    'farm_type_basis' => $final['basis'],
                ];
            }
            if (($result['availability'] ?? null) !== 'withheld') {
                return null;
            }
        }

        // The model may not be shown: the labelled average of past seasons, as on the rest of the page.
        $past = $this->baseline->estimate($season, $target, $barangay, $farmType, $area);

        return $past === null ? null : ['method' => YieldBaselineEstimate::METHOD, 't_ha' => (float) $past['t_ha'], 'label' => $past['label'] ?? null];
    }

    /**
     * The table: varieties for the water source, best catalogue trial yield first, with the amounts for the area.
     *
     * @param  array{method: string, t_ha: ?float}  $estimate
     * @return array<string, mixed>
     */
    public function table(array $estimate, string $farmType, float $area): array
    {
        $yield = $estimate['t_ha'];
        $tons = $yield === null ? null : round($yield * $area, 2);
        $sackKg = max(1.0, (float) config('yield.sack_kg', 50));
        $approved = (bool) config('rice_inputs.approved');
        $fertilizer = $approved ? $this->fertilizer($yield, $area) : null;

        $rows = [];
        foreach ($this->varieties($farmType) as $i => $variety) {
            $rate = $approved ? config('rice_inputs.seeds.'.$variety->variety_type) : null;
            $rows[] = [
                'name' => $variety->variety_name,
                'nsic' => $variety->nsic_reg_no,
                'type' => $variety->variety_type,
                'maturity' => $variety->maturity_typical,
                'trial_t_ha' => round($variety->yield_typical / 1000, 1),
                'seeds' => $rate ? ['min' => round($rate['min'] * $area, 1), 'max' => round($rate['max'] * $area, 1)] : null,
                'recommended' => $i === 0,
            ];
        }

        $sources = [];
        if ($approved) {
            $keys = array_map(fn (array $r): ?string => config('rice_inputs.seeds.'.$r['type'].'.source'), $rows);
            if ($fertilizer !== null) {
                $keys[] = config('rice_inputs.fertilizer.source');
            }
            foreach (array_unique(array_filter($keys)) as $key) {
                $sources[] = config('rice_inputs.sources.'.$key);
            }
        }

        return [
            'rows' => $rows,
            'tons' => $tons,
            'sacks' => $tons === null ? null : (int) round($tons * 1000 / $sackKg),
            'fertilizer' => $fertilizer,
            'rates_approved' => $approved,
            'sources' => array_values(array_filter($sources)),
        ];
    }

    /** @return array{complete: float, urea: float, organic: float, from: int, to: int}|null  null outside the guide */
    private function fertilizer(?float $yield, float $area): ?array
    {
        if ($yield === null) {
            return null;
        }
        $target = (int) round($yield);
        foreach ((array) config('rice_inputs.fertilizer.plans') as $plan) {
            if ($target >= $plan['from'] && $target <= $plan['to']) {
                return [
                    'complete' => round($plan['complete'] * $area, 1),
                    'urea' => round($plan['urea'] * $area, 1),
                    'organic' => round(config('rice_inputs.fertilizer.organic_bags') * $area, 1),
                    'from' => $plan['from'],
                    'to' => $plan['to'],
                ];
            }
        }

        return null;
    }

    /** @return list<RiceVariety> */
    private function varieties(string $farmType): array
    {
        if (! SchemaCache::hasTable('rice_varieties')) {
            return [];
        }
        $column = RiceVariety::FARM_TYPE_COLUMNS[$farmType];
        $limit = (int) config('rice_inputs.varieties_per_type', 2);

        return collect(array_keys((array) config('rice_inputs.seeds')))
            ->flatMap(fn (string $type) => RiceVariety::query()
                ->where('is_active', true)->where('variety_type', $type)->where($column, true)
                ->whereNotNull('variety_name')
                ->whereBetween('yield_typical', (array) config('rice_inputs.catalogue_yield_range'))
                ->orderByDesc('yield_typical')->orderBy('id')->limit($limit)->get())
            ->sortByDesc('yield_typical')->values()->all();
    }
}
