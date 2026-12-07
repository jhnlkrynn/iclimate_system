<?php

namespace Tests\Feature\TestCaseDoc;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use App\Services\Prediction\SeasonYield;
use App\Services\Prediction\YieldBaselineEstimate;
use App\Services\Prediction\YieldModelGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * Re-run 2026-12-06 of TC-ACC-001 and the 10 yield cases it held back, against their revised expected results
 * (adviser-approved 2026-12-06): an estimate is the model's or the labelled baseline estimate. Run with the production
 * settings: gate "withhold", accuracy not verified, no held-out Lian result for the deployed model, so every estimate
 * is the baseline. The model is never called.
 */
class Section08YieldBaselineRerunTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false, 'prediction.rice_yield.lian_held_out' => null]);
        $this->mock(RiceYieldPredictionService::class, fn ($mock) => $mock->shouldNotReceive('predictForUser'));
    }

    private function farmerWithFarm(?float $size = 2.0, string $type = 'Irrigated'): array
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => 'Balibago']);
        $farm = Farm::create([
            'user_id' => $u->id, 'farm_name' => 'Yield Field', 'barangay' => 'Balibago', 'farm_type' => $type,
            'farm_size_hectares' => $size, 'farm_size_method' => $size !== null ? Farm::SIZE_EXACT : Farm::SIZE_UNKNOWN,
            'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        return [$u, $farm];
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function finish(YieldPredictionRequest $request): YieldPredictionRequest
    {
        (new RunYieldPredictionRequest($request->id))->handle(app(RiceYieldPredictionService::class), app(SeasonYield::class));

        return $request->fresh();
    }

    private function farmerRequest(User $farmer, Farm $farm, string $season, array $extra = []): YieldPredictionRequest
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => $season] + $extra)->assertRedirect(route('analysis.yield'));

        return YieldPredictionRequest::where('user_id', $farmer->id)->latest('id')->firstOrFail();
    }

    private function baseline(string $season, ?string $barangay, ?string $type, ?float $area): array
    {
        return app(YieldBaselineEstimate::class)->estimate($season, YieldPredictionRequest::targetMonthFor($season), $barangay, $type, $area);
    }

    /** ML estimate only if it beats the baseline on held-out Lian seasons; otherwise the labelled baseline with range. */
    public function test_TC_ACC_001(): void
    {
        $this->assertTrue(YieldModelGate::usesBaseline(), 'the deployed model has not beaten the baseline on held-out Lian seasons');
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $done = $this->finish($this->farmerRequest($farmer, $farm, 'Wet'));
        $this->assertTrue($done->isBaseline());
        $this->assertNotNull($done->details['low']);
        $this->assertNotNull($done->details['high']);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('Range in those seasons:');

        // A model that beats the baseline would be used instead; one that does not, would not.
        $live = app(YieldBaselineEstimate::class)->heldOut(YieldBaselineEstimate::LEVEL_LIAN)['mae'];
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => $live - 0.01, 'r2' => 0.05]]]);
        $this->assertFalse(YieldModelGate::usesBaseline());
        config(['prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.4362, 'rmse' => 0.6901, 'r2' => -0.0939]]]);   // the deployed v2 model's LOSO result
        $this->assertTrue(YieldModelGate::usesBaseline());
    }

    public function test_TC_YLD_001(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $request = $this->farmerRequest($farmer, $farm, 'Wet');
        $this->assertSame(YieldPredictionRequest::QUEUED, $request->status);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()->assertSee(__('yield_request.preparing'));

        $done = $this->finish($request);
        $expected = $this->baseline('Wet', 'Balibago', 'Irrigated', 2.0);
        $this->assertEquals($expected['t_ha'], (float) $done->predicted_yield);
        $this->assertEquals(round($expected['t_ha'] * 2.0, 2), (float) $done->total_tons);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()
            ->assertSee('('.number_format($expected['t_ha'], 2).' t/ha)')
            ->assertSee('Whole farm (2.00 ha): about '.number_format($expected['total_tons'], 2).' t')
            ->assertSee('not a model prediction');
    }

    public function test_TC_YLD_006(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(null);
        $done = $this->finish($this->farmerRequest($farmer, $farm, 'Wet', ['area_hectares' => '1.2']));
        $this->assertEquals(1.2, (float) $done->area_hectares);
        $this->assertEquals(round((float) $done->predicted_yield * 1.2, 2), (float) $done->total_tons);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()->assertSee('Whole farm (1.20 ha)');
    }

    public function test_TC_YLD_010(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $done = $this->finish($this->farmerRequest($farmer, $farm, 'Wet'));
        $held = app(YieldBaselineEstimate::class)->heldOut(YieldBaselineEstimate::LEVEL_BARANGAY);

        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()
            ->assertSee('Method: baseline (average of past seasons, no model)')
            ->assertSee('Seasons used: WS 2021 3.85, WS 2022 3.40, WS 2023 3.95, WS 2024 1.90, WS 2025 3.80')
            ->assertSee('Data: WS 2021 to WS 2025')
            ->assertSee('Range in those seasons: '.number_format($done->details['low'], 2).'–'.number_format($done->details['high'], 2).' t/ha')
            // TC-USB-003 (2026-12-07): the same held-out figure, in plain words for a Rice Farmer.
            ->assertSee('this kind of estimate is usually off by about '.number_format($held['mae'], 2).' t/ha.')
            ->assertDontSee('MAE')
            ->assertDontSee('RMSE');
    }

    public function test_TC_YLD_013(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        // Past actual yields: Balibago's MAO records for WS 2024 and WS 2025 (the workbook's figures).
        foreach ([2024 => 2.58, 2025 => 3.18] as $year => $yield) {
            \App\Models\RiceProduction::create(['barangay' => 'Balibago', 'season' => 'Wet', 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => $yield, 'year' => $year])
                ->forceFill(['verified_at' => now()])->save();
        }
        $expected = $this->baseline('Wet', 'Balibago', 'Irrigated', 2.0);
        $page = $this->actingAs($farmer)->get(route('analysis.yield.comparison', ['farm_id' => $farm->id, 'season' => 'Wet']))->assertOk();
        $page->assertSee(number_format($expected['t_ha'], 2).' t/ha')
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('data-cmp-bar="actual"', false)
            ->assertSee('data-cmp-bar="estimate"', false);
    }

    public function test_TC_YLD_015(): void
    {
        [$farmerA, $irrigated] = $this->farmerWithFarm(2.0, 'Irrigated');
        [$farmerB, $rainfed] = $this->farmerWithFarm(2.0, 'Rainfed');
        $a = $this->finish($this->farmerRequest($farmerA, $irrigated, 'Wet'));
        $b = $this->finish($this->farmerRequest($farmerB, $rainfed, 'Wet'));

        $this->assertGreaterThan((float) $b->predicted_yield, (float) $a->predicted_yield);
        $this->assertSame($a->details['baseline']['average_before_farm_type'], $b->details['baseline']['average_before_farm_type'], 'same inputs, only the farm type differs');
        $this->actingAs($farmerB)->get(route('analysis.yield'))->assertOk()->assertSee('Rainfed adjustment')->assertSee('PSA OpenSTAT');
    }

    public function test_TC_MYP_001(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'municipal', 'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => 50])
            ->assertRedirect(route('analysis.forecast'));
        $request = YieldPredictionRequest::where('scope', 'municipal')->firstOrFail();
        $this->assertSame(YieldPredictionRequest::QUEUED, $request->status);
        $done = $this->finish($request);

        $this->assertEquals($this->baseline('Dry', null, 'Irrigated', 50)['t_ha'], (float) $done->predicted_yield);
        $this->actingAs($mao)->get(route('analysis.forecast'))->assertOk()->assertSee('All of Lian')
            ->assertSee(rtrim(rtrim(number_format((float) $done->predicted_yield, 2), '0'), '.').' t/ha')
            ->assertSee('Based on the average of past 5 dry seasons, not a model prediction.');
    }

    public function test_TC_MYP_002(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('analysis.forecast.store'), ['scope' => 'barangay', 'barangay' => 'Balibago', 'season' => 'Wet', 'farm_type' => 'Rainfed', 'area_hectares' => 25])
            ->assertRedirect(route('analysis.forecast'));
        $done = $this->finish(YieldPredictionRequest::where('scope', 'barangay')->where('barangay', 'Balibago')->firstOrFail());

        $this->assertEquals($this->baseline('Wet', 'Balibago', 'Rainfed', 25)['t_ha'], (float) $done->predicted_yield);
        $this->actingAs($mao)->get(route('analysis.forecast'))->assertOk()
            ->assertSee('Based on the average of past 5 wet seasons, not a model prediction.')
            ->assertSee('All of Lian (this barangay has fewer than 3 such seasons on record)');
    }

    public function test_TC_MYP_005(): void
    {
        $mao = $this->mao();
        $request = YieldPredictionRequest::create([
            'user_id' => $mao->id, 'scope' => 'municipal', 'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => 50,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(), 'status' => YieldPredictionRequest::QUEUED,
        ]);
        $this->actingAs($mao)->getJson(route('analysis.yield.status', $request))->assertOk()->assertJsonPath('status', 'requested');

        $seen = [];
        YieldPredictionRequest::saving(function (YieldPredictionRequest $r) use (&$seen): void {
            $seen[] = $r->status;
        });
        $this->finish($request);

        $this->assertSame([YieldPredictionRequest::PROCESSING, YieldPredictionRequest::DONE], $seen, 'queued, then running, then done');
        $this->actingAs($mao)->getJson(route('analysis.yield.status', $request))->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('method', 'baseline');
    }

    public function test_TC_MYP_007(): void
    {
        $mao = $this->mao();
        $request = YieldPredictionRequest::create([
            'user_id' => $mao->id, 'scope' => 'municipal', 'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => 10,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(), 'status' => YieldPredictionRequest::QUEUED,
        ]);
        $this->finish($request);
        $direct = $this->baseline('Dry', null, 'Irrigated', 10.0);

        $json = $this->actingAs($mao)->getJson(route('analysis.yield.status', $request))->assertOk();
        $this->assertEquals($direct['t_ha'], $json->json('predicted_yield'));
        $this->assertEquals($direct['low'], $json->json('predicted_yield_low'));
        $this->assertEquals($direct['high'], $json->json('predicted_yield_high'));
        $this->assertEquals($direct['total_tons'], $json->json('total_tons'));
    }

    public function test_TC_HMP_005(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $json = $this->actingAs($farmer)->getJson('/api/heat-map?layer=yield&period=week')->assertOk();   // the Expected yield layer
        $rows = collect($json->json('barangays'))->keyBy('name');

        foreach (\App\Support\LianBarangays::riceFarming() as $name) {
            $row = $rows[$name];
            $this->assertNotNull($row['yield']['t_ha'] ?? null, $name.' has an expected yield');
            $this->assertNotSame('unavailable', $row['level'], $name.' is coloured');
            $this->assertStringContainsString('not a model prediction', (string) $row['yield']['basis_label']);
        }
    }
}
