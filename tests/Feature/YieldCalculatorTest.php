<?php

namespace Tests\Feature;

use App\Jobs\PrepareCalculatorEstimate;
use App\Models\Farm;
use App\Models\RiceVariety;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

/** Yield & Input Calculator: the model's estimate, catalogue varieties and official input rates, for farmer and MAO. */
class YieldCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.farming_ai.queue_connection' => 'sync', 'prediction.rice_yield.gate' => 'label']);
        foreach ([
            ['Hybrid A', 'Rc 1H', 'Hybrid', true, false, 9000], ['Broken Hybrid', 'Rc 2H', 'Hybrid', true, false, 39358428],
            ['Inbred A', 'Rc 3', 'Inbred', true, false, 6500], ['Upland A', 'Rc 4', 'Inbred', false, true, 5400],
        ] as [$name, $nsic, $type, $irrigated, $rainfed, $yield]) {
            RiceVariety::query()->create(['import_key' => $nsic, 'variety_name' => $name, 'nsic_reg_no' => $nsic, 'variety_type' => $type, 'is_active' => true,
                'farm_irrigated' => $irrigated, 'farm_rainfed' => $rainfed, 'yield_tpr_ws' => $yield]);
        }
    }

    /** @param  array<string, float|null>  $bySeason  the model's t/ha for each target month's season */
    private function model(array $bySeason): void
    {
        $this->mock(RiceYieldPredictionService::class, function (MockInterface $mock) use ($bySeason): void {
            $mock->shouldReceive('predictForUser')->andReturnUsing(function ($target) use ($bySeason): array {
                $yield = $bySeason[$target->month === 9 ? 'Wet' : 'Dry'];

                return ['success' => $yield !== null, 'yield_tons_per_hectare' => $yield, 'missing_inputs' => []];
            });
        });
    }

    private function farmer(): User
    {
        $farmer = User::factory()->farmer()->create();
        Farm::query()->create(['user_id' => $farmer->id, 'farm_name' => 'Farm 1', 'barangay' => 'Prenza', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2, 'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true]);

        return $farmer;
    }

    private function calc(User $user, array $query = [], string $page = 'yield'): TestResponse
    {
        return $this->actingAs($user)->get("/analysis/{$page}/calculator?".http_build_query($query + ['season' => 'Dry', 'farm_type' => 'Irrigated', 'area' => 2]));
    }

    public function test_the_expected_harvest_is_the_models_estimate_for_the_chosen_season(): void
    {
        $this->model(['Dry' => 4.23, 'Wet' => 3.95]);
        $farmer = $this->farmer();

        // 4.23 t/ha x 2 ha = 8.46 t = 169 sacks of 50 kg.
        $this->calc($farmer)->assertOk()->assertSee('data-yc-method="model"', false)->assertSee('data-yc-per-ha="4.23"', false)
            ->assertSee('169 sacks (8.46 t) from 2 ha')->assertSee('ML estimate');
        $this->calc($farmer, ['season' => 'Wet'])->assertOk()->assertSee('data-yc-per-ha="3.95"', false)->assertSee('158 sacks (7.90 t)');
        // Trying out choices is not a yield request of the farmer.
        $this->assertSame(0, YieldPredictionRequest::query()->count());
    }

    public function test_every_variety_has_the_same_expected_harvest_and_the_page_says_why(): void
    {
        $this->model(['Dry' => 4.0]);
        $html = $this->calc($this->farmer())->assertSee('the ML model does not use the variety')->getContent();

        $this->assertSame(2, substr_count($html, 'data-yc-row='));
        $this->assertSame(2, substr_count($html, '<strong>160 sacks</strong>'));
    }

    public function test_no_model_result_shows_no_estimate_yet_and_no_made_up_number(): void
    {
        $this->model(['Dry' => null]);
        $this->calc($this->farmer())->assertOk()->assertSee('No estimate yet')->assertSee('data-yc-method="none"', false)
            ->assertDontSee('data-yc-per-ha', false)->assertDontSee('Urea (46-0-0)')->assertSee('Hybrid A');
    }

    public function test_a_waiting_run_answers_202_and_is_queued_not_run_in_the_page(): void
    {
        config(['services.farming_ai.queue_connection' => 'database']);
        Queue::fake();
        $this->calc($this->farmer())->assertStatus(202)->assertSee('data-yc-state="preparing"', false);
        Queue::assertPushedOn((string) config('services.farming_ai.queue', 'analytics'), PrepareCalculatorEstimate::class);
    }

    public function test_varieties_follow_the_water_source_and_the_catalogue_ranking(): void
    {
        $this->model(['Dry' => 4.0]);
        $farmer = $this->farmer();

        $this->calc($farmer)->assertSeeInOrder(['Better to plant: Hybrid A', 'Hybrid A', 'Inbred A'])->assertDontSee('Upland A')
            ->assertDontSee('Broken Hybrid')->assertSee('NSIC variety catalogue, not from the ML model');
        $this->calc($farmer, ['farm_type' => 'Rainfed'])->assertSee('Better to plant: Upland A')->assertDontSee('Hybrid A')->assertDontSee('Inbred A');
    }

    public function test_seed_and_fertilizer_amounts_follow_the_config_and_name_their_sources(): void
    {
        $this->model(['Dry' => 4.23, 'Wet' => 5.1]);
        $farmer = $this->farmer();

        $this->calc($farmer)->assertSee('30–40 kg')->assertSee('40–80 kg')   // hybrid 15–20, inbred 20–40 kg/ha x 2 ha
            ->assertSee('14-14-14: 2 bag')->assertSee('Urea (46-0-0): 2 bag')->assertSee('Organic fertilizer: 20 bag')
            ->assertSee('PalayCheck System')->assertSee('PNS/BAFS 141')->assertSee('Abonong Swak');
        $this->calc($farmer, ['season' => 'Wet'])->assertSee('14-14-14: 4 bag')->assertSee('Urea (46-0-0): 4 bag');   // the 5–6 t/ha plan
    }

    public function test_unapproved_rates_are_never_shown(): void
    {
        config(['rice_inputs.approved' => false]);
        $this->model(['Dry' => 4.0]);
        $this->calc($this->farmer())->assertSee('Ask the MAO')->assertDontSee('30–40 kg')->assertDontSee('Urea (46-0-0)')->assertDontSee('data-yc-sources', false);
    }

    public function test_every_configured_rate_has_a_source(): void
    {
        foreach ([...array_column(config('rice_inputs.seeds'), 'source'), config('rice_inputs.fertilizer.source')] as $key) {
            $this->assertStringStartsWith('https://', (string) config("rice_inputs.sources.{$key}.url"), $key);
        }
    }

    public function test_when_the_model_may_not_be_shown_the_past_average_is_labelled_as_not_ml(): void
    {
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false]);
        $this->model(['Dry' => 9.87, 'Wet' => 9.87]);
        $this->calc($this->farmer())->assertOk()->assertSee('data-yc-method="baseline', false)->assertSee('not an ML estimate')->assertDontSee('9.87');
    }

    public function test_the_farmer_and_the_mao_each_have_the_calculator_and_only_their_own_address(): void
    {
        $this->model(['Dry' => 4.0]);
        $farmer = $this->farmer();
        $mao = User::factory()->maoHead()->create();

        $this->actingAs($farmer)->get('/analysis/yield')->assertOk()->assertSee('data-yield-calculator', false)
            ->assertSee('name="barangay" value="Prenza"', false)->assertDontSee('? 1.12')->assertDontSee('baseYield')->assertDontSee('standard PhilRice');
        $this->calc($farmer, page: 'forecast')->assertStatus(403);

        $this->actingAs($mao)->get('/analysis/forecast')->assertOk()->assertSee('data-yield-calculator', false)->assertSee('id="ycBarangay"', false)
            ->assertDontSee('Run a forecast')->assertDontSee('id="yfScope"', false)->assertSee('Forecast history');   // the form was removed 2026-12-30
        $this->calc($mao, ['barangay' => 'Prenza', 'area' => 120], 'forecast')->assertOk()->assertSee('data-yc-per-ha="4"', false);
        $this->assertNotSame(200, $this->calc($mao)->getStatusCode());

        auth()->logout();
        $this->get('/analysis/yield/calculator?season=Dry&farm_type=Irrigated&area=1')->assertRedirect();
    }

    public function test_bad_input_is_refused(): void
    {
        $farmer = $this->farmer();
        foreach ([['area' => 0], ['area' => -1], ['area' => 'x'], ['season' => 'Summer'], ['farm_type' => 'Upland'], ['barangay' => 'Nowhere']] as $bad) {
            $this->actingAs($farmer)->getJson('/analysis/yield/calculator?'.http_build_query($bad + ['season' => 'Dry', 'farm_type' => 'Irrigated', 'area' => 1]))->assertStatus(422);
        }
    }

    public function test_the_farmer_reads_it_in_filipino(): void
    {
        $this->model(['Dry' => 4.0]);
        $farmer = $this->farmer();
        $farmer->forceFill(['preferred_language' => 'fil'])->save();
        $this->calc($farmer)->assertOk()->assertSee('Inaasahang ani: 160 sako (8.00 t) mula sa 2 ha')->assertSee('Mas mainam itanim')
            ->assertSee('30–40 kg')->assertDontSee('Better to plant');

        $en = array_keys(Arr::dot(trans('yield_request.calculator', [], 'en')));
        $fil = array_keys(Arr::dot(trans('yield_request.calculator', [], 'fil')));
        $this->assertSame($en, $fil);
    }
}
