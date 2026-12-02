<?php

namespace Tests\Feature;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Services\Prediction\RiceYieldPredictionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\PreparesPredictions;
use Tests\TestCase;

/**
 * RF v2 predicts t/ha without the farm area (owner decision 2026-12-02). Without an area there is a t/ha result and no
 * total; with one, the total is t/ha × area and may not be missing. Chat answers a farmer who has no farm size.
 */
class YieldWithoutFarmAreaTest extends TestCase
{
    use PreparesPredictions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // The gate is tested in YieldModelGateTest.
        config(['prediction.rice_yield.gate' => 'off', 'services.groq.enabled' => false]);
        Http::fake(['127.0.0.1:19999/predict' => Http::response([
            'rice_yield_prediction' => ['predicted_yield' => 4.5, 'unit' => 'tons/hectare'], 'confidence_score' => 80,
        ])]);
        $this->preparePredictions();
        $this->recordRecentClimate();
    }

    private function farmer(?float $area, string $language = 'en'): User
    {
        $user = User::factory()->create(['role' => User::ROLE_FARMER, 'barangay' => 'Prenza', 'preferred_language' => $language]);
        FarmerProfile::factory()->create(['user_id' => $user->id, 'barangay' => 'Prenza', 'farm_area' => $area, 'farm_type' => 'Irrigated']);
        Farm::query()->where('user_id', $user->id)->update(['verification_status' => Farm::VERIFICATION_APPROVED, 'verified_at' => now()]);

        return $user->fresh()->load('farmerProfile');
    }

    /** @return array<string, mixed> */
    private function predict(?float $area): array
    {
        return app(RiceYieldPredictionService::class)->predictForUser(
            CarbonImmutable::now('Asia/Manila')->addMonthNoOverflow()->startOfMonth(), 'Irrigated', $area, $this->farmer($area));
    }

    /** @return array<string, mixed> */
    private function ask(User $user, string $question): array
    {
        return $this->actingAs($user)->postJson(route('ai-chat.message'), ['question' => $question])->assertOk()->json('chat');
    }

    public function test_without_an_area_the_yield_is_per_hectare_and_the_total_is_null(): void
    {
        $result = $this->predict(null);

        $this->assertTrue($result['success']);
        $this->assertSame(4.5, $result['yield_tons_per_hectare']);
        $this->assertNull($result['farm_area_hectares']);
        $this->assertNull($result['estimated_total_production_tons']);
    }

    public function test_with_an_area_the_total_is_the_yield_times_the_area(): void
    {
        $result = $this->predict(2.0);

        $this->assertSame(4.5, $result['yield_tons_per_hectare']);
        $this->assertSame(2.0, $result['farm_area_hectares']);
        $this->assertSame(9.0, $result['estimated_total_production_tons']);
    }

    public function test_with_an_area_the_area_and_the_total_stay_required(): void
    {
        $check = new \ReflectionMethod(RiceYieldPredictionService::class, 'assertCompleteResult');
        foreach (['farm_area_hectares', 'estimated_total_production_tons'] as $field) {
            $result = $this->predict(2.0);
            $result[$field] = null;
            try {
                $check->invoke(app(RiceYieldPredictionService::class), $result);
                $this->fail($field.' must be required when the area is known');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($field, $e->getMessage());
            }
        }
    }

    public function test_chat_answers_irrigation_and_planting_for_a_farmer_with_no_farm_size(): void
    {
        $farmer = $this->farmer(null);
        foreach ([
            'Irrigation Recommendation' => 'Rainfall is 60mm, humidity 50%. Should I irrigate?',
            'Planting Recommendation' => 'Should I plant rice this week?',
        ] as $intent => $question) {
            $chat = $this->ask($farmer, $question);
            $this->assertSame($intent, $chat['intent']);
            $this->assertStringNotContainsString('could not complete', $chat['answer']);
            $this->assertEquals(4.5, data_get($chat, 'rice_yield_prediction.predicted_yield'));
            $this->assertNull(data_get($chat, 'rice_yield_prediction.estimated_total_production_tons'));
            $this->assertNull(data_get($chat, 'prediction_result.error'));
        }
    }

    public function test_chat_asks_for_the_size_on_a_yield_question_then_uses_it_for_the_total(): void
    {
        $farmer = $this->farmer(null);

        $chat = $this->ask($farmer, 'Predict my rice yield');
        $this->assertStringContainsString('What farm area in hectares', $chat['answer']);

        $chat = $this->ask($farmer, 'Predict my rice yield for 2 hectares');
        $this->assertEquals(4.5, data_get($chat, 'rice_yield_prediction.predicted_yield'));
        $this->assertEquals(9.0, data_get($chat, 'rice_yield_prediction.estimated_total_production_tons'));
        $this->assertStringContainsString('9.0 tons for your farm', $chat['answer']);
    }

    public function test_a_stored_barangay_estimate_gives_no_total_to_a_farmer_with_no_farm_size(): void
    {
        app(\App\Services\Prediction\YieldPredictionStore::class)->saveBarangay('Prenza', [
            'predicted_yield' => 4.2, 'basis' => 'barangay_model', 'farms_used' => 0, 'area_hectares' => 55.0, 'season_label' => 'Wet',
        ]);

        $chat = $this->ask($this->farmer(null), 'Predict my rice yield');
        $this->assertSame('Stored Yield Prediction', $chat['source_type']);
        $this->assertNull(data_get($chat, 'rice_yield_prediction.estimated_total_production_tons'));
        $this->assertStringNotContainsString('tons total', $chat['answer']);

        $chat = $this->ask($this->farmer(2.0), 'Predict my rice yield');
        $total = data_get($chat, 'rice_yield_prediction.predicted_yield') * 2.0;
        $this->assertEquals(round($total, 2), data_get($chat, 'rice_yield_prediction.estimated_total_production_tons'));
    }

    public function test_chat_gives_the_total_to_a_farmer_with_a_farm_size(): void
    {
        $chat = $this->ask($this->farmer(2.0), 'Should I plant rice this week?');

        $this->assertEquals(9.0, data_get($chat, 'rice_yield_prediction.estimated_total_production_tons'));
    }
}
