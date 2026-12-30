<?php

namespace Tests\Feature;

use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Services\Reports\HarvestLosses;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reports > Records of Losses: every harvest below its expected yield, with what was lost. */
class HarvestLossesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00:00', 'Asia/Manila'));
    }

    private function mao(): User
    {
        return User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);
    }

    private function harvest(string $name, string $barangay, float $expected, ?float $actual, ?string $date, ?float $area = 2.0, array $more = []): FarmerPlantingSchedule
    {
        $farmer = User::factory()->farmer()->create(['name' => $name, 'barangay' => $barangay, 'status' => User::STATUS_ACTIVE, 'email' => fake()->unique()->userName().'@example.com']);
        FarmerProfile::factory()->create(['user_id' => $farmer->id, 'full_name' => $name, 'barangay' => $barangay]);

        return FarmerPlantingSchedule::query()->create($more + ['user_id' => $farmer->id, 'planting_date' => '2026-06-01', 'season' => 'Wet', 'farm_type' => 'Irrigated',
            'barangay' => $barangay, 'farm_area_hectares' => $area, 'predicted_yield' => $expected, 'actual_yield' => $actual, 'harvested_on' => $date]);
    }

    private function losses(mixed $season = null, mixed $barangay = null): array
    {
        return app(HarvestLosses::class)->build(null, $season, $barangay);
    }

    public function test_every_harvest_below_expected_is_listed_even_when_its_forecast_was_not_low(): void
    {
        $this->harvest('Ana Cruz', 'Prenza', 4.0, 3.0, '2026-09-20', 2.0, ['comparison_interpretation' => 'higher']);
        $this->harvest('Equal Yield', 'Prenza', 4.0, 4.0, '2026-09-20');
        $this->harvest('Above Yield', 'Prenza', 4.0, 4.5, '2026-09-20');
        $this->harvest('No Harvest', 'Prenza', 4.0, null, null);
        $this->harvest('Zero Harvest', 'Prenza', 4.0, 0.0, '2026-09-20');

        $losses = $this->losses();

        $this->assertSame(['Ana Cruz'], $losses['rows']->pluck('farmer')->all());
        $row = $losses['rows'][0];
        $this->assertSame([4.0, 3.0, 1.0, 25.0, 2.0], [$row['expected'], $row['actual'], $row['loss'], $row['percent'], $row['tons']]);
        $this->assertSame('Wet (May–Oct) 2026', $row['season']);
    }

    public function test_a_harvest_without_a_farm_area_has_no_tons_and_is_left_out_of_the_total_tons(): void
    {
        $this->harvest('With Area', 'Prenza', 4.0, 3.5, '2026-09-20', 3.0);
        $this->harvest('No Area', 'Balibago', 4.0, 2.0, '2026-09-10', 0.0);

        $losses = $this->losses();

        $this->assertSame([1.5, null], $losses['rows']->pluck('tons')->all());
        $this->assertSame(1.5, $losses['totals']['tons']);
        $this->assertSame(1, $losses['totals']['without_area']);
        $this->assertSame(1.25, $losses['totals']['loss']);

        $this->actingAs($this->mao())->get(route('reports.index'))->assertOk()
            ->assertSee('No farm area')->assertSee('1 harvest without a farm area is not in the total tons.');
    }

    public function test_season_and_barangay_filters_change_the_rows_and_totals(): void
    {
        $this->harvest('Wet Prenza', 'Prenza', 4.0, 3.0, '2026-10-31', 1.0);
        $this->harvest('Dry Prenza', 'Prenza', 4.0, 3.5, '2026-11-01', 1.0);
        $this->harvest('Dry Balibago', 'Balibago', 4.0, 2.0, '2027-03-01', 1.0);

        $this->assertSame(['Dry-2026' => 'Dry (Nov–Apr) 2026–2027', 'Wet-2026' => 'Wet (May–Oct) 2026'], $this->losses()['seasons']);
        $this->assertSame(['Dry Balibago', 'Dry Prenza'], $this->losses('Dry-2026')['rows']->pluck('farmer')->all());
        $this->assertSame(0.5, $this->losses('Dry-2026', 'Prenza')['totals']['tons']);
        $this->assertSame(0, $this->losses('Wet-2026', 'Balibago')['totals']['harvests']);
        $this->assertSame(3, $this->losses('bogus', ['x'])['totals']['harvests']);

        $this->actingAs($this->mao())->get(route('reports.index', ['loss_season' => 'Wet-2026', 'loss_barangay' => 'Balibago']))->assertOk()
            ->assertSee('No losses for this season and barangay');
        $this->actingAs($this->mao())->get(route('reports.index', ['loss_season' => 'Wet-2026']))->assertOk()
            ->assertSee('Wet Prenza')->assertDontSee('Dry Prenza')->assertSee('25.0%');
    }

    public function test_the_page_says_so_when_there_are_no_losses(): void
    {
        $this->harvest('Above Yield', 'Prenza', 4.0, 4.5, '2026-09-20');

        $this->actingAs($this->mao())->get(route('reports.index'))->assertOk()
            ->assertSee('No losses on record')->assertDontSee('data-report-lower-yield', false);
    }

    public function test_demo_harvests_are_marked_and_forecasts_stay_in_their_own_table(): void
    {
        $this->harvest('Demo Farmer', 'Prenza', 4.0, 3.0, '2026-09-20', 1.0, ['prediction_source' => 'demo_seed']);
        $this->harvest('Forecast Only', 'Prenza', 3.0, null, null, 1.0, ['comparison_interpretation' => 'lower', 'historical_same_month_average' => 4.0]);

        $html = $this->actingAs($this->mao())->get(route('reports.index'))->assertOk()
            ->assertSee('Includes sample data')->assertDontSee('>Demo</span>', false)->assertDontSee('demo records')->assertSee('Forecast Below Past Average')->getContent();
        $losses = substr($html, strpos($html, 'data-report-losses'), strpos($html, 'data-report-lower-yield') - strpos($html, 'data-report-losses'));
        $this->assertStringContainsString('Demo Farmer', $losses);
        $this->assertStringNotContainsString('Forecast Only', $losses);
        $this->assertStringContainsString('The cause of a loss is not recorded.', $losses);
    }

    public function test_the_same_harvest_entered_twice_is_listed_once(): void
    {
        $plan = $this->harvest('Twice', 'Prenza', 4.0, 3.0, '2026-09-20');
        $farm = \App\Models\Farm::query()->where('user_id', $plan->user_id)->first() ?? tap(new \App\Models\Farm)->forceFill(['user_id' => $plan->user_id, 'farm_name' => 'Main farm', 'barangay' => 'Prenza'])->target;
        $farm->exists || $farm->saveQuietly();
        $plan->update(['farm_id' => $farm->id]);
        $plan->replicate()->save();

        $this->assertSame(1, $this->losses()['totals']['harvests']);
    }
}
