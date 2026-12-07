<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Advisory;
use App\Models\ExternalWeatherData;
use App\Models\Farm;
use App\Models\FarmerOrganization;
use App\Models\FarmerProfile;
use App\Models\User;
use Database\Seeders\FarmerOrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Section05DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function approvedFarmerWithFarm(): array
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid 1', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.50, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return [$farmer, $farm];
    }

    public function test_TC_FDB_001(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee($farmer->name);
    }

    public function test_TC_FDB_002(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        ExternalWeatherData::create(['source' => 'pagasa', 'latitude' => 14.035, 'longitude' => 120.655, 'barangay' => 'Balibago', 'forecast_date' => now()->toDateString(), 'temperature_c' => 29.0, 'rainfall_mm' => 5.0, 'humidity_pct' => 75.0, 'wind_speed_kmh' => 10.0, 'weather_condition' => 'Cloudy', 'fetched_at' => now()]);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee('Balibago');
    }

    public function test_TC_FDB_003(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        \Illuminate\Support\Facades\Http::fake([
            '*' => \Illuminate\Support\Facades\Http::response([
                'current' => [
                    'time' => now('Asia/Manila')->format('Y-m-d\TH:i'),
                    'temperature_2m' => 29.0,
                    'relative_humidity_2m' => 75,
                    'precipitation' => 0.0,
                    'wind_speed_10m' => 10.0,
                    'weather_code' => 2,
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
                    'weather_code' => [2, 2, 61, 2, 1, 1, 2],
                ],
            ], 200),
        ]);
        app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(true);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee('Updated');
    }

    public function test_TC_FDB_004(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        \Illuminate\Support\Facades\Http::fake([
            '*' => \Illuminate\Support\Facades\Http::response([
                'current' => [
                    'time' => now('Asia/Manila')->format('Y-m-d\TH:i'),
                    'temperature_2m' => 29.0,
                    'relative_humidity_2m' => 75,
                    'precipitation' => 0.0,
                    'wind_speed_10m' => 10.0,
                    'weather_code' => 2,
                ],
                'daily' => [
                    'time' => array_map(fn ($i) => now('Asia/Manila')->addDays($i)->toDateString(), range(0, 6)),
                    'temperature_2m_max' => [31, 31, 32, 31, 30, 31, 32],
                    'temperature_2m_min' => [24, 24, 24, 23, 24, 24, 24],
                    'precipitation_sum' => [0, 2, 5, 1, 0, 0, 3],
                    'weather_code' => [2, 2, 61, 2, 1, 1, 2],
                ],
            ], 200),
        ]);
        app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(true);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee('32');
    }

    public function test_TC_FDB_005(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee('Risk');
    }

    public function test_TC_FDB_006(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
        $this->actingAs($farmer)->getJson('/api/heat-map?layer=weather_risk&period=week')->assertOk();
    }

    public function test_TC_FDB_007(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $maoId = User::factory()->maoPersonnel()->create()->id;
        Advisory::create(['title' => 'Typhoon Signal #2', 'content' => 'Strong winds expected.', 'type' => 'Typhoon', 'severity' => 'high', 'status' => 'active', 'barangay' => 'Balibago', 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'created_by' => $maoId, 'posted_by' => $maoId]);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_008(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_009(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        // 2026-12-07: the "Expected yield" card is the farm's own stored estimate from the Yield Prediction page.
        \App\Models\YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => 'Balibago', 'season' => 'Dry',
            'farm_type' => 'Irrigated', 'area_hectares' => 1.50, 'target_month' => '2027-03-01', 'status' => 'done',
            'predicted_yield' => 3.78, 'total_tons' => 5.67, 'details' => ['method' => 'baseline'], 'completed_at' => now(),
        ]);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()
            ->assertSee('1.5')                                     // farm area
            ->assertSee('data-fh-kpi="stored-yield"', false)
            ->assertSee('Expected yield')
            ->assertSee('3.78')
            ->assertDontSee('data-fh-kpi="yield-outlook"', false);
    }

    public function test_TC_FDB_011(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_012(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_013(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.planting-info'), ['farm_id' => $farm->id, 'planting_date' => now()->toDateString(), 'farm_area' => 1.25])->assertOk();
    }

    public function test_TC_FDB_014(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.planting-info'), ['farm_id' => $farm->id, 'planting_date' => now()->subYears(2)->toDateString(), 'farm_area' => 1.25])->assertUnprocessable();
    }

    public function test_TC_FDB_015(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.planting-info'), ['farm_id' => $farm->id, 'planting_date' => now()->addYears(2)->toDateString(), 'farm_area' => 1.25])->assertUnprocessable();
    }

    public function test_TC_FDB_016(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.planting-info'), ['farm_id' => $farm->id, 'planting_date' => '12/01/2026', 'farm_area' => 1.25])->assertUnprocessable();
    }

    public function test_TC_FDB_017(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_id' => $farm->id, 'farm_area' => 2.00])->assertOk();
        $this->assertEquals(2.00, (float) $farm->fresh()->farm_size_hectares);
    }

    public function test_TC_FDB_018(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_id' => $farm->id, 'farm_area' => 0])->assertUnprocessable();
    }

    public function test_TC_FDB_019(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), ['name' => $farmer->name, 'email' => $farmer->email, 'contact_number' => '09171234567', 'barangay' => 'Balibago'])->assertOk();
    }

    public function test_TC_FDB_020(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_021(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_023(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();
    }

    public function test_TC_FDB_024(): void
    {
        $this->seed(FarmerOrganizationSeeder::class);
        $org = FarmerOrganization::query()->where('barangay', 'Balibago')->firstOrFail();
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.association-prompt.store'), ['farm_id' => $farm->id, 'association_status' => Farm::ASSOCIATION_MEMBER, 'farmer_organization_id' => $org->id])->assertRedirect();
        $this->assertSame($org->id, $farm->fresh()->farmer_organization_id);
    }

    public function test_TC_FDB_025(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.association-prompt.later'), ['farm_id' => $farm->id])->assertRedirect();
    }

    public function test_TC_FDB_026(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.dashboard.language'), ['language' => 'fil'])->assertRedirect();
        $this->assertSame('fil', $farmer->fresh()->preferred_language);
    }

    public function test_TC_FDB_027(): void
    {
        [$farmer] = $this->approvedFarmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.dashboard.language'), ['language' => 'jp'])->assertSessionHasErrors('language');
    }

    public function test_TC_FDB_028(): void
    {
        [$farmer, $farm] = $this->approvedFarmerWithFarm();
        $statuses = [];
        for ($i = 1; $i <= 21; $i++) {
            $statuses[] = $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_id' => $farm->id, 'farm_area' => 2.00])->getStatusCode();
        }
        $this->assertContains(429, $statuses);
    }
}
