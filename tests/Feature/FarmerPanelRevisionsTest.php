<?php

namespace Tests\Feature;

use App\Models\FarmerPlantingSchedule;
use App\Models\RiceProduction;
use App\Models\User;
use App\Support\RecordProvenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 2026-12-30: the panel's revisions on the farmer side. Losses and the CSV hold the farmer's own harvests only. */
class FarmerPanelRevisionsTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(string $name, string $language = 'en'): User
    {
        return User::factory()->farmer()->create(['name' => $name, 'barangay' => 'Prenza', 'preferred_language' => $language]);
    }

    private function harvest(User $farmer, float $expected, float $actual, string $date, string $barangay = 'Prenza'): void
    {
        FarmerPlantingSchedule::query()->create(['user_id' => $farmer->id, 'planting_date' => now()->parse($date)->subDays(110)->toDateString(), 'harvested_on' => $date,
            'season' => 'Wet', 'farm_type' => 'Irrigated', 'barangay' => $barangay, 'farm_area_hectares' => 2, 'predicted_yield' => $expected, 'actual_yield' => $actual]);
    }

    public function test_a_farmer_sees_and_exports_only_their_own_losses(): void
    {
        config(['prediction.rice_yield.gate' => 'label']);
        [$ana, $ben] = [$this->farmer('Ana'), $this->farmer('Ben')];
        $this->harvest($ana, 4.0, 3.0, '2026-09-10');
        $this->harvest($ana, 4.0, 4.5, '2025-09-10');
        $this->harvest($ben, 98.76, 87.65, '2026-09-11', '=HYPERLINK("x")');

        $page = $this->actingAs($ana)->get(route('farmer.reports.index'))->assertOk()->assertSee('Records of losses')->assertSee('Harvests with a loss: 1.')
            ->assertSee('Total loss: 2.00 tons.')->assertSee('Wet (May–Oct) 2026')->assertSee('Export CSV')->assertDontSee('@else');
        $this->assertStringNotContainsString('87.65', $page->getContent());

        $csv = $this->actingAs($ana)->get(route('farmer.reports.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('4.00,3.00,1.00,6.00', $csv);
        $this->assertStringContainsString('4.00,4.50,0.00,9.00', $csv);
        $this->assertStringNotContainsString('87.65', $csv);

        $this->assertStringContainsString('Wet (May–Oct) 2026', $csv);

        // Text that a spreadsheet would run is written as text.
        $this->assertStringContainsString("'=HYPERLINK", $this->actingAs($ben)->get(route('farmer.reports.csv'))->streamedContent());
        $this->actingAs($this->farmer('Carla', 'fil'))->get(route('farmer.reports.index'))->assertOk()->assertSee('Walang ani mo na mas mababa sa inaasahan.');
    }

    public function test_expected_yields_stay_hidden_while_saved_estimates_are_withheld(): void
    {
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false]);
        $ana = $this->farmer('Ana');
        $this->harvest($ana, 4.87, 3.0, '2026-09-10');

        $this->assertStringNotContainsString('4.87', $this->actingAs($ana)->get(route('farmer.reports.index'))->assertDontSee('data-my-losses', false)->getContent());
        $this->assertStringNotContainsString('4.87', $this->actingAs($ana)->get(route('farmer.reports.csv'))->streamedContent());
    }

    public function test_the_csv_is_for_farmers_and_the_all_farmer_export_stays_with_the_mao(): void
    {
        $this->actingAs($this->farmer('Ana'))->get(route('analysis.harvest-training.export'))->assertForbidden();
        $this->assertNotSame(200, $this->actingAs(User::factory()->maoPersonnel()->create())->get(route('farmer.reports.csv'))->status());
    }

    public function test_explore_shows_the_lian_yield_and_production_lines_with_gaps(): void
    {
        foreach ([2024, 2025] as $year) {
            RiceProduction::query()->create(['barangay' => 'Prenza', 'year' => $year, 'season' => 'Wet', 'irrigation_type' => 'Irrigated', 'area_hectares' => 100,
                'total_production' => 400, 'yield_per_hectare' => 4, 'remarks' => RecordProvenance::DERIVED_REMARK]);
        }

        $html = $this->actingAs($this->farmer('Ana'))->get(route('farmer.explore-results.index'))->assertOk()
            ->assertSee('lianYieldChart')->assertSee('lianTonsChart')->assertSee('All of Lian')->assertDontSee('redesign.explore.')->getContent();
        preg_match('/id="lianSeasonData">(.*?)<\/script>/s', $html, $m);
        $rows = collect(json_decode($m[1], true))->keyBy('short');
        $this->assertEquals([400, 4], [$rows['Wet 2024']['tons'], $rows['Wet 2024']['yield']]);
        $this->assertNull($rows['Dry 2024–25']['tons']);
    }
}
