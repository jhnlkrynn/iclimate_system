<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\AIChat;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Services\Risk\BarangayWeekRiskService;
use App\Services\Weather\LianBarangayWeatherService;
use App\Support\LianBarangays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PreparesPredictions;
use Tests\TestCase;

/** Climora: the planting-safety answer matches the dashboard risk, period questions, and clearing the conversation. */
class ClimoraAiTest extends TestCase
{
    use PreparesPredictions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePredictions();
        $this->recordRecentClimate();
        Http::fake(['*' => Http::response([], 500)]);
    }

    private function weekOf(float $rain): void
    {
        $daily = [];
        for ($i = 0; $i < 7; $i++) {
            $daily[] = ['date' => now('Asia/Manila')->addDays($i)->toDateString(), 'rainfall' => $rain, 'wind_speed_max' => 10.0, 'temperature_max' => 31.0];
        }
        $store = ['fetched_at' => now()->toIso8601String(), 'records' => []];
        foreach (LianBarangays::all() as $name) {
            $store['records'][$name] = ['barangay' => $name, 'fetched_at' => now()->toIso8601String(), 'daily' => $daily];
        }
        Cache::put(LianBarangayWeatherService::STORE_KEY, $store, 600);
    }

    private function farmer(): User
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Binubusan', 'privacy_agreed_at' => now(), 'preferred_language' => 'en']);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Binubusan', 'farm_type' => 'Irrigated']);

        return $farmer;
    }

    /** @return array{0: string, 1: string} [answer, dashboard level] */
    private function askAndRate(User $farmer, string $question): array
    {
        $answer = (string) $this->actingAs($farmer)->postJson(route('ai-chat.message'), ['question' => $question])->assertOk()->json('chat.answer');
        $level = (string) app(BarangayWeekRiskService::class)->forBarangay('Binubusan', 'week')['level'];

        return [$answer, $level];
    }

    public function test_TC_AI_003_a_rainy_week_states_the_dashboard_risk_and_never_says_plant(): void
    {
        $this->weekOf(120.0);
        $farmer = $this->farmer();
        [$answer, $level] = $this->askAndRate($farmer, 'Is it safe to plant this week?');

        $this->assertContains($level, ['high', 'severe'], 'fixture: a very wet week');
        $label = trans('farmer.home.risk.level.'.$level, [], 'en');
        $this->assertStringContainsString("This week's risk in Binubusan: {$label} (the same as your dashboard).", $answer);
        $this->assertStringContainsString('do not plant this week', $answer);
        $this->assertStringNotContainsString('You can plant now', $answer);

        // The dashboard shows the same level for the same barangay.
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee(trans('farmer.home.risk.level.'.$level, [], 'en'));
    }

    public function test_TC_AI_003_a_dry_week_states_the_same_low_rating(): void
    {
        $this->weekOf(1.0);
        $farmer = $this->farmer();
        [$answer, $level] = $this->askAndRate($farmer, 'Is it safe to plant this week?');

        $label = trans('farmer.home.risk.level.'.$level, [], 'en');
        $this->assertStringContainsString("This week's risk in Binubusan: {$label} (the same as your dashboard).", $answer);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee(trans('farmer.home.risk.level.'.$level, [], 'en'));
    }

    public function test_TC_AI_014_a_month_without_a_forecast_says_data_is_unavailable_and_gives_no_numbers(): void
    {
        \App\Models\MonthlyWeatherPrediction::query()->delete();
        \Illuminate\Support\Facades\Cache::flush();
        $this->preparePredictions(2);   // this month and next month only
        $far = now('Asia/Manila')->startOfMonth()->addMonthsNoOverflow(6);
        $farmer = $this->farmer();
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);

        foreach ([$farmer, $mao] as $user) {
            foreach (['How much rain in '.$far->format('F Y').'?', 'What is the weather forecast for '.$far->format('F Y').'?'] as $question) {
                $answer = (string) $this->actingAs($user)->postJson(route('ai-chat.message'), ['question' => $question])->assertOk()->json('chat.answer');
                $this->assertStringContainsString('Forecast data for '.$far->format('F Y').' is not available yet', $answer, $question);
                $this->assertDoesNotMatchRegularExpression('/\d+(\.\d+)?\s*(mm|°C|C temperature|%)/u', $answer, 'no figures: '.$answer);
                $this->assertStringNotContainsString('226.4', $answer);
            }
        }

        // A prepared month is still answered with its own figures, under its own name.
        $next = now('Asia/Manila')->startOfMonth()->addMonthNoOverflow();
        $answer = (string) $this->actingAs($farmer)->postJson(route('ai-chat.message'), ['question' => 'How much rain in '.$next->format('F Y').'?'])->json('chat.answer');
        $this->assertStringContainsString('In '.$next->format('F Y').', expect 226.4 mm', $answer);
    }

    public function test_TC_AI_014_named_months_are_read_in_english_and_filipino(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Manila'));
        $this->assertSame('2027-06-01', \App\Services\AI\IntentClassifierService::namedMonth('how much rain in june 2027?'));
        $this->assertSame('2027-06-01', \App\Services\AI\IntentClassifierService::namedMonth('ano ang ulan sa hunyo?'));
        $this->assertSame('2026-12-01', \App\Services\AI\IntentClassifierService::namedMonth('rain this december'));
        $this->assertSame('2027-05-01', \App\Services\AI\IntentClassifierService::namedMonth('will it rain in may'));
        $this->assertNull(\App\Services\AI\IntentClassifierService::namedMonth('may i plant today?'));
        $this->assertNull(\App\Services\AI\IntentClassifierService::namedMonth('may ulan ba bukas?'));
    }

    public function test_TC_AI_021_the_widget_has_a_clear_button_that_empties_the_history(): void
    {
        $farmer = $this->farmer();
        AIChat::query()->create(['user_id' => $farmer->id, 'question' => 'Hello', 'answer' => 'Hi']);

        $this->actingAs($farmer)->get(route('ai-chat.widget'))->assertOk()
            ->assertSee('data-ai-clear', false)->assertSee(route('ai-chat.clear'), false);

        $this->actingAs($farmer)->deleteJson(route('ai-chat.clear'))->assertOk()->assertJson(['status' => 'cleared', 'deleted' => 1]);
        $this->assertSame(0, AIChat::query()->where('user_id', $farmer->id)->count());
    }
}
