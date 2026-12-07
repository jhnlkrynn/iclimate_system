<?php

namespace Tests\Feature;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\BarangayYieldForecastService;
use App\Services\Prediction\RiceYieldPredictionService;
use App\Services\Prediction\YieldBaselineEstimate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * The baseline estimate as the fallback everywhere while no yield model passes the accuracy gate (adviser-approved,
 * 2026-12-06): the queued request (farmer and MAO), its status and provenance, the farmer and MAO pages, the season
 * comparison, the heat map's Expected yield layer and Climora. And the switch: a model that passes is used instead,
 * and a model estimate the gate withholds falls back to the baseline.
 */
class YieldBaselineFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The production defaults: gate on, accuracy not verified, no held-out Lian result for the deployed model.
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false,
            'prediction.rice_yield.lian_held_out' => null, 'services.groq.enabled' => false, 'ai.prediction_result_cache_seconds' => 0]);
    }

    private function farmerWithFarm(?float $size = 2.0, string $type = 'Irrigated', string $barangay = 'Balibago'): array
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => $barangay, 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => $barangay]);
        $farm = Farm::create([
            'user_id' => $u->id, 'farm_name' => 'Baseline Field', 'barangay' => $barangay, 'farm_type' => $type,
            'farm_size_hectares' => $size, 'farm_size_method' => $size !== null ? Farm::SIZE_EXACT : Farm::SIZE_UNKNOWN,
            'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        return [$u, $farm];
    }

    private function mao(): User
    {
        return User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function modelNeverCalled(): void
    {
        $this->mock(RiceYieldPredictionService::class, fn ($mock) => $mock->shouldNotReceive('predictForUser'));
    }

    private function expected(string $season, ?string $barangay, ?string $type, ?float $area, ?CarbonImmutable $target = null): array
    {
        return app(YieldBaselineEstimate::class)->estimate($season, $target ?? YieldPredictionRequest::targetMonthFor($season), $barangay, $type, $area);
    }

    public function test_farmer_request_is_queued_then_finished_with_the_labelled_baseline_without_calling_the_model(): void
    {
        $this->modelNeverCalled();
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $farm] = $this->farmerWithFarm(2.0);

        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Wet'])->assertRedirect(route('analysis.yield'));
        $request = YieldPredictionRequest::where('user_id', $farmer->id)->firstOrFail();
        $this->assertSame(YieldPredictionRequest::QUEUED, $request->status);
        $this->actingAs($farmer)->getJson(route('analysis.yield.status', $request))->assertOk()->assertJsonPath('status', 'requested');

        (new RunYieldPredictionRequest($request->id))->handle(app(RiceYieldPredictionService::class), app(\App\Services\Prediction\SeasonYield::class));

        $request->refresh();
        $expected = $this->expected('Wet', 'Balibago', 'Irrigated', 2.0);
        $this->assertSame(YieldPredictionRequest::DONE, $request->status);
        $this->assertTrue($request->isBaseline());
        $this->assertEquals($expected['t_ha'], (float) $request->predicted_yield);
        $this->assertEquals(round($expected['t_ha'] * 2.0, 2), (float) $request->total_tons);
        $this->assertNull($request->impact_level, 'an average has no Favorable / At Risk outlook');
        $this->assertEquals($expected['low'], $request->details['low']);
        $this->assertEquals($expected['high'], $request->details['high']);

        $status = $this->actingAs($farmer)->getJson(route('analysis.yield.status', $request))->assertOk();
        $status->assertJsonPath('status', 'completed')
            ->assertJsonPath('method', 'baseline')
            ->assertJsonPath('label', 'Based on the average of past 5 wet seasons, not a model prediction.');
        $provenance = $status->json('provenance');
        $this->assertStringContainsString('baseline', $provenance['method']);
        $this->assertStringContainsString('WS 2021 3.85', $provenance['seasons']);
        $this->assertStringContainsString('WS 2021 to WS 2025', $provenance['data']);
        $this->assertStringContainsString('Irrigated adjustment', $provenance['farm_type']);
        $this->assertStringContainsString('PSA OpenSTAT', $provenance['farm_type']);
        // TC-USB-003 (2026-12-07): a Rice Farmer gets the held-out check in plain words, not MAE / RMSE.
        $this->assertStringContainsString('usually off by about', $provenance['held_out']);
        $this->assertStringNotContainsString('MAE', $provenance['held_out']);
        $this->assertStringNotContainsString('RMSE', $provenance['held_out']);
    }

    public function test_farmer_page_shows_the_baseline_with_label_range_tons_and_provenance(): void
    {
        $this->modelNeverCalled();
        [$farmer, $farm] = $this->farmerWithFarm(null);
        Bus::fake([RunYieldPredictionRequest::class]);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Wet', 'area_hectares' => '1.2']);
        $request = YieldPredictionRequest::where('user_id', $farmer->id)->firstOrFail();
        (new RunYieldPredictionRequest($request->id))->handle(app(RiceYieldPredictionService::class), app(\App\Services\Prediction\SeasonYield::class));

        $expected = $this->expected('Wet', 'Balibago', 'Irrigated', 1.2);
        $this->assertEquals(round($expected['t_ha'] * 1.2, 2), (float) $request->fresh()->total_tons, 'tons use the typed-in area');

        $page = $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk();
        $page->assertSee('data-yield-method="baseline"', false)
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('Range in those seasons: '.number_format($expected['low'], 2).'–'.number_format($expected['high'], 2).' t/ha')
            ->assertSee('Whole farm (1.20 ha): about '.number_format($expected['total_tons'], 2).' t')
            ->assertSee('Method: baseline (average of past seasons, no model)')
            ->assertSee('Seasons used: WS 2021 3.85')
            ->assertSee('this kind of estimate is usually off by about')   // TC-USB-003: plain words for farmers
            ->assertDontSee('MAE')
            ->assertDontSee('RMSE')
            ->assertDontSee(__('farmer.home.harvest.unvalidated'));
    }

    public function test_mao_municipal_and_barangay_requests_finish_with_the_baseline_and_show_it(): void
    {
        $this->modelNeverCalled();
        Bus::fake([RunYieldPredictionRequest::class]);
        $mao = $this->mao();

        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'municipal', 'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => '500'])->assertRedirect();
        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'barangay', 'barangay' => 'Prenza', 'season' => 'Wet', 'farm_type' => 'Rainfed', 'area_hectares' => '40'])->assertRedirect();
        $requests = YieldPredictionRequest::query()->orderBy('id')->get();
        $this->assertCount(2, $requests);
        foreach ($requests as $r) {
            $this->assertSame(YieldPredictionRequest::QUEUED, $r->status);
            (new RunYieldPredictionRequest($r->id))->handle(app(RiceYieldPredictionService::class), app(\App\Services\Prediction\SeasonYield::class));
        }
        [$municipal, $barangay] = $requests->map->fresh()->all();

        $this->assertTrue($municipal->isBaseline());
        $this->assertEquals($this->expected('Dry', null, 'Irrigated', 500)['t_ha'], (float) $municipal->predicted_yield);
        $this->assertSame(YieldBaselineEstimate::LEVEL_LIAN, $municipal->details['baseline']['level']);
        $this->assertTrue($barangay->isBaseline());
        $this->assertEquals($this->expected('Wet', 'Prenza', 'Rainfed', 40)['t_ha'], (float) $barangay->predicted_yield);

        $this->actingAs($mao)->get(route('analysis.forecast'))->assertOk()
            ->assertSee('Based on the average of past 5 dry seasons, not a model prediction.')
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('Rainfed adjustment');
    }

    public function test_season_comparison_shows_the_baseline_for_this_season(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0, 'Rainfed');
        $expected = $this->expected('Wet', 'Balibago', 'Rainfed', 2.0);

        $this->actingAs($farmer)->get(route('analysis.yield.comparison', ['farm_id' => $farm->id, 'season' => 'Wet']))->assertOk()
            ->assertSee(number_format($expected['t_ha'], 2).' t/ha')
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('Range in those seasons:')
            ->assertDontSee(__('farmer.home.harvest.unvalidated'));
    }

    public function test_heat_map_expected_yield_layer_shows_the_baseline_for_rice_barangays_only(): void
    {
        $rows = app(BarangayYieldForecastService::class)->all('week');

        $prenza = $rows['Prenza'];
        $this->assertSame(YieldBaselineEstimate::METHOD, $prenza['basis']);
        $this->assertNotNull($prenza['predicted_yield']);
        $this->assertStringContainsString('not a model prediction', $prenza['basis_label']);
        $this->assertSame('baseline', $prenza['model_version']);
        foreach (\App\Support\LianBarangays::all() as $name) {
            if (! \App\Support\LianBarangays::isRiceFarming($name)) {
                $this->assertNull($rows[$name]['predicted_yield'], $name.' has no rice farms: no estimate');
            }
        }

        $layers = app(\App\Services\Risk\BarangayMapLayers::class)->layers('en', '2weeks', 'week');
        $numbers = $layers['yield']['barangays']['Prenza']['numbers'] ?? [];
        $this->assertContains(number_format((float) $prenza['predicted_yield'], 2).' t/ha', $numbers);
        $this->assertContains('baseline', $numbers);
    }

    public function test_climora_answers_a_yield_question_with_the_labelled_baseline(): void
    {
        [$farmer] = $this->farmerWithFarm(2.0, 'Irrigated', 'Prenza');
        $expected = $this->expected(\App\Support\RiceSeason::forMonth((int) now('Asia/Manila')->month), 'Prenza', 'Irrigated', 2.0);

        // 2026-12-07 (TC-AI-004 / TC-AI-014): "my expected yield" with no saved estimate is now "not available" (no
        // number, see Sqa20261207/ClimoraStoredYieldTest); asking Climora to estimate still gives the labelled baseline.
        $answer = (string) $this->actingAs($farmer)->postJson(route('ai-chat.message'), ['question' => 'Estimate my yield'])->assertOk()->json('chat.answer');

        $this->assertStringContainsString(number_format($expected['t_ha'], 2).' tons per hectare', $answer);
        $this->assertStringContainsString('not a model prediction', $answer);
        $this->assertStringContainsString('Range in those seasons', $answer);
        // TC-USB-003 (2026-12-07): plain words for a farmer, not MAE / RMSE.
        $this->assertStringContainsString('usually off by about', $answer);
        $this->assertStringNotContainsString('MAE', $answer);
        $this->assertStringNotContainsString('RMSE', $answer);
    }

    // ------------------------------------------------------------------ the switch

    public function test_a_model_that_beats_the_baseline_is_used_instead(): void
    {
        config(['prediction.rice_yield.accuracy_verified' => true,
            'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        $calls = new \ArrayObject();
        $this->mock(RiceYieldPredictionService::class, fn ($mock) => $mock->shouldReceive('predictForUser')->andReturnUsing(function () use ($calls) {
            $calls->append(1);

            return ['success' => true, 'yield_tons_per_hectare' => 4.6, 'predicted_yield' => 4.6, 'predicted_yield_low' => 4.0, 'predicted_yield_high' => 5.0];
        }));
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Wet']);
        $request = YieldPredictionRequest::where('user_id', $farmer->id)->firstOrFail();

        (new RunYieldPredictionRequest($request->id))->handle(app(RiceYieldPredictionService::class), app(\App\Services\Prediction\SeasonYield::class));

        $request->refresh();
        $this->assertCount(1, $calls);
        $this->assertSame(YieldPredictionRequest::DONE, $request->status);
        $this->assertFalse($request->isBaseline());
        $this->assertTrue($request->showsResult());
    }

    public function test_a_model_estimate_the_gate_withholds_falls_back_to_the_baseline(): void
    {
        config(['prediction.rice_yield.accuracy_verified' => true,
            'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        $this->mock(RiceYieldPredictionService::class, fn ($mock) => $mock->shouldReceive('predictForUser')->andReturn(
            ['success' => false, 'availability' => 'withheld', 'predicted_yield' => null, 'unavailable_reason' => 'outside the training range']));
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Dry']);
        $request = YieldPredictionRequest::where('user_id', $farmer->id)->firstOrFail();

        (new RunYieldPredictionRequest($request->id))->handle(app(RiceYieldPredictionService::class), app(\App\Services\Prediction\SeasonYield::class));

        $request->refresh();
        $this->assertSame(YieldPredictionRequest::DONE, $request->status);
        $this->assertTrue($request->isBaseline());
        $this->assertEquals($this->expected('Dry', 'Balibago', 'Irrigated', 2.0)['t_ha'], (float) $request->predicted_yield);
    }

    public function test_a_stored_model_estimate_stays_hidden_while_the_baseline_is_in_use(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => 'Balibago', 'season' => 'Wet',
            'farm_type' => 'Irrigated', 'area_hectares' => 2.0, 'target_month' => YieldPredictionRequest::targetMonthFor('Wet')->toDateString(),
            'status' => YieldPredictionRequest::DONE, 'predicted_yield' => 4.20, 'total_tons' => 8.40, 'completed_at' => now(),
            'details' => ['prediction_source' => 'Trained Model API'],
        ]);

        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()
            ->assertSee(__('farmer.home.harvest.unvalidated'))
            ->assertDontSee('84 sacks per hectare');
    }
}
