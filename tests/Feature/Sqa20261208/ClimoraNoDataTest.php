<?php

namespace Tests\Feature\Sqa20261208;

use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\AI\IntentClassifierService;
use App\Services\Prediction\YieldBaselineEstimate;
use App\Services\Weather\FarmerDashboardWeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PreparesPredictions;
use Tests\TestCase;

/**
 * TC-AI-014 (2026-12-08): Climora never gives numbers when data is missing. A month after the forecast window
 * (this month + 5, the Heat Map's forecast months), a passed month, a whole year, a day the daily forecast does not
 * reach, or a yield question for another year: no mm, °C or t/ha figures, and the reply says no forecast/estimate
 * exists. Months inside the window keep their figures; a long-term average is labelled "usual ..., not a forecast".
 */
class ClimoraNoDataTest extends TestCase
{
    use PreparesPredictions;
    use RefreshDatabase;

    private const FIGURES = '/\d+(\.\d+)?\s*(mm|°C|C temperature|t\/ha|tons?|tonelada|millimet)/iu';

    protected function setUp(): void
    {
        parent::setUp();
        // Today is Tuesday, December 8, 2026: the forecast window is December 2026 to May 2027.
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00', 'Asia/Manila'));
        // 18 prepared months, as on the server: June 2027 and later exist in the table but are not a forecast to show.
        $this->preparePredictions(18);
        // Any LLM call would return figures; none may reach an answer.
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Expect 250 mm of rain and 29 °C.']]]], 200)]);
    }

