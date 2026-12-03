<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\BarangayProfile;
use App\Models\ExternalWeatherData;
use App\Models\User;
use App\Support\LianBarangays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Section09WeatherHeatMapTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        return User::factory()->farmer()->create([
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create([
            'status' => User::STATUS_ACTIVE,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
    }

    private function seedWeather(string $barangay = 'Balibago', ?int $hoursAgo = 1): void
    {
        ExternalWeatherData::create([
            'source' => 'Open-Meteo',
            'latitude' => 14.035,
            'longitude' => 120.655,
            'barangay' => $barangay,
            'forecast_date' => now()->toDateString(),
            'temperature_c' => 29.5,
            'rainfall_mm' => 12.0,
            'humidity_pct' => 78.0,
            'wind_speed_kmh' => 11.0,
            'weather_condition' => 'Cloudy',
            'fetched_at' => now()->subHours($hoursAgo ?? 1),
        ]);
    }

    public function test_TC_WTH_001(): void
    {
        Http::fake([
            '*' => Http::response([
                'daily' => [
                    'time' => [now()->toDateString()],
                    'temperature_2m_max' => [31.0],
                    'temperature_2m_min' => [24.0],
                    'precipitation_sum' => [5.0],
                    'relative_humidity_2m_mean' => [75.0],
                    'wind_speed_10m_max' => [12.0],
                    'weather_code' => [2],
                ],
            ], 200),
        ]);
        $this->artisan('iclimate:fetch-weather')->assertExitCode(0);
    }

    public function test_TC_WTH_002(): void
    {
        $this->seedWeather('Balibago', 10);
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_WTH_003(): void
    {
        $this->seedWeather('Balibago', 1);
        $this->followingRedirects()->get('/login')->assertOk();
    }

    private function fakeOpenMeteo(): void
    {
        Http::fake([
            '*' => Http::response([
                'current' => [
                    'time' => now('Asia/Manila')->format('Y-m-d\TH:i'),
                    'temperature_2m' => 29.5,
                    'relative_humidity_2m' => 78,
                    'precipitation' => 0.0,
                    'wind_speed_10m' => 11.0,
                    'weather_code' => 3,
                ],
                'hourly' => [
                    'time' => [now('Asia/Manila')->format('Y-m-d\TH:00')],
                    'precipitation' => [0.0],
                ],
                'daily' => [
                    'time' => array_map(fn ($i) => now('Asia/Manila')->addDays($i)->toDateString(), range(0, 6)),
                    'temperature_2m_max' => [31, 31, 32, 31, 30, 31, 32],
                    'temperature_2m_min' => [24, 24, 24, 23, 24, 24, 24],
                    'precipitation_sum' => [0, 2, 5, 1, 0, 0, 3],
                    'weather_code' => [3, 2, 61, 2, 1, 1, 2],
                ],
            ], 200),
        ]);
        app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(true);
    }

    public function test_TC_WTH_004(): void
    {
        $this->fakeOpenMeteo();
        $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->assertSee('°C');
    }

    public function test_TC_WTH_005(): void
    {
        $this->fakeOpenMeteo();
        $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->assertSee('Overcast');
    }

    public function test_TC_WTH_006(): void
    {
        $coords = LianBarangays::coordinates();
        $this->assertCount(19, $coords);
        foreach ($coords as $name => $pt) {
            $lat = $pt['lat'] ?? $pt[0] ?? null;
            $lng = $pt['lng'] ?? $pt[1] ?? null;
            $this->assertTrue($lat >= 13.9 && $lat <= 14.15 && $lng >= 120.55 && $lng <= 120.80, "Bad coords for {$name}");
        }
    }

    public function test_TC_WTH_007(): void
    {
        $this->fakeOpenMeteo();
        $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->assertSee('Updated');
    }

    public function test_TC_HMP_001(): void
    {
        $this->actingAs($this->farmer())->get(route('heat-map.index'))->assertOk();
    }

    public function test_TC_HMP_002(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->getJson('/api/heat-map?layer=weather_risk&period=week')->assertOk();
        $this->actingAs($farmer)->getJson('/api/heat-map?layer=weather_risk&period=2weeks')->assertOk();
    }

    public function test_TC_HMP_003(): void
    {
        $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=flood_prone&period=week')->assertOk();
    }

    public function test_TC_HMP_004(): void
    {
        $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=drought_prone&period=week')->assertOk();
    }

    public function test_TC_HMP_005(): void
    {
        $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=expected_yield&period=week')->assertOk();
    }

    public function test_TC_HMP_006(): void
    {
        $this->actingAs($this->farmer())->getJson(route('heat-map.detail', ['range' => 'week', 'barangay' => 'Bagong Pook']))->assertOk();
    }

    public function test_TC_HMP_007(): void
    {
        $r = $this->actingAs($this->farmer())->get('/heat-map/abc$/Bagong Pook/detail');
        $this->assertTrue(in_array($r->getStatusCode(), [400, 404], true));
    }

    public function test_TC_HMP_008(): void
    {
        $r = $this->actingAs($this->farmer())->get('/heat-map/week/FakeBarangay/detail');
        $this->assertTrue(in_array($r->getStatusCode(), [404, 422], true));
    }

    public function test_TC_HMP_009(): void
    {
        $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=weather_risk&period=week')->assertOk()->assertJsonStructure();
    }

    public function test_TC_HMP_010(): void
    {
        $this->getJson('/api/heat-map?layer=weather_risk&period=week')->assertUnauthorized();
    }

    public function test_TC_HMP_011(): void
    {
        $res = $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=weather_risk&period=week')->assertOk();
        $this->assertIsArray($res->json());
    }

    public function test_TC_BRG_001(): void
    {
        $this->actingAs($this->mao())->get(route('mao.barangays.index'))->assertOk();
    }

    public function test_TC_BRG_002(): void
    {
        $this->assertCount(19, LianBarangays::all());
    }

    public function test_TC_BRG_003(): void
    {
        BarangayProfile::updateOrCreate(['barangay' => 'Balibago'], ['soil_type' => 'Clay Loam', 'notes' => 'Test note']);
        $this->assertDatabaseHas('barangay_profiles', ['barangay' => 'Balibago']);
    }

    public function test_TC_BRG_004(): void
    {
        $this->actingAs($this->farmer())->get(route('mao.barangays.index'))->assertForbidden();
    }
}
