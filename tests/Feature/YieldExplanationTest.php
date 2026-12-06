<?php

namespace Tests\Feature;

use App\Events\PredictionChanged;
use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\User;
use App\Models\YieldPrediction;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use App\Services\Prediction\YieldPredictionStore;
use App\Support\YieldExplanation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class YieldExplanationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reasons_match_shap_sign_and_never_include_season_or_month(): void
    {
        $shapContributions = [
            'season' => ['feature' => 'season', 'shap' => -0.90, 'input' => 1, 'usual' => 1, 'diff' => 0, 'direction' => 'lower'],
            'month' => ['feature' => 'month', 'shap' => -0.80, 'input' => 3, 'usual' => 3, 'diff' => 0, 'direction' => 'lower'],
            'tmax' => ['feature' => 'tmax', 'shap' => -0.32, 'input' => 33.7, 'usual' => 32.5, 'diff' => 1.2, 'direction' => 'higher'],
            'rainfall' => ['feature' => 'rainfall', 'shap' => -0.18, 'input' => 10.0, 'usual' => 50.0, 'diff' => -40.0, 'direction' => 'lower'],
            'tmin' => ['feature' => 'tmin', 'shap' => -0.09, 'input' => 24.5, 'usual' => 23.5, 'diff' => 1.0, 'direction' => 'higher'],
            'rh' => ['feature' => 'rh', 'shap' => 0.25, 'input' => 85.0, 'usual' => 78.0, 'diff' => 7.0, 'direction' => 'higher'],
        ];

        $lowerReasons = YieldExplanation::selectReasons(null, $shapContributions, 'lower');
        $this->assertCount(2, $lowerReasons);
        $this->assertSame(['tmax', 'rainfall'], array_column($lowerReasons, 'feature'));
        $this->assertLessThan(-0.05, $lowerReasons[0]['shap']);
        $this->assertLessThan(-0.05, $lowerReasons[1]['shap']);
        $this->assertNotContains('season', array_column($lowerReasons, 'feature'));
        $this->assertNotContains('month', array_column($lowerReasons, 'feature'));

        $higherReasons = YieldExplanation::selectReasons(null, $shapContributions, 'higher');
        $this->assertCount(1, $higherReasons);
        $this->assertSame('rh', $higherReasons[0]['feature']);
        $this->assertGreaterThan(0.05, $higherReasons[0]['shap']);

        $this->assertSame([], YieldExplanation::selectReasons(null, $shapContributions, 'normal'));
        $this->assertSame([], YieldExplanation::displayReasons(null, $shapContributions, 'normal'));

        $tinyShap = [
            'tmax' => ['feature' => 'tmax', 'shap' => -0.02, 'input' => 32.6, 'usual' => 32.5, 'diff' => 0.1, 'direction' => 'higher'],
            'rainfall' => ['feature' => 'rainfall', 'shap' => -0.04, 'input' => 20.0, 'usual' => 21.5, 'diff' => -1.5, 'direction' => 'lower'],
        ];
        $fallback = YieldExplanation::displayReasons(null, $tinyShap, 'lower');
        $this->assertCount(1, $fallback);
        $this->assertSame('The weather looks close to usual; the estimate is just slightly different.', $fallback[0]['text']);
    }

    public function test_reasons_are_saved_with_yield_request_and_included_in_realtime_event_and_ui(): void
    {
        // The model path (runs once a model passes the gate; while none does the baseline is used: YieldBaselineFallbackTest).
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        $farmer = User::factory()->farmer()->create([
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Humayingan',
        ]);
        $farm = Farm::query()->create([
            'user_id' => $farmer->id,
            'farm_name' => 'Farm 1',
            'barangay' => 'Humayingan',
            'farm_type' => 'Rainfed',
            'farm_size_hectares' => 2.50,
            'is_primary' => true,
            'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        $target = YieldPredictionRequest::targetMonthFor('Dry');

        $shapReasons = [
            ['feature' => 'tmax', 'shap' => -0.28, 'input' => 33.7, 'usual' => 32.5, 'diff' => 1.2, 'direction' => 'higher'],
            ['feature' => 'rainfall', 'shap' => -0.14, 'input' => 18.0, 'usual' => 58.0, 'diff' => -40.0, 'direction' => 'lower'],
        ];
        $shapContributions = [
            'tmax' => $shapReasons[0],
            'rainfall' => $shapReasons[1],
            'tmin' => ['feature' => 'tmin', 'shap' => -0.02, 'input' => 24.3, 'usual' => 23.5, 'diff' => 0.8, 'direction' => 'higher'],
            'rh' => ['feature' => 'rh', 'shap' => 0.04, 'input' => 76.0, 'usual' => 74.0, 'diff' => 2.0, 'direction' => 'higher'],
        ];

        $this->mock(RiceYieldPredictionService::class, function ($mock) use ($shapReasons, $shapContributions): void {
            $mock->shouldReceive('predictForUser')->once()->andReturn([
                'success' => true,
                'yield_tons_per_hectare' => 3.10,
                'predicted_yield' => 3.10,
                'predicted_yield_low' => 2.21,
                'predicted_yield_high' => 3.49,
                'reasons' => $shapReasons,
                'shap_contributions' => $shapContributions,
                'expected_value' => 3.95,
                'uncertainty' => 0.25,
                'source_name' => 'Farming AI API trained rice yield model',
            ]);
        });

        Event::fake([PredictionChanged::class]);

        $predictionRequest = YieldPredictionRequest::query()->create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => YieldPredictionRequest::SCOPE_FARM,
            'barangay' => 'Humayingan',
            'season' => 'Dry',
            'farm_type' => 'Rainfed',
            'area_hectares' => 2.50,
            'target_month' => $target->toDateString(),
            'status' => YieldPredictionRequest::QUEUED,
        ]);

        app()->call([new RunYieldPredictionRequest($predictionRequest->id), 'handle']);

        $fresh = $predictionRequest->fresh();
        $this->assertSame(YieldPredictionRequest::DONE, $fresh->status);
        $this->assertEquals($shapReasons, $fresh->details['reasons']);

        Event::assertDispatched(PredictionChanged::class, function (PredictionChanged $event) use ($fresh): bool {
            if ($event->kind !== 'yield_request' || $event->status !== 'completed') {
                return false;
            }
            $payload = $event->broadcastWith();

            return $payload['reference'] === (string) $fresh->id
                && $payload['verdict'] === 'lower'
                && count($payload['reasons']) === 2
                && $payload['reasons'][0]['feature'] === 'tmax'
                && $payload['reasons'][1]['feature'] === 'rainfall'
                && ! empty($payload['updated_at_human']);
        });

        $this->actingAs($farmer)
            ->getJson(route('analysis.yield.status', $fresh))
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('verdict', 'lower')
            ->assertJsonCount(2, 'reasons')
            ->assertJsonPath('reasons.0.feature', 'tmax');

        config(['prediction.rice_yield.gate' => 'label']);

        $this->actingAs($farmer)
            ->get(route('analysis.yield'))
            ->assertOk()
            ->assertSee('Why lower?')
            ->assertSee('Hotter days than usual (+1.2°C). Heat can dry the palay and make grains lighter.')
            ->assertSee('Less rain than usual (−40 mm). The field may lack water.')
            ->assertSee('Updated:');

        $farmer->forceFill(['preferred_language' => 'fil'])->save();

        config(['prediction.rice_yield.gate' => 'label']);

        $this->actingAs($farmer)
            ->get(route('analysis.yield'))
            ->assertOk()
            ->assertSee('Bakit mas mababa?')
            ->assertSee('Na-update:');
    }

    public function test_yield_prediction_store_saves_reasons_and_broadcasts_realtime_event_when_estimate_changes(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED]);
        $farm = Farm::query()->create([
            'user_id' => $farmer->id,
            'farm_name' => 'Farm 1',
            'barangay' => 'Humayingan',
            'farm_type' => 'Rainfed',
            'farm_size_hectares' => 2.50,
            'is_primary' => true,
            'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        Event::fake([PredictionChanged::class]);

        $reasons = [
            ['feature' => 'rh', 'shap' => 0.22, 'input' => 86.0, 'usual' => 78.0, 'diff' => 8.0, 'direction' => 'higher'],
        ];

        app(YieldPredictionStore::class)->saveFarm($farm, [
            'predicted_yield' => 4.75,
            'predicted_yield_low' => 3.86,
            'predicted_yield_high' => 5.14,
            'usual' => 4.10,
            'reasons' => $reasons,
            'target_month' => CarbonImmutable::now('Asia/Manila')->format('Y-m'),
            'model_version' => 'v2',
            'model_input' => ['season' => 'Dry', 'rainfall' => 25.0],
            'ran_at' => CarbonImmutable::now('Asia/Manila')->toIso8601String(),
        ], 'Dry season 2026–2027');

        $saved = YieldPrediction::query()->where('farm_id', $farm->id)->first();
        $this->assertNotNull($saved);
        $this->assertEquals($reasons, $saved->reasons);

        Event::assertDispatched(PredictionChanged::class, function (PredictionChanged $event) use ($farmer): bool {
            $payload = $event->broadcastWith();

            return $event->kind === 'yield_prediction'
                && $event->recipientId === $farmer->id
                && $payload['verdict'] === 'higher'
                && count($payload['reasons']) === 1
                && $payload['reasons'][0]['feature'] === 'rh';
        });
    }
}