    private function farmer(string $language = 'English'): User
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'ai_language' => $language, 'preferred_language' => $language === 'English' ? 'en' : 'fil']);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_area' => 2.0]);
        Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid sa Cumba', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return $farmer;
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function ask(User $user, string $question): string
    {
        return (string) $this->actingAs($user)->postJson(route('ai-chat.message'), ['question' => $question])->assertOk()->json('chat.answer');
    }

    /** Lian daily forecast for today and the next 6 days (Dec 8–14), each with its date. */
    private function dailyForecast(): void
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = ['date' => now('Asia/Manila')->addDays($i)->toDateString(), 'condition' => 'Light rain', 'rainfall' => 1.0 + $i,
                'precipitation_probability' => 30 + $i, 'temperature_max' => 31.0 + $i / 10];
        }
        $this->mock(FarmerDashboardWeatherService::class, function ($mock) use ($days): void {
            $mock->shouldReceive('current')->andReturn(['success' => true, 'provider' => 'Test weather', 'forecast' => $days,
                'current' => ['condition' => 'Cloudy', 'temperature' => 30.0], 'timestamps' => ['server_fetched_at' => now()->toIso8601String()]]);
        });
    }

    public function test_TC_AI_014_june_2027_is_after_the_forecast_window_so_no_figures_for_farmer_and_mao(): void
    {
        $questions = ['Will it rain in June 2027?', 'How much rain in June 2027?', 'What is the temperature in June 2027?', 'Weather forecast for December 2027'];
        foreach ([$this->farmer(), $this->mao()] as $user) {
            foreach ($questions as $question) {
                $answer = $this->ask($user, $question);
                $this->assertStringContainsString('no forecast exists for that month', $answer, $question);
                $this->assertStringContainsString('December 2026 to May 2027', $answer, 'names the months that do have a forecast');
                $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer, $question.' => '.$answer);
                $this->assertStringNotContainsString('226.4', $answer);
            }
        }
    }

    public function test_TC_AI_014_filipino_reply_also_has_no_figures(): void
    {
        $answer = $this->ask($this->farmer('Tagalog'), 'Uulan ba sa Hunyo 2027?');

        $this->assertStringContainsString('walang forecast para sa buwang iyon', $answer);
        $this->assertStringContainsString('Hunyo 2027', $answer);
        $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer);
    }

    public function test_TC_AI_014_months_inside_the_window_keep_their_own_figures(): void
    {
        $farmer = $this->farmer();
        foreach (['How much rain in May 2027?' => 'May 2027', 'Rain forecast for next month' => 'January 2027', 'Will it rain in 3 months?' => 'March 2027'] as $question => $month) {
            $answer = $this->ask($farmer, $question);
            $this->assertStringContainsString('In '.$month.', expect 226.4 mm', $answer, $question);
        }
    }

    public function test_TC_AI_014_whole_years_and_past_months_get_no_figures(): void
    {
        $farmer = $this->farmer();

        foreach (['How much rain in 2028?', 'Rainfall prediction for next year'] as $question) {
            $answer = $this->ask($farmer, $question);
            $this->assertStringContainsString('no forecast exists for a whole year', $answer, $question);
            $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer, $question);
        }

        $answer = $this->ask($farmer, 'How much rain fell in June 2025?');
        $this->assertStringContainsString('already passed', $answer);
        $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer);
    }

    public function test_TC_AI_014_planting_irrigation_and_risk_advice_for_june_2027_has_no_figures_or_advice(): void
    {
        $farmer = $this->farmer();
        foreach (['Should I plant in June 2027?', 'Do I need to irrigate in June 2027?', 'Is there climate risk in June 2027?'] as $question) {
            $answer = $this->ask($farmer, $question);
            $this->assertStringContainsString('no forecast exists for that month', $answer, $question);
            $this->assertStringContainsString('cannot give weather-based advice', $answer, $question);
            $this->assertStringNotContainsString('You can plant now', $answer);
            $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer, $question);
        }
    }

    public function test_TC_AI_014_daily_questions_use_only_the_days_asked_about(): void
    {
        $this->dailyForecast();
        $farmer = $this->farmer();

        $tomorrow = $this->ask($farmer, 'Will it rain tomorrow?');
        $this->assertStringContainsString('Wednesday, Dec 9', $tomorrow);
        $this->assertStringContainsString('Rain 2 mm', $tomorrow, "tomorrow's own figure");
        $this->assertStringNotContainsString('Rain 1 mm', $tomorrow, "never today's figure");

        // Next week is Dec 14–20; the daily forecast reaches only Monday Dec 14.
        $nextWeek = $this->ask($farmer, 'Temperature next week');
        $this->assertStringContainsString('Monday, Dec 14', $nextWeek);
        $this->assertStringContainsString('Up to 31.6°C', $nextWeek);
        $this->assertStringContainsString('no forecast yet for the rest of next week', $nextWeek);
        $this->assertStringNotContainsString('Tuesday, Dec 8', $nextWeek);

        // A day past the daily forecast but inside the window: the month's forecast, labelled as the month's.
        $day = $this->ask($farmer, 'Will it rain on December 25, 2026?');
        $this->assertStringContainsString('There is no day-by-day forecast for December 25, 2026 yet. This is the forecast for December 2026 as a whole:', $day);

        // A day after the window: nothing.
        $far = $this->ask($farmer, 'Will it rain on June 15, 2027?');
        $this->assertStringContainsString('no forecast exists for that date', $far);
        $this->assertDoesNotMatchRegularExpression(self::FIGURES, $far);
    }

    public function test_TC_AI_014_the_usual_weather_is_labelled_not_a_forecast(): void
    {
        $answer = $this->ask($this->farmer(), 'What is the usual rainfall in June?');

        $this->assertStringContainsString('Usual for June, not a forecast:', $answer);
        $this->assertStringContainsString("PAGASA's Ambulong station", $answer);
        $this->assertStringNotContainsString('226.4', $answer, 'not the stored June 2027 model output');
    }

    public function test_TC_AI_014_yield_for_another_year_has_no_number(): void
    {
        $farmer = $this->farmer();
        $farm = Farm::query()->where('user_id', $farmer->id)->firstOrFail();
        YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => 'Cumba', 'season' => 'Dry', 'farm_type' => 'Irrigated',
            'area_hectares' => 2.0, 'target_month' => '2027-03-01', 'status' => YieldPredictionRequest::DONE, 'predicted_yield' => 4.35,
            'total_tons' => 8.70, 'details' => ['method' => YieldBaselineEstimate::METHOD], 'completed_at' => now(),
        ]);

        foreach (['What is my expected yield for the 2028 dry season?', 'Ilang kaban ang aanihin ko sa 2028?', 'Predict my yield for 2 hectares in 2028'] as $question) {
            $answer = $this->ask($farmer, $question);
            $this->assertStringContainsString('2028', $answer, $question);
            $this->assertStringNotContainsString('4.35', $answer, $question);
            $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer, $question.' => '.$answer);
        }

        // The season the estimate is for still gets it.
        $this->assertStringContainsString('4.35 t/ha', $this->ask($farmer, 'What is my expected yield for the 2027 dry season?'));
    }

    public function test_TC_AI_014_staff_yield_question_for_another_year_has_no_number(): void
    {
        $answer = $this->ask($this->mao(), 'What is the expected yield for the 2028 wet season?');

        $this->assertStringContainsString('There is no yield estimate for Wet season (May–Oct) 2028', $answer);
        $this->assertDoesNotMatchRegularExpression(self::FIGURES, $answer);
    }

    public function test_TC_AI_014_periods_are_read_from_the_question(): void
    {
        $this->assertSame('2026-12-25', IntentClassifierService::namedDay('will it rain on december 25, 2026?'));
        $this->assertSame('2027-06-15', IntentClassifierService::namedDay('ulan sa 15 hunyo 2027'));
        $this->assertSame('2027-01-05', IntentClassifierService::namedDay('rain on january 5'));
        $this->assertNull(IntentClassifierService::namedDay('may 2 ektarya ako'));
        $this->assertSame(3, IntentClassifierService::monthsAhead('will it rain in 3 months?'));
        $this->assertSame(2, IntentClassifierService::monthsAhead('ulan pagkalipas ng 2 buwan'));
        $this->assertSame(2028, IntentClassifierService::namedYear('how much rain in 2028?'));
        $this->assertSame(2027, IntentClassifierService::namedYear('rainfall next year'));
        $this->assertNull(IntentClassifierService::namedYear('how much rain today?'));
    }
}
