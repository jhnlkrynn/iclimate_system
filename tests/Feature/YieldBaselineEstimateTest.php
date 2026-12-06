<?php

namespace Tests\Feature;

use App\Models\RiceProduction;
use App\Services\Prediction\PsaFarmTypeRatio;
use App\Services\Prediction\YieldBaselineEstimate;
use App\Services\Prediction\YieldModelGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Baseline estimate (adviser-approved fallback, 2026-12-06): the average of the last 5 seasons of the same type, its
 * range, the PSA farm-type ratio, tons, its held-out score, and the gate that decides between it and the model.
 * The history is the real data shipped with the app: the MAO municipal planting summary (CSV) and the MAO barangay
 * workbook rows the historical_rice_productions migration inserts.
 */
class YieldBaselineEstimateTest extends TestCase
{
    use RefreshDatabase;

    /** Lian wet-season yields from the MAO municipal summary (production / area of each season). */
    private const LIAN_WET = ['WS 2021' => 3.8500, 'WS 2022' => 3.4000, 'WS 2023' => 3.9500, 'WS 2024' => 1.9000, 'WS 2025' => 3.8000];

    private function baseline(): YieldBaselineEstimate
    {
        return app(YieldBaselineEstimate::class);
    }

    private function psaMean(string $column, array $labels): float
    {
        $rows = app(PsaFarmTypeRatio::class)->seasons();

        return round(array_sum(array_map(fn (string $l): float => (float) $rows[$l][$column], $labels)) / count($labels), 2);
    }

    public function test_wet_season_average_uses_the_last_five_lian_wet_seasons_with_their_range(): void
    {
        // Balibago has only 2 wet seasons on record (WS 2024, WS 2025), fewer than 3: all of Lian is used.
        $b = $this->baseline()->estimate('Wet', CarbonImmutable::parse('2026-09-01'), 'Balibago', null, null);

        $this->assertSame(YieldBaselineEstimate::METHOD, $b['method']);
        $this->assertSame(YieldBaselineEstimate::LEVEL_LIAN, $b['level']);
        $this->assertSame(array_keys(self::LIAN_WET), array_column($b['seasons_used'], 'label'));
        $this->assertSame(5, $b['season_count']);
        $this->assertEqualsWithDelta(array_sum(self::LIAN_WET) / 5, $b['t_ha'], 0.006);
        $this->assertEqualsWithDelta(1.90, $b['low'], 0.006);
        $this->assertEqualsWithDelta(3.95, $b['high'], 0.006);
        $this->assertSame('WS 2021', $b['data_from']);
        $this->assertSame('WS 2025', $b['data_to']);
        $this->assertSame(1.0, $b['farm_type_factor']);
        $this->assertNull($b['total_tons']);
        $this->assertSame('Based on the average of past 5 wet seasons, not a model prediction.', $b['label']);
    }

    public function test_only_seasons_before_the_one_asked_for_are_averaged(): void
    {
        // Dry 2025-26 (harvest Mar 2026): the 5 dry seasons before it, DS 2020-21 .. DS 2024-25, not DS 2025-26 itself.
        $b = $this->baseline()->estimate('Dry', CarbonImmutable::parse('2026-03-01'), null, null, null);
        $this->assertSame(['DS 2020-21', 'DS 2021-22', 'DS 2022-23', 'DS 2023-24', 'DS 2024-25'], array_column($b['seasons_used'], 'label'));

        // Dry 2026-27: DS 2025-26 is now in, taken from the barangay workbook's season total (not in the summary).
        $next = $this->baseline()->estimate('Dry', CarbonImmutable::parse('2027-03-01'), null, null, null);
        $this->assertSame('DS 2025-26', $next['data_to']);
        $this->assertContains(YieldBaselineEstimate::SOURCE_WORKBOOK, $next['sources']);
    }

    public function test_farm_type_adjustment_is_the_psa_batangas_ratio_over_the_same_seasons_and_tons_use_the_area(): void
    {
        $labels = array_keys(self::LIAN_WET);
        $irrigated = $this->baseline()->estimate('Wet', CarbonImmutable::parse('2026-09-01'), null, 'Irrigated', 1.2);
        $rainfed = $this->baseline()->estimate('Wet', CarbonImmutable::parse('2026-09-01'), null, 'Rainfed', 1.2);

        $all = $this->psaMean('all', $labels);
        $this->assertEqualsWithDelta($this->psaMean('irrigated', $labels) / $all, $irrigated['farm_type_factor'], 0.0002);
        $this->assertEqualsWithDelta($this->psaMean('rainfed', $labels) / $all, $rainfed['farm_type_factor'], 0.0002);
        $this->assertGreaterThan($rainfed['t_ha'], $irrigated['t_ha'], 'Batangas irrigated yields are higher than rainfed');
        $this->assertEqualsWithDelta(round(array_sum(self::LIAN_WET) / 5 * $irrigated['farm_type_factor'], 2), $irrigated['t_ha'], 0.006);
        $this->assertEqualsWithDelta(round(1.90 * $irrigated['farm_type_factor'], 2), $irrigated['low'], 0.006);
        $this->assertEqualsWithDelta(round($irrigated['t_ha'] * 1.2, 2), $irrigated['total_tons'], 0.006);
        $this->assertSame(PsaFarmTypeRatio::SOURCE, $irrigated['psa']['source']);
        $this->assertSame(5, $irrigated['psa']['seasons']);
    }

