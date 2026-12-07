<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\User;
use App\Services\Weather\LianBarangayWeatherService;
use App\Support\LianBarangays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TC-WTH-007 (2026-12-07): the Heat Map says clearly "Data is out of date" when its saved forecast is older than the
 * refresh window (the same window as the farmer dashboard's weather), and never shows it with a "live" dot.
 */
class HeatMapStaleWarningTest extends TestCase
{
    use RefreshDatabase;

    private function saveForecast(\DateTimeInterface $fetchedAt): void
    {
        $daily = [];
        for ($i = 0; $i < 16; $i++) {
            $daily[] = ['date' => now('Asia/Manila')->addDays($i)->toDateString(), 'rainfall' => 2.0, 'wind_speed_max' => 10.0, 'temperature_max' => 31.0];
        }
        $store = ['fetched_at' => $fetchedAt->format(DATE_ATOM), 'records' => []];
        foreach (LianBarangays::all() as $name) {
            $store['records'][$name] = ['barangay' => $name, 'fetched_at' => $fetchedAt->format(DATE_ATOM), 'daily' => $daily];
        }
        Cache::put(LianBarangayWeatherService::STORE_KEY, $store, 86400);
    }

    private function users(): array
    {
        return [
            'farmer' => User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => 'en']),
            'mao' => User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]),
        ];
    }

    public function test_fresh_forecast_has_no_warning_and_keeps_the_live_dot(): void
    {
        $this->saveForecast(now()->subMinutes(5));
        foreach ($this->users() as $role => $user) {
            $html = $this->actingAs($user)->get(route('heat-map.index'))->assertOk()->getContent();
            $this->assertStringNotContainsString('data-stale-banner', $html, $role);
            $this->assertStringNotContainsString('Data is out of date', $html, $role);
            $this->assertStringContainsString('rd-live-dot', $html, $role);
        }
    }

    public function test_forecast_older_than_the_refresh_window_shows_a_clear_out_of_date_warning(): void
    {
        $window = (int) config('farmer_dashboard.weather.stale_after_minutes');
        $this->saveForecast(now()->subMinutes($window + 30));
        foreach ($this->users() as $role => $user) {
            $html = $this->actingAs($user)->get(route('heat-map.index'))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<div[^>]*class="ic-stale-banner"[^>]*role="alert"/', $html, $role);
            $this->assertStringContainsString('Data is out of date.', $html, $role);
            $this->assertStringContainsString('This map uses the last saved forecast, from', $html, $role);
            $this->assertStringNotContainsString('rd-live-dot', $html, $role.': no live dot on old data');
            $this->assertStringContainsString('Updated:', $html, $role.': the last updated time stays');
        }
    }

    public function test_filipino_farmer_gets_the_warning_in_filipino(): void
    {
        $this->saveForecast(now()->subHours(5));
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => 'fil']);
        $this->actingAs($farmer)->get(route('heat-map.index'))->assertOk()->assertSee('Luma na ang datos');
        app()->setLocale('en');
    }
}
