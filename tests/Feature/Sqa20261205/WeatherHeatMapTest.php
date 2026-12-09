<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\BarangayProfile;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\MonthlyWeatherPrediction;
use App\Models\RiceProduction;
use App\Models\User;
use App\Services\MachineLearning\MonthlyWeatherRandomForest;
use App\Services\Weather\LianBarangayWeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Monthly outlook for staff, out-of-date weather warnings, MAO-marked drought-prone barangays and the barangay page. */
class WeatherHeatMapTest extends TestCase
{
    use RefreshDatabase;

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now(), 'is_mao_head' => true]);
    }

    public function test_TC_WPR_001_forecasts_page_shows_the_monthly_outlook_labelled_prediction(): void
    {
        $month = CarbonImmutable::now('Asia/Manila')->startOfMonth();
        MonthlyWeatherPrediction::query()->create(['prediction_year' => $month->year, 'prediction_month' => $month->month, 'weather_model' => MonthlyWeatherRandomForest::MODEL_VERSION,
            'rainfall' => 187.4, 'tmax' => 31.5, 'tmin' => 24.0, 'temperature_average' => 27.7, 'humidity' => 82, 'wind_speed' => 3.0, 'season' => 'Wet',
            'status' => MonthlyWeatherPrediction::STATUS_READY, 'generated_at' => now(), 'expires_at' => now()->addDay(),
            'metadata' => ['confidence' => ['value' => 68, 'label' => 'Moderate confidence']]]);

        $html = $this->actingAs($this->mao())->get(route('weather-predictions.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-wpx-monthly-outlook', $html);
        $this->assertMatchesRegularExpression('/data-prediction-label>\s*Prediction\s*</', $html);
        $this->assertStringContainsString('Monthly Weather Prediction', $html);
        $this->assertStringContainsString('187.4', $html, 'monthly rainfall');
        $this->assertStringContainsString('27.7', $html, 'monthly temperature');
    }

    public function test_TC_WPR_001_without_a_prepared_month_the_outlook_says_so_and_never_trains_a_model(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $html = $this->actingAs($this->mao())->get(route('weather-predictions.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-wpx-monthly-outlook', $html);
        $this->assertSame(0, MonthlyWeatherPrediction::query()->count(), 'the page did not build a forecast');
    }

    public function test_farmers_do_not_get_the_staff_monthly_outlook(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->followingRedirects()->get(route('weather-predictions.index'))->assertOk()->assertDontSee('data-wpx-monthly-outlook', false);
    }

    public function test_TC_WTH_007_weather_older_than_the_refresh_window_is_shown_with_its_time_not_as_current(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => 'en']);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        Http::fake(['*' => Http::response([
            'current' => ['time' => now('Asia/Manila')->format('Y-m-d\TH:i'), 'temperature_2m' => 29.0, 'relative_humidity_2m' => 75, 'precipitation' => 0.0, 'wind_speed_10m' => 10.0, 'weather_code' => 2],
            'daily' => ['time' => array_map(fn ($i) => now('Asia/Manila')->addDays($i)->toDateString(), range(0, 6)),
                'temperature_2m_max' => array_fill(0, 7, 31), 'temperature_2m_min' => array_fill(0, 7, 24), 'precipitation_sum' => array_fill(0, 7, 0), 'weather_code' => array_fill(0, 7, 2)],
        ], 200)]);
        app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(true);

        // Fresh: no warning.
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertDontSee('data-weather-stale', false);

        // Three hours later, nothing has refreshed it.
        $this->travel(3)->hours();
        Http::fake(fn () => throw new \RuntimeException('no provider call on a page load'));
        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-weather-stale="true"', $html);
        $this->assertStringContainsString('Not current: this is the last saved reading, from', $html);
        $this->assertStringContainsString('Updated:', $html, 'the reading keeps its "last updated" time');
    }

    public function test_TC_HMP_004_drought_layer_uses_the_mao_drought_prone_flag(): void
    {
        $mao = $this->mao();
        BarangayProfile::query()->where('drought_prone', true)->update(['drought_prone' => false]);
        BarangayProfile::query()->updateOrCreate(['barangay' => 'Cumba'], ['drought_prone' => true]);
        BarangayProfile::query()->updateOrCreate(['barangay' => 'Balibago'], ['drought_prone' => false]);
        Cache::put(LianBarangayWeatherService::STORE_KEY, ['records' => [], 'status' => []], 3600);

        $html = $this->actingAs($mao)->get(route('heat-map.index', ['range' => 'drought']))->assertOk()->getContent();
        $this->assertStringContainsString('Marked drought-prone by the MAO: Cumba.', $html);
        $this->assertStringContainsString('data-heat-map-prone-legend', $html);
        preg_match('/<script type="application\/json" data-heat-map-levels>(.*?)<\/script>/s', $html, $json);
        $map = json_decode(html_entity_decode($json[1]), true);
        $this->assertSame(['Cumba'], $map['prone']['drought']);
        // Its own level, so it stands out even when the forecast rates other barangays high.
        $this->assertSame('drought_prone', $map['levels']['drought']['Cumba'] ?? null, 'the flagged barangay is coloured Drought-prone');
        $this->assertNotSame('drought_prone', $map['levels']['drought']['Balibago'] ?? null);

        $api = $this->actingAs($mao)->getJson(route('api.heat-map', ['layer' => 'drought', 'period' => 'week']))->assertOk()->json();
        $cumba = collect($api['barangays'])->firstWhere('name', 'Cumba');
        $this->assertSame('drought_prone', $cumba['level']);
        $this->assertSame('Drought-prone (marked by MAO)', $cumba['label']);
        $this->assertContains('MAO drought-prone attribute', $cumba['reasons'] ?? $cumba['drivers'] ?? []);
    }

    public function test_TC_BRG_001_barangay_insight_page_shows_farmers_area_risk_and_yield_history(): void
    {
        $mao = $this->mao();
        foreach ([2.0, 1.5] as $i => $size) {
            $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now()]);
            FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
            Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid '.$i, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_size_hectares' => $size, 'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        }
        $other = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $other->id, 'full_name' => $other->name, 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        RiceProduction::query()->create(['barangay' => 'Cumba', 'season' => 'Wet', 'year' => 2025, 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => 4.0, 'area_hectares' => 10, 'area_harvested_hectares' => 10, 'total_production' => 40]);
        RiceProduction::query()->create(['barangay' => 'Cumba', 'season' => 'Wet', 'year' => 2025, 'irrigation_type' => 'Rainfed', 'yield_per_hectare' => 3.0, 'area_hectares' => 30, 'area_harvested_hectares' => 30, 'total_production' => 90]);
        RiceProduction::query()->create(['barangay' => 'Cumba', 'season' => 'Dry', 'year' => 2025, 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => 4.6, 'area_hectares' => 12, 'area_harvested_hectares' => 12, 'total_production' => 55.2]);
        RiceProduction::query()->create(['barangay' => 'Balibago', 'season' => 'Wet', 'year' => 2025, 'irrigation_type' => 'Irrigated', 'yield_per_hectare' => 9.9, 'area_hectares' => 5, 'area_harvested_hectares' => 5, 'total_production' => 49.5]);

        $this->actingAs($mao)->get(route('mao.barangays.index'))->assertOk()->assertSee(route('mao.barangays.insight', 'Cumba'), false);
        $html = $this->actingAs($mao)->get(route('mao.barangays.insight', 'Cumba'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-insight-farmers>.*?<strong>2<\/strong>/s', $html);
        $this->assertMatchesRegularExpression('/data-insight-area>.*?<strong>3.5 ha<\/strong>/s', $html);
        $this->assertMatchesRegularExpression('/data-insight-risk="(low|moderate|high|severe|nodata)"/', $html);
        $this->assertStringContainsString('Wet 2025', $html);
        $this->assertStringContainsString('3.25</strong> t/ha', $html, 'area-weighted (4.0×10 + 3.0×30) / 40');
        $this->assertStringContainsString('Dry 2025', $html);
        $this->assertStringNotContainsString('9.90', $html, 'another barangay\'s record is not shown');

        $this->actingAs($mao)->get(route('mao.barangays.insight', 'Atlantis'))->assertNotFound();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('mao.barangays.insight', 'Cumba'))->assertStatus(403);
    }
}
