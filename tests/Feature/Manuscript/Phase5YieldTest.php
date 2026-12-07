<?php

namespace Tests\Feature\Manuscript;

use App\Models\BarangayProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** Manuscript – Naicel (2026-10-08), Phase 5: farmer Yield Prediction and MAO Yield Forecast (model mocked). */
class Phase5YieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // TC-MYP-005 (2026-12-07): the estimate is a queued job now; here it runs at once, as a queue worker would
        // (the queue itself is checked in Sqa20261207/YieldRequestQueueTest).
        config(['services.farming_ai.queue_connection' => 'sync']);
        Http::fake(['archive-api.open-meteo.com/*' => Http::response(['error' => true], 503)]);   // the Open-Meteo archive is down; never a real request
    }

    private function modelReturns(?float $yield, array $missing = []): void
    {
        $this->mock(RiceYieldPredictionService::class, function ($mock) use ($yield, $missing) {
            $mock->shouldReceive('predictForUser')->andReturn($yield === null
                ? ['success' => false, 'missing_inputs' => $missing]
                : ['success' => true, 'yield_tons_per_hectare' => $yield, 'predicted_yield' => $yield, 'uncertainty' => 0.4]);
        });
    }

    public function test_a_farmer_requests_a_prediction_and_gets_tons_usual_yield_and_outlook(): void
    {
        // The model path runs once a model passes the gate (verified and better than the baseline on held-out Lian
        // seasons); while none does, the request gets the baseline estimate (YieldBaselineFallbackTest).
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        $this->modelReturns(9.5);
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER, 'barangay' => 'Balibago']);
        $farm = \App\Models\Farm::query()->create([
            'user_id' => $farmer->id,
            'farm_name' => 'Farm 1',
            'barangay' => 'Balibago',
            'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0,
            'farm_size_method' => \App\Models\Farm::SIZE_EXACT,
        ]);

        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk();
        $this->actingAs($farmer)->post(route('analysis.yield.store'), [
            'season' => 'Wet', 'farm_id' => $farm->id,
        ])->assertRedirect(route('analysis.yield'));

        $request = YieldPredictionRequest::query()->sole();
        $this->assertSame(YieldPredictionRequest::DONE, $request->status);
        $this->assertEquals(9.5, (float) $request->predicted_yield);
        $this->assertEquals(19.0, (float) $request->total_tons);
        $this->assertNotNull($request->historical_average);
        $this->assertSame('Favorable', $request->impact_level);   // far above Lian's usual September yield
        $this->assertSame(9, $request->target_month->month);

        // The saved estimate is withheld from the Farmer until accuracy is verified (FarmerStoredEstimateGateTest).
        config(['prediction.rice_yield.accuracy_verified' => false]);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertDontSee('19 t')->assertSee(__('farmer.home.harvest.unvalidated'));
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);   // verified: passed the check and beat the baseline (YieldModelGate::modelBeatsBaseline)
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertSee('19 t')->assertSee('Favorable');
    }

    public function test_a_prediction_the_model_cannot_make_says_why(): void
    {
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);   // the model path (see above)
        $this->modelReturns(null, ['rainfall']);
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER, 'preferred_language' => 'fil']);
        $farm = \App\Models\Farm::query()->create([
            'user_id' => $farmer->id,
            'farm_name' => 'Bukid 1',
            'barangay' => 'San Diego',
            'farm_type' => 'Rainfed',
            'farm_size_hectares' => 1.0,
            'farm_size_method' => \App\Models\Farm::SIZE_EXACT,
        ]);

        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['season' => 'Dry', 'farm_id' => $farm->id]);

        $request = YieldPredictionRequest::query()->sole();
        $this->assertSame(YieldPredictionRequest::FAILED, $request->status);
        $this->assertStringContainsString('Inihahanda pa ang datos ng panahon', $request->error);
        $this->assertStringNotContainsString('rainfall', $request->error);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertSee('Taya ng Ani')->assertSee('Hindi available');
    }

    public function test_mao_runs_a_municipal_forecast_using_the_barangay_rice_areas(): void
    {
        $mao = User::factory()->create(['role' => User::ROLE_MAO]);

        $this->actingAs($mao)->get(route('analysis.forecast'))->assertOk();
        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'municipal', 'season' => 'Wet', 'farm_type' => 'Irrigated'])
            ->assertRedirect();
    }

    public function test_a_barangay_forecast_needs_a_barangay(): void
    {
        $mao = User::factory()->create(['role' => User::ROLE_MAO]);

        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'barangay', 'season' => 'Wet', 'farm_type' => 'Irrigated'])
            ->assertSessionHasErrors('barangay');
    }

    public function test_target_month_is_the_next_harvest_month_of_the_season(): void
    {
        $october = CarbonImmutable::create(2026, 10, 1);
        $this->assertSame('2027-09', YieldPredictionRequest::targetMonthFor('Wet', $october)->format('Y-m'));
        $this->assertSame('2027-03', YieldPredictionRequest::targetMonthFor('Dry', $october)->format('Y-m'));
        $this->assertSame('2026-09', YieldPredictionRequest::targetMonthFor('Wet', CarbonImmutable::create(2026, 5, 1))->format('Y-m'));
    }

    public function test_access_follows_the_manuscript_matrix(): void
    {
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER]);
        $it = User::factory()->create(['role' => 'IT Expert']);

        $this->actingAs($farmer)->get(route('analysis.forecast'))->assertStatus(403);
        $this->actingAs($it)->get(route('analysis.yield'))->assertRedirect(route('login'));
        $this->actingAs($it)->post(route('analysis.forecast.store'), [])->assertRedirect(route('login'));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
