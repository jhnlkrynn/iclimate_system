<?php

namespace Tests\Feature;

use App\Models\FarmerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * When the weather provider is down or the scheduler has not run yet, pages show the last saved data with an
 * "Updated: <time>" label, or "Walang datos pa" when nothing is saved at all — never an error or a "try again".
 */
class SavedDataStatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['127.0.0.1:19999/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('off')]);   // the ML service is off; never a real request
    }

    private function visible(string $html): string
    {
        $html = (string) preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $html);
        // Hidden elements (a Refresh button's failure banner, closed pop-ups) are not what the page shows.
        $html = (string) preg_replace('#<(div|p|section)[^>]*\shidden[^>]*>.*?</\1>#s', '', $html);

        return strtolower((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }

    public function test_with_nothing_saved_and_the_provider_down_pages_say_no_data_yet(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $farmer = User::factory()->farmer()->create(['barangay' => 'Binubusan']);
        FarmerProfile::factory()->create(['user_id' => $farmer->id, 'barangay' => 'Binubusan']);
        $mao = User::factory()->create(['role' => User::ROLE_MAO]);

        $filipinoFarmer = User::factory()->farmer()->create(['barangay' => 'Prenza', 'preferred_language' => 'fil']);
        FarmerProfile::factory()->create(['user_id' => $filipinoFarmer->id, 'barangay' => 'Prenza']);

        // Staff pages say "Walang datos pa"; a farmer's Predictions page says it in the farmer's own language.
        // The MAO dashboard leaves sections without data out entirely (2026-10-07): no "Walang datos pa" and no error there.
        $text = $this->visible($this->actingAs($mao)->get('/mao/dashboard')->assertOk()->getContent());
        foreach (['walang datos pa', 'weather is temporarily unavailable', 'forecast is not available right now', 'please try again later'] as $gone) {
            $this->assertStringNotContainsString($gone, $text, "/mao/dashboard: {$gone}");
        }
        foreach ([[$mao, '/weather-predictions', 'walang datos pa'], [$mao, '/planting-advisories', 'walang datos pa']] as [$user, $path, $words]) {
            $text = $this->visible($this->actingAs($user)->get($path)->assertOk()->getContent());

            $this->assertStringContainsString($words, $text, $path);
            foreach (['weather is temporarily unavailable', 'forecast is not available right now', 'please try again later'] as $error) {
                $this->assertStringNotContainsString($error, $text, "{$path}: {$error}");
            }
        }

        // 2026-10: a farmer's Advisories page with nothing to show has only its title: no "no data yet" box, no error.
        foreach ([[$farmer, 'no data yet'], [$filipinoFarmer, 'walang datos pa']] as [$user, $words]) {
            $text = $this->visible($this->actingAs($user)->get('/planting-advisories')->assertOk()->getContent());
            $this->assertStringNotContainsString($words, $text);
            foreach (['weather is temporarily unavailable', 'forecast is not available right now', 'please try again later'] as $error) {
                $this->assertStringNotContainsString($error, $text);
            }
        }
    }

    public function test_saved_weather_is_shown_with_its_updated_time(): void
    {
        config(['services.weather_api.enabled' => true]);
        // Made first: the scheduled refresh stores a forecast for every barangay an account has.
        $mao = User::factory()->create(['role' => User::ROLE_MAO]);
        Http::fake(['api.open-meteo.com/*' => Http::response([
            'current' => ['time' => now('Asia/Manila')->format('Y-m-d\TH:00'), 'temperature_2m' => 29.4, 'relative_humidity_2m' => 80, 'precipitation' => 0, 'weather_code' => 2, 'wind_speed_10m' => 9, 'is_day' => 1],
            'daily' => ['time' => [now('Asia/Manila')->toDateString()], 'weather_code' => [2], 'temperature_2m_max' => [31], 'temperature_2m_min' => [25],
                'precipitation_sum' => [0], 'precipitation_probability_max' => [10], 'wind_speed_10m_max' => [10]],
        ])]);
        $this->artisan('iclimate:refresh-weather-cache');
        Http::fake(['*' => Http::response([], 500)]);                                    // the provider goes down afterwards

        $html = $this->actingAs($mao)->get('/weather-predictions')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="[^"]*ic-updated[^"]*"[^>]*>Updated: /', $html, '/weather-predictions');

        // Since the 2026-11-29 prototype hero (5e093ee2) the MAO dashboard says when its saved data was prepared in the
        // hero's status ("Updated today · 4:20 PM") instead of the <x-updated-at> label.
        $html = $this->actingAs($mao)->get('/mao/dashboard')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<div class="rd-mhd-status"[^>]*>.*?<p>Updated (today|[A-Z][a-z]{2} \d{1,2}) · \d{1,2}:\d{2} [AP]M</p>#s', $html, '/mao/dashboard');
    }
}
