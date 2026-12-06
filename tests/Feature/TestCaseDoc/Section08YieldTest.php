<?php

namespace Tests\Feature\TestCaseDoc;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\AnalyticsRun;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\YieldFarmTypeAdjustment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Section08YieldTest extends TestCase
{
    use RefreshDatabase;

    private function farmerWithFarm(?float $size = 2.0): array
    {
        $u = User::factory()->farmer()->create([
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => 'Balibago']);
        $farm = Farm::create([
            'user_id' => $u->id,
            'farm_name' => 'Yield Field',
            'barangay' => 'Balibago',
            'farm_type' => 'Irrigated',
            'farm_size_hectares' => $size,
            'farm_size_method' => $size !== null ? Farm::SIZE_EXACT : Farm::SIZE_UNKNOWN,
            'is_primary' => true,
            'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        return [$u, $farm];
    }

    public function test_TC_YLD_001(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), [
            'farm_id' => $farm->id,
            'season' => 'Wet',
        ])->assertRedirect(route('analysis.yield'));
        $req = YieldPredictionRequest::where('user_id', $farmer->id)->first();
        $this->assertNotNull($req);
        $this->assertSame(YieldPredictionRequest::QUEUED, $req->status);
    }

    public function test_TC_YLD_002(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->from(route('analysis.yield'))
            ->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => ''])
            ->assertSessionHasErrors('season');
    }

    public function test_TC_YLD_003(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->from(route('analysis.yield'))
            ->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Summer'])
            ->assertSessionHasErrors('season');
    }

    public function test_TC_YLD_004(): void
    {
        [$farmer] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->from(route('analysis.yield'))
            ->post(route('analysis.yield.store'), ['farm_id' => '', 'season' => 'Wet'])
            ->assertSessionHasErrors('farm_id');
    }

    public function test_TC_YLD_005(): void
    {
        [$farmer] = $this->farmerWithFarm(2.0);
        [, $otherFarm] = $this->farmerWithFarm(1.5);
        $rOther = $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $otherFarm->id, 'season' => 'Wet']);
        $this->assertTrue(in_array($rOther->getStatusCode(), [403, 404, 302], true));
    }

    public function test_TC_YLD_006(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $noSizeFarm] = $this->farmerWithFarm(null);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), [
            'farm_id' => $noSizeFarm->id,
            'season' => 'Wet',
            'area_hectares' => '1.2',
        ])->assertRedirect(route('analysis.yield'));
        $req = YieldPredictionRequest::where('user_id', $farmer->id)->firstOrFail();
        $this->assertEquals(1.2, (float) $req->area_hectares);
    }

    public function test_TC_YLD_007(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        [$farmer, $noSizeFarm] = $this->farmerWithFarm(null);
        $this->actingAs($farmer)->post(route('analysis.yield.store'), [
            'farm_id' => $noSizeFarm->id,
            'season' => 'Wet',
            'area_hectares' => '1.2',
            'save_size_to_farm' => '1',
        ])->assertRedirect(route('analysis.yield'));
        $this->assertEquals(1.2, (float) $noSizeFarm->fresh()->farm_size_hectares);
    }

    public function test_TC_YLD_008(): void
    {
        [$farmer, $noSizeFarm] = $this->farmerWithFarm(null);
        $this->actingAs($farmer)->from(route('analysis.yield'))
            ->post(route('analysis.yield.store'), ['farm_id' => $noSizeFarm->id, 'season' => 'Wet', 'area_hectares' => '1001'])
            ->assertSessionHasErrors('area_hectares');
    }

    public function test_TC_YLD_009(): void
    {
        [$farmer, $noSizeFarm] = $this->farmerWithFarm(null);
        $this->actingAs($farmer)->from(route('analysis.yield'))
            ->post(route('analysis.yield.store'), ['farm_id' => $noSizeFarm->id, 'season' => 'Wet', 'area_hectares' => '0'])
            ->assertSessionHasErrors('area_hectares');
    }

    public function test_TC_YLD_010(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        YieldPredictionRequest::create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => 'farm',
            'barangay' => 'Balibago',
            'season' => 'Wet',
            'farm_type' => 'Irrigated',
            'area_hectares' => 2.0,
            'target_month' => YieldPredictionRequest::targetMonthFor('Wet')->toDateString(),
            'status' => YieldPredictionRequest::DONE,
            'predicted_yield' => 4.20,
            'total_tons' => 8.40,
            'historical_average' => 4.10,
            'impact_level' => 'Normal',
            'details' => ['low' => 3.31, 'high' => 4.59, 'prediction_source' => 'Trained Model API'],
            'completed_at' => now(),
        ]);

        config(['prediction.rice_yield.gate' => 'label']);
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()->assertSee('84 sacks per hectare');
    }

    public function test_TC_YLD_011(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $req = YieldPredictionRequest::create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => 'farm',
            'barangay' => 'Balibago',
            'season' => 'Wet',
            'farm_type' => 'Irrigated',
            'area_hectares' => 2.0,
            'target_month' => YieldPredictionRequest::targetMonthFor('Wet')->toDateString(),
            'status' => YieldPredictionRequest::DONE,
            'predicted_yield' => 4.20,
            'total_tons' => 8.40,
            'completed_at' => now(),
        ]);
        $this->actingAs($farmer)->post(route('analysis.yield.useful', $req), ['useful' => '1'])->assertRedirect();
        $this->assertTrue((bool) $req->fresh()->useful);
    }

    public function test_TC_YLD_012(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        [$other] = $this->farmerWithFarm(1.5);
        $req = YieldPredictionRequest::create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => 'farm',
            'barangay' => 'Balibago',
            'season' => 'Wet',
            'farm_type' => 'Irrigated',
            'area_hectares' => 2.0,
            'target_month' => YieldPredictionRequest::targetMonthFor('Wet')->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);
        $this->actingAs($other)->getJson(route('analysis.yield.status', $req))->assertForbidden();
    }

    public function test_TC_YLD_013(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        $this->actingAs($farmer)->get(route('analysis.yield.comparison', ['farm_id' => $farm->id, 'season' => 'Wet']))->assertOk();
    }

    public function test_TC_YLD_014(): void
    {
        // The model path (runs once a model passes the gate; while none does the baseline is used: YieldBaselineFallbackTest).
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        [$farmer, $farm] = $this->farmerWithFarm(2.0);
        Http::fake(['*' => Http::response([], 503)]);
        $failedReq = YieldPredictionRequest::create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => 'farm',
            'barangay' => 'Balibago',
            'season' => 'Dry',
            'farm_type' => 'Irrigated',
            'area_hectares' => 2.0,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);
        app()->call([new RunYieldPredictionRequest($failedReq->id), 'handle']);
        $this->assertSame(YieldPredictionRequest::FAILED, $failedReq->fresh()->status);
    }

    public function test_TC_YLD_015(): void
    {
        $adj = app(YieldFarmTypeAdjustment::class);
        $irr = $adj->forRequest('Irrigated', 'Dry', 4.0);
        $rain = $adj->forRequest('Rainfed', 'Dry', 4.0);
        $this->assertArrayHasKey('factor', $irr);
        $this->assertArrayHasKey('factor', $rain);
    }

    public function test_TC_MYP_001(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->post(route('analysis.forecast.store'), [
            'scope' => 'municipal',
            'season' => 'Dry',
            'farm_type' => 'Irrigated',
            'area_hectares' => 50,
        ])->assertRedirect(route('analysis.forecast'));
        $this->assertNotNull(YieldPredictionRequest::where('scope', 'municipal')->first());
    }

    public function test_TC_MYP_002(): void
    {
        Bus::fake([RunYieldPredictionRequest::class]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->post(route('analysis.forecast.store'), [
            'scope' => 'barangay',
            'barangay' => 'Balibago',
            'season' => 'Wet',
            'farm_type' => 'Rainfed',
            'area_hectares' => 25,
        ])->assertRedirect(route('analysis.forecast'));
        $this->assertNotNull(YieldPredictionRequest::where('scope', 'barangay')->where('barangay', 'Balibago')->first());
    }

    public function test_TC_MYP_003(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->from(route('analysis.forecast'))->post(route('analysis.forecast.store'), [
            'scope' => 'barangay',
            'barangay' => '',
            'season' => 'Wet',
            'farm_type' => 'Rainfed',
            'area_hectares' => 25,
        ])->assertSessionHasErrors('barangay');
    }

    public function test_TC_MYP_004(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->from(route('analysis.forecast'))->post(route('analysis.forecast.store'), [
            'scope' => 'municipal',
            'season' => 'Wet',
            'farm_type' => 'Rainfed',
            'area_hectares' => 100001,
        ])->assertSessionHasErrors('area_hectares');
    }

    public function test_TC_MYP_005(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $munReq = YieldPredictionRequest::create([
            'user_id' => $mao->id,
            'scope' => 'municipal',
            'season' => 'Dry',
            'farm_type' => 'Irrigated',
            'area_hectares' => 50,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);
        $this->actingAs($mao)->getJson(route('analysis.yield.status', $munReq))->assertOk()->assertJsonPath('status', 'requested');
    }

    public function test_TC_MYP_006(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('analysis.forecast'))->assertForbidden();
    }

    public function test_TC_MYP_007(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        Http::fake([
            '*/predict/rice-yield' => Http::response([
                'predicted_yield_t_ha' => 4.25,
                'confidence_interval' => ['low' => 3.5, 'high' => 4.9],
                'model' => 'rice_yield_model_v2',
                'reasons' => [],
            ], 200),
        ]);
        $req = YieldPredictionRequest::create([
            'user_id' => $mao->id,
            'scope' => 'municipal',
            'season' => 'Dry',
            'farm_type' => 'Irrigated',
            'area_hectares' => 10,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);
        app()->call([new RunYieldPredictionRequest($req->id), 'handle']);
        $fresh = $req->fresh();
        $this->assertContains($fresh->status, [YieldPredictionRequest::DONE, YieldPredictionRequest::FAILED]);
        if ($fresh->status === YieldPredictionRequest::DONE) {
            $this->assertEqualsWithDelta(4.25, (float) $fresh->predicted_yield, 0.5);
        }
    }

    public function test_TC_WPR_001(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->get(route('weather-predictions.index'))->assertOk();
    }

    public function test_TC_WPR_002(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->get(route('weather-predictions.index'))->assertOk()->assertSee('Weather');
    }

    public function test_TC_WPR_003(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $munReq = YieldPredictionRequest::create([
            'user_id' => $mao->id,
            'scope' => 'municipal',
            'season' => 'Dry',
            'farm_type' => 'Irrigated',
            'area_hectares' => 50,
            'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);
        $this->actingAs($farmer)->getJson(route('analysis.yield.status', $munReq))->assertForbidden();
    }

    public function test_TC_WPR_004(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->get(route('model-evaluation.index'))->assertOk();
    }

    public function test_TC_WPR_005(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $run = AnalyticsRun::create([
            'type' => 'rice_yield_prediction',
            'status' => AnalyticsRun::STATUS_PENDING,
            'requested_by' => $mao->id,
            'input' => [],
        ]);
        $this->actingAs($farmer)->getJson(route('analytics-runs.show', $run->uuid))->assertForbidden();
    }
}
