<?php

namespace Tests\Unit;

use App\Services\DecisionSupportService;
use App\Services\Risk\AgriculturalRiskScorer;
use App\Support\LianBarangays;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SQA run 2026-12-05, TC-ACC-003: known heavy-rain and drought scenarios get the right risk level, every time, in
 * every barangay and on both farm types.
 */
class Sqa20261205RiskScenariosTest extends TestCase
{
    private function evaluate(float $rainfall, string $farmType, string $barangay, ?float $yield = 4.2, float $temperature = 27, ?float $wind = 8, ?float $humidity = 82): array
    {
        return app(DecisionSupportService::class)->evaluate([
            'rainfall' => $rainfall, 'temperature' => $temperature, 'wind_speed' => $wind, 'humidity' => $humidity,
            'predicted_yield' => $yield, 'season' => 'Wet', 'farm_type' => $farmType, 'barangay' => $barangay,
        ]);
    }

    public function test_the_reported_case_heavy_rain_and_flooding_on_an_irrigated_farm_in_binubusan_is_high_or_severe(): void
    {
        $result = $this->evaluate(420, 'Irrigated', 'Binubusan');

        $this->assertContains('Flooding risk', array_column($result['stress_factors'], 'label'));
        $this->assertContains($result['risk']['level'], ['High', 'Severe'], 'was Moderate (0.53) before the hazard floor');
        $this->assertSame('red', $result['risk']['color']);
        // The breakdown says why.
        $floor = collect($result['risk_breakdown']['factors'])->firstWhere('key', 'hazard_floor');
        $this->assertNotNull($floor);
        $this->assertStringContainsString('at least High', $floor['detail']);
        $this->assertArrayHasKey('hazard_floor', $result['risk']['components']);
    }

    /** @return array<string, array{string, string}> */
    public static function everyBarangayAndFarmType(): array
    {
        $cases = [];
        foreach (array_keys(LianBarangays::options(false)) as $barangay) {
            foreach (['Irrigated', 'Rainfed'] as $farmType) {
                $cases["{$barangay} {$farmType}"] = [$barangay, $farmType];
            }
        }

        return $cases;
    }

    #[DataProvider('everyBarangayAndFarmType')]
    public function test_flooding_rain_is_at_least_high_with_any_yield_or_temperature(string $barangay, string $farmType): void
    {
        foreach ([351, 400, 600] as $rainfall) {
            foreach ([null, 2.5, 5.5] as $yield) {
                foreach ([24, 30] as $temperature) {
                    $level = $this->evaluate($rainfall, $farmType, $barangay, $yield, $temperature)['risk']['level'];
                    $this->assertContains($level, ['High', 'Severe'], "{$rainfall} mm, yield ".var_export($yield, true).", {$temperature} °C");
                }
            }
        }
    }

    #[DataProvider('everyBarangayAndFarmType')]
    public function test_drought_is_at_least_high_on_rainfed_and_follows_the_score_on_irrigated(string $barangay, string $farmType): void
    {
        foreach ([10, 45, 79] as $rainfall) {
            $result = $this->evaluate($rainfall, $farmType, $barangay, 5.0, 28);
            $this->assertContains('Drought stress', array_column($result['stress_factors'], 'label'));
            if ($farmType === 'Rainfed') {
                $this->assertContains($result['risk']['level'], ['High', 'Severe'], "{$rainfall} mm rainfed");
            } else {
                // Irrigated: no floor; the weighted score decides (and is never Low with drought stress).
                $this->assertArrayNotHasKey('hazard_floor', $result['risk']['components']);
                $this->assertContains($result['risk']['level'], ['Moderate', 'High', 'Severe'], "{$rainfall} mm irrigated");
            }
        }
    }

    #[DataProvider('everyBarangayAndFarmType')]
    public function test_normal_rain_has_no_floor_and_is_not_high(string $barangay, string $farmType): void
    {
        $result = $this->evaluate(230, $farmType, $barangay, 4.5, 28);
        $this->assertArrayNotHasKey('hazard_floor', $result['risk']['components']);
        $this->assertContains($result['risk']['level'], ['Low', 'Moderate']);
    }

    #[DataProvider('everyBarangayAndFarmType')]
    public function test_a_wet_field_is_at_least_moderate_and_not_raised_to_high_by_the_floor(string $barangay, string $farmType): void
    {
        $result = $this->evaluate(320, $farmType, $barangay, 4.5, 28);
        $this->assertContains('Wet field risk', array_column($result['stress_factors'], 'label'));
        $this->assertContains($result['risk']['level'], ['Moderate', 'High']);
        $this->assertSame(0.45, $result['risk']['components']['hazard_floor']['value']);
    }

    public function test_the_levels_still_rise_with_the_other_factors(): void
    {
        $scorer = new AgriculturalRiskScorer;
        $input = ['rainfall' => 600, 'temperature' => 36, 'predicted_yield' => 1.5, 'farm_type' => 'Rainfed', 'barangay' => 'Matabungkay', 'stress_factor_count' => 4];
        $this->assertSame('Severe', $scorer->score($input)['level'], 'a flood with heat, a poor crop and an exposed barangay is Severe');

        // Just under and just over the flood line on the reported farm.
        $base = ['temperature' => 27, 'predicted_yield' => 4.2, 'farm_type' => 'Irrigated', 'barangay' => 'Binubusan', 'stress_factor_count' => 0];
        $this->assertSame('Moderate', $scorer->score(['rainfall' => 340, 'stress_factor_count' => 1] + $base)['level'], '281–350 mm is wet-field risk: at least Moderate (was Low, 0.43)');
        $this->assertSame('Low', $scorer->score(['rainfall' => 260] + $base)['level'], 'ideal rain on this farm stays Low');
        $this->assertSame('High', $scorer->score(['rainfall' => 351, 'stress_factor_count' => 1] + $base)['level']);
        // Drought line on a rainfed farm.
        $this->assertSame('High', $scorer->score(['rainfall' => 79, 'farm_type' => 'Rainfed', 'stress_factor_count' => 1] + $base)['level']);
        $this->assertNotSame('High', $scorer->score(['rainfall' => 81, 'farm_type' => 'Rainfed'] + $base)['level']);
    }
}
