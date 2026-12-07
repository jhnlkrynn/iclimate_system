<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\Farm;
use App\Models\MonthlyWeatherPrediction;
use App\Models\User;
use App\Models\YieldPrediction;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\YieldBaselineEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TC-AI-004: "What is my expected harvest?" is answered with the farmer's stored estimate (farm, season, t/ha); no new
 * figure is worked out, for this farm or another. TC-AI-014: when the data is missing, Climora says it is not
 * available and shows no number.
 */
class ClimoraStoredYieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'LLM text that must not be used for figures.']]]], 200)]);
    }

    /** @return array{0: User, 1: Farm, 2: Farm} */
    private function farmerWithTwoFarms(): array
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'ai_language' => 'English']);
        $main = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid sa Cumba', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        $second = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid sa Kapito', 'barangay' => 'Kapito', 'farm_type' => 'Rainfed',
            'farm_size_hectares' => 0.5, 'is_primary' => false, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return [$farmer, $main, $second];
    }

    private function stored(User $farmer, Farm $farm, float $tHa): YieldPredictionRequest
    {
        return YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => $farm->barangay, 'season' => 'Dry',
            'farm_type' => $farm->farm_type, 'area_hectares' => (float) $farm->farm_size_hectares, 'target_month' => '2027-03-01',
            'status' => YieldPredictionRequest::DONE, 'predicted_yield' => $tHa, 'total_tons' => round($tHa * (float) $farm->farm_size_hectares, 2),
            'details' => ['method' => YieldBaselineEstimate::METHOD], 'completed_at' => now(),
        ]);
    }

    private function ask(User $user, string $question): string
    {
        return (string) $this->actingAs($user)->postJson(route('ai-chat.message'), ['question' => $question])->assertOk()->json('chat.answer');
    }

    private function assertNoModelOrNewEstimate(int $requestsBefore): void
    {
        $this->assertSame($requestsBefore, YieldPredictionRequest::count(), 'no new prediction request');
        $this->assertSame(0, YieldPrediction::count(), 'no new stored prediction');
        Http::assertNotSent(fn (HttpRequest $r): bool => str_starts_with($r->url(), rtrim((string) config('services.farming_ai.url'), '/')));
    }

    public function test_TC_AI_004_answers_with_the_farms_stored_estimate_farm_season_and_t_ha(): void
    {
        [$farmer, $main] = $this->farmerWithTwoFarms();
        $this->stored($farmer, $main, 3.78);
        $before = YieldPredictionRequest::count();

        $answer = $this->ask($farmer, 'What is my expected harvest?');

        $this->assertStringContainsString('Bukid sa Cumba', $answer);
        $this->assertStringContainsString('Dry season', $answer);
        $this->assertStringContainsString('3.78 t/ha', $answer);
        $this->assertStringContainsString('7.56 t for 2.00 ha', $answer);
        $this->assertStringContainsString('not a model prediction', $answer, 'the baseline is labelled');
        $this->assertNoModelOrNewEstimate($before);
    }

    public function test_TC_AI_004_never_uses_or_computes_a_figure_for_a_different_farm(): void
    {
        [$farmer, , $second] = $this->farmerWithTwoFarms();
        $this->stored($farmer, $second, 2.91);              // only the OTHER farm has an estimate
        $before = YieldPredictionRequest::count();

        $answer = $this->ask($farmer, 'What is my expected harvest?');

        $this->assertStringContainsString('Bukid sa Cumba', $answer, 'about the farm being viewed');
        $this->assertStringContainsString('not available', $answer);
        $this->assertStringNotContainsString('2.91', $answer);
        $this->assertDoesNotMatchRegularExpression('/\d+(\.\d+)?\s*(t\/ha|tons?|tonelada)/i', $answer, 'no invented number');
        $this->assertNoModelOrNewEstimate($before);

        // Naming the other farm answers with that farm's own stored figure.
        $this->assertStringContainsString('2.91 t/ha', $this->ask($farmer, 'What is my expected harvest on farm 2?'));
    }

    public function test_TC_AI_014_no_stored_estimate_means_no_number(): void
    {
        [$farmer] = $this->farmerWithTwoFarms();

        $answer = $this->ask($farmer, 'What is my expected harvest?');

        $this->assertStringContainsString('not available', $answer);
        $this->assertDoesNotMatchRegularExpression('/\d+(\.\d+)?\s*(t\/ha|tons?|tonelada)/i', $answer);
        $this->assertNoModelOrNewEstimate(0);
    }

    public function test_TC_AI_014_no_forecast_six_months_ahead_means_no_number(): void
    {
        [$farmer] = $this->farmerWithTwoFarms();
        $month = now('Asia/Manila')->startOfMonth()->addMonths(6);
        $this->assertSame(0, MonthlyWeatherPrediction::query()->count());

        $answer = $this->ask($farmer, 'What will the rainfall be in '.$month->format('F Y').'?');

        $this->assertStringContainsString('not available', $answer);
        $this->assertStringContainsString($month->format('F Y'), $answer);
        $this->assertDoesNotMatchRegularExpression('/\d+(\.\d+)?\s*(mm|°C|millimet)/i', $answer, 'no invented weather figure');
    }
}
