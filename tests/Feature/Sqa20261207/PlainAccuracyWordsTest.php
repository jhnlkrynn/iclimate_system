<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\User;
use App\Support\YieldBaselineDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TC-USB-003 (2026-12-07): Rice Farmer pages and Climora's answers to farmers say how far the estimate is usually off
 * ("usually off by about 0.52 t/ha"), never "MAE" or "RMSE". MAO Staff keep the technical terms. The page and Climora
 * checks with real requests are in YieldBaselineFallbackTest and Section08YieldBaselineRerunTest (TC-YLD-010).
 */
class PlainAccuracyWordsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function baseline(): array
    {
        return ['season' => 'Wet', 'season_count' => 5, 'low' => 1.9, 'high' => 3.95, 'data_from' => 'WS 2021', 'data_to' => 'WS 2025',
            'seasons_used' => [], 'sources' => [], 'held_out' => ['count' => 4, 'from' => 'WS 2022', 'to' => 'WS 2025', 'mae' => 0.5163, 'rmse' => 0.7311]];
    }

    public function test_a_rice_farmer_reads_plain_words_with_the_same_figure(): void
    {
        $this->actingAs(User::factory()->farmer()->create());

        $line = YieldBaselineDisplay::provenance($this->baseline())['held_out'];

        $this->assertSame('Checked against 4 past seasons (WS 2022 to WS 2025): this kind of estimate is usually off by about 0.52 t/ha.', $line);
        $this->assertDoesNotMatchRegularExpression('/\b(MAE|RMSE)\b/', $line);
        $this->assertSame('Sinubok sa 4 nakaraang season (WS 2022 hanggang WS 2025): karaniwang nalalayo ang ganitong taya nang mga 0.52 t/ha.',
            YieldBaselineDisplay::provenance($this->baseline(), 'fil')['held_out']);
    }

    public function test_climora_gives_a_farmers_saved_estimate_with_the_plain_accuracy_line(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => 'x']]]], 200)]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'ai_language' => 'English']);
        $farm = \App\Models\Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid sa Cumba', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0, 'is_primary' => true, 'verification_status' => \App\Models\Farm::VERIFICATION_APPROVED]);
        \App\Models\YieldPredictionRequest::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => 'Cumba', 'season' => 'Dry',
            'farm_type' => 'Irrigated', 'area_hectares' => 2.0, 'target_month' => '2027-03-01', 'status' => \App\Models\YieldPredictionRequest::DONE,
            'predicted_yield' => 3.78, 'total_tons' => 7.56, 'completed_at' => now(),
            'details' => ['method' => \App\Services\Prediction\YieldBaselineEstimate::METHOD, 'baseline' => $this->baseline()]]);

        $answer = (string) $this->actingAs($farmer)->postJson(route('ai-chat.message'), ['question' => 'What is my expected harvest?'])->assertOk()->json('chat.answer');

        $this->assertStringContainsString('3.78 t/ha', $answer);
        $this->assertStringContainsString('this kind of estimate is usually off by about 0.52 t/ha.', $answer);
        $this->assertDoesNotMatchRegularExpression('/(MAE|RMSE)/', $answer);
    }

    public function test_mao_staff_keep_mae_and_rmse(): void
    {
        $this->actingAs(User::factory()->maoPersonnel()->create());

        $line = YieldBaselineDisplay::provenance($this->baseline())['held_out'];

        $this->assertStringContainsString('average miss (MAE) 0.52 t/ha, RMSE 0.73 t/ha', $line);
    }

    public function test_no_farmer_facing_text_names_mae_or_rmse(): void
    {
        foreach (['en', 'fil'] as $locale) {
            $farmer = require lang_path("{$locale}/farmer.php");
            array_walk_recursive($farmer, fn ($text, $key) => $this->assertDoesNotMatchRegularExpression('/\b(MAE|RMSE)\b/', (string) $text, "{$locale}/farmer.php {$key}"));
            $this->assertDoesNotMatchRegularExpression('/\b(MAE|RMSE)\b/', (require lang_path("{$locale}/yield_request.php"))['baseline']['held_out_plain']);
        }
        foreach (['analysis/yield.blade.php', 'analysis/partials/yield-baseline.blade.php', 'components/ai-chat-widget.blade.php'] as $view) {
            $this->assertDoesNotMatchRegularExpression('/\b(MAE|RMSE)\b/', (string) file_get_contents(resource_path('views/'.$view)), $view);
        }
    }
}