    public function test_a_barangay_with_three_seasons_of_the_type_uses_its_own_records(): void
    {
        // A third dry season for Prenza from a validated MAO Rice Production record (DS 2025-26 is in the workbook too).
        RiceProduction::create(['barangay' => 'Prenza', 'season' => 'Dry', 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => 4.90,
            'area_hectares' => 200, 'total_production' => 980, 'year' => 2023])->forceFill(['verified_at' => now()])->save();

        $b = $this->baseline()->estimate('Dry', CarbonImmutable::parse('2027-03-01'), 'Prenza', null, null);

        $this->assertSame(YieldBaselineEstimate::LEVEL_BARANGAY, $b['level']);
        $this->assertSame('Prenza', $b['barangay']);
        $this->assertSame(['DS 2023-24', 'DS 2024-25', 'DS 2025-26'], array_column($b['seasons_used'], 'label'));
        $this->assertSame(3, $b['season_count']);
        $this->assertSame('Based on the average of past 3 dry seasons, not a model prediction.', $b['label']);
    }

    public function test_an_unvalidated_record_is_not_used(): void
    {
        RiceProduction::create(['barangay' => 'Prenza', 'season' => 'Dry', 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => 4.90,
            'area_hectares' => 200, 'total_production' => 980, 'year' => 2023]);

        $b = $this->baseline()->estimate('Dry', CarbonImmutable::parse('2027-03-01'), 'Prenza', null, null);
        $this->assertSame(YieldBaselineEstimate::LEVEL_LIAN, $b['level']);
    }

    public function test_held_out_score_predicts_each_past_season_only_from_the_seasons_before_it(): void
    {
        $lian = $this->baseline()->heldOut(YieldBaselineEstimate::LEVEL_LIAN);
        // 6 wet (WS 2020-25) and 6 dry (DS 2020-21 .. DS 2025-26) seasons: all but the first of each type are scored.
        $this->assertSame(10, $lian['count']);
        $this->assertSame('WS 2021', $lian['from']);
        $this->assertSame('DS 2025-26', $lian['to']);

        // WS 2024 alone: predicted from WS 2020-23 only.
        $wet = $this->baseline()->lianSeasons();
        $before = [3.90, 3.85, 3.40, 3.95];
        $this->assertEqualsWithDelta(array_sum($before) / 4, $this->baseline()->estimate('Wet', CarbonImmutable::parse('2024-09-01'))['average_before_farm_type'], 0.006);
        $this->assertGreaterThan(0, $lian['mae']);
        $this->assertGreaterThanOrEqual($lian['mae'], $lian['rmse']);

        $barangay = $this->baseline()->heldOut(YieldBaselineEstimate::LEVEL_BARANGAY);
        $this->assertSame(38, $barangay['count'], 'every workbook barangay season with a yield is scored');
        $this->assertSame('WS 2024', $barangay['from']);
        $this->assertSame('DS 2025-26', $barangay['to']);
        $this->assertNotEmpty($wet);
    }

    public function test_no_past_season_of_the_type_gives_no_estimate(): void
    {
        $this->assertNull($this->baseline()->estimate('Wet', CarbonImmutable::parse('2020-09-01')));
    }

    // ------------------------------------------------------------------ gate: baseline or model

    public function test_by_default_no_model_passes_and_the_baseline_is_used(): void
    {
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false]);
        $this->assertTrue(YieldModelGate::usesBaseline());
        $this->assertFalse(YieldModelGate::modelEstimatesAllowed());
    }

    public function test_the_deployed_model_has_no_held_out_lian_result_so_even_verified_it_does_not_replace_the_baseline(): void
    {
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => null]);
        $this->assertNull(YieldModelGate::lianHeldOut(), 'rice_yield_model_v2_metadata.json has no lian_held_out block');
        $this->assertFalse(YieldModelGate::modelBeatsBaseline());
        $this->assertTrue(YieldModelGate::usesBaseline());
    }

    public function test_a_model_that_beats_the_baseline_on_held_out_lian_seasons_is_used_automatically(): void
    {
        $baselineMae = $this->baseline()->heldOut(YieldBaselineEstimate::LEVEL_LIAN)['mae'];
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => true,
            'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => $baselineMae - 0.05, 'rmse' => 0.5, 'r2' => 0.12]]]);

        $this->assertTrue(YieldModelGate::modelBeatsBaseline());
        $this->assertFalse(YieldModelGate::usesBaseline());
    }

    public function test_a_model_that_does_not_beat_the_baseline_keeps_the_baseline(): void
    {
        $baselineMae = $this->baseline()->heldOut(YieldBaselineEstimate::LEVEL_LIAN)['mae'];
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => true]);

        foreach ([
            'R² not above 0' => ['model' => ['mae' => $baselineMae - 0.05, 'r2' => 0.0]],
            'MAE not lower than the baseline' => ['model' => ['mae' => $baselineMae, 'r2' => 0.3]],
            'MAE not lower than the recorded baseline' => ['model' => ['mae' => $baselineMae - 0.05, 'r2' => 0.3], 'baseline' => ['mae' => $baselineMae - 0.1]],
            'incomplete result' => ['model' => ['mae' => 0.1]],
        ] as $case => $result) {
            config(['prediction.rice_yield.lian_held_out' => $result]);
            $this->assertFalse(YieldModelGate::modelBeatsBaseline(), $case);
            $this->assertTrue(YieldModelGate::usesBaseline(), $case);
        }
    }

    public function test_beating_the_baseline_without_the_verified_flag_is_not_enough(): void
    {
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false,
            'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.01, 'r2' => 0.9]]]);
        $this->assertTrue(YieldModelGate::usesBaseline());
    }
}
