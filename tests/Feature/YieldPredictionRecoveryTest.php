<?php

namespace Tests\Feature;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use App\Services\Prediction\YieldModelGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class YieldPredictionRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // TC-MYP-005 (2026-12-07): the estimate is a queued job now; here it runs at once, as a queue worker would
        // (the queue itself is checked in Sqa20261207/YieldRequestQueueTest).
        config(['services.farming_ai.queue_connection' => 'sync']);
    }

    private function approvedFarmerWithFarm(string $lang = 'en'): array
    {
        $farmer = User::factory()->farmer()->create([
            'status' => User::STATUS_ACTIVE,
            'preferred_language' => $lang,
        ]);
        $farm = Farm::query()->create([
            'user_id' => $farmer->id,
            'farm_name' => 'Farm 1',
            'barangay' => 'Humayingan',
            'farm_type' => 'Rainfed',
            'farm_size_hectares' => 29.96,
            'farm_size_method' => Farm::SIZE_EXACT,
            'is_primary' => true,
        ]);

        return [$farmer, $farm];
    }

    public function test_failed_requests_are_never_reused_or_counted_toward_pending_limit(): void
    {
        // The model path (runs once a model passes the gate; while none does the baseline is used: YieldBaselineFallbackTest).
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $target = YieldPredictionRequest::targetMonthFor('Dry')->toDateString();

        for ($i = 0; $i < YieldPredictionControllerLimitHelper::maxPending(); $i++) {
            YieldPredictionRequest::query()->create([
                'user_id' => $farmer->id,
                'farm_id' => $farm->id,
                'scope' => YieldPredictionRequest::SCOPE_FARM,
                'barangay' => 'Humayingan',
                'season' => 'Dry',
                'farm_type' => 'Rainfed',
                'area_hectares' => 29.96,
                'target_month' => $target,
                'status' => YieldPredictionRequest::FAILED,
                'error' => __('yield_request.preparing_weather'),
                'completed_at' => now(),
            ]);
        }

        $this->mock(RiceYieldPredictionService::class, function ($mock): void {
            $mock->shouldReceive('predictForUser')->once()->andReturn([
                'success' => true,
                'yield_tons_per_hectare' => 4.15,
                'predicted_yield' => 4.15,
                'uncertainty' => 0.25,
            ]);
        });

        $this->actingAs($farmer)
            ->post('/analysis/yield', [
                'farm_id' => $farm->id,
                'season' => 'Dry',
            ])
            ->assertRedirect(route('analysis.yield'))
            ->assertSessionHas('success');

        $latest = YieldPredictionRequest::query()->latest('id')->first();
        $this->assertNotNull($latest);
        $this->assertSame(YieldPredictionRequest::DONE, $latest->status);
        $this->assertSame(4.15, (float) $latest->predicted_yield);
    }

    public function test_missing_future_weather_queues_refresh_predictions_and_logs_technical_details(): void
    {
        // The model path (runs once a model passes the gate; while none does the baseline is used: YieldBaselineFallbackTest).
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $target = YieldPredictionRequest::targetMonthFor('Dry')->toDateString();

        $req = YieldPredictionRequest::query()->create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => YieldPredictionRequest::SCOPE_FARM,
            'barangay' => 'Humayingan',
            'season' => 'Dry',
            'farm_type' => 'Rainfed',
            'area_hectares' => 29.96,
            'target_month' => $target,
            'status' => YieldPredictionRequest::QUEUED,
        ]);

        $this->mock(RiceYieldPredictionService::class, function ($mock): void {
            $mock->shouldReceive('predictForUser')->andReturn([
                'success' => false,
                'missing_inputs' => ['rainfall_6m', 'temp_6m', 'seasonal_rainfall', 'seasonal_temp'],
                'api_error' => 'Missing seasonal weather inputs.',
            ]);
        });

        config(['queue.default' => 'database']);
        Artisan::shouldReceive('call')->zeroOrMoreTimes()->andReturn(0);
        Artisan::shouldReceive('queue')->once()->with('iclimate:refresh-predictions')->andReturn(0);
        Log::spy();

        (new RunYieldPredictionRequest($req->id))->handle(
            app(RiceYieldPredictionService::class),
            app(\App\Services\Prediction\SeasonYield::class),
        );

        $req->refresh();
        $this->assertSame(YieldPredictionRequest::FAILED, $req->status);
        $this->assertSame(__('yield_request.preparing_weather'), $req->error);
        $this->assertStringNotContainsString('rainfall_6m', (string) $req->error);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $msg, array $ctx): bool => str_contains($msg, 'Yield prediction')
                && in_array('rainfall_6m', $ctx['missing_inputs'] ?? [], true)
        );
    }

    public function test_comparison_does_not_show_stale_estimate_when_latest_request_failed(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $target = YieldPredictionRequest::targetMonthFor('Dry')->toDateString();

        YieldPredictionRequest::query()->create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => YieldPredictionRequest::SCOPE_FARM,
            'barangay' => 'Humayingan',
            'season' => 'Dry',
            'farm_type' => 'Rainfed',
            'area_hectares' => 29.96,
            'target_month' => $target,
            'status' => YieldPredictionRequest::DONE,
            'predicted_yield' => 3.22,
            'total_tons' => 96.47,
            'created_at' => now()->subHour(),
            'completed_at' => now()->subHour(),
        ]);

        YieldPredictionRequest::query()->create([
            'user_id' => $farmer->id,
            'farm_id' => $farm->id,
            'scope' => YieldPredictionRequest::SCOPE_FARM,
            'barangay' => 'Humayingan',
            'season' => 'Dry',
            'farm_type' => 'Rainfed',
            'area_hectares' => 29.96,
            'target_month' => $target,
            'status' => YieldPredictionRequest::FAILED,
            'error' => __('yield_request.preparing_weather'),
            'created_at' => now(),
            'completed_at' => now(),
        ]);

        $html = $this->actingAs($farmer)->get('/analysis/yield?season=Dry')->assertOk()->getContent();

        $this->assertStringContainsString('Not available', $html);
        $this->assertStringNotContainsString('Estimate 3.22 t/ha', $html);
    }

    public function test_farmer_sees_friendly_message_and_try_again_button_without_feature_names_in_en_and_fil(): void
    {
        foreach (['en' => ['preparing_weather' => 'Weather data for this season is still being prepared. Try again in a few minutes.', 'try_again' => 'Try again'],
                  'fil' => ['preparing_weather' => 'Inihahanda pa ang datos ng panahon para sa season na ito. Subukan muli pagkalipas ng ilang minuto.', 'try_again' => 'Subukan muli']] as $lang => $expected) {
            [$farmer, $farm] = $this->approvedFarmerWithFarm($lang);
            $target = YieldPredictionRequest::targetMonthFor('Dry')->toDateString();

            YieldPredictionRequest::query()->create([
                'user_id' => $farmer->id,
                'farm_id' => $farm->id,
                'scope' => YieldPredictionRequest::SCOPE_FARM,
                'barangay' => 'Humayingan',
                'season' => 'Dry',
                'farm_type' => 'Rainfed',
                'area_hectares' => 29.96,
                'target_month' => $target,
                'status' => YieldPredictionRequest::FAILED,
                'error' => 'Not enough data to predict yet (missing: rainfall_6m, temp_6m, seasonal_rainfall, seasonal_temp).',
                'completed_at' => now(),
            ]);

            $this->actingAs($farmer)->get('/analysis/yield')
                ->assertOk()
                ->assertSee($expected['preparing_weather'])
                ->assertSee($expected['try_again'])
                ->assertDontSee('rainfall_6m')
                ->assertDontSee('temp_6m')
                ->assertDontSee('seasonal_rainfall')
                ->assertDontSee('seasonal_temp');
        }
    }
}

final class YieldPredictionControllerLimitHelper
{
    public static function maxPending(): int
    {
        return \App\Http\Controllers\YieldPredictionController::MAX_PENDING;
    }
}
