<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\Farm;
use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\FeedPost;
use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Services\Weather\LianBarangayWeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Farmer dashboard day cards and key figures, and the calendar's advisories, announcements and forecast icons. */
class FarmerDashboardCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): array
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => 'en']);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid 1', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.50, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return [$farmer, $farm];
    }

    private function fakeWeather(): void
    {
        Http::fake(['*' => Http::response([
            'current' => ['time' => now('Asia/Manila')->format('Y-m-d\TH:i'), 'temperature_2m' => 29.0, 'relative_humidity_2m' => 75, 'precipitation' => 0.0, 'wind_speed_10m' => 10.0, 'weather_code' => 2],
            'daily' => [
                'time' => array_map(fn ($i) => now('Asia/Manila')->addDays($i)->toDateString(), range(0, 6)),
                'temperature_2m_max' => [31, 31, 32, 31, 30, 31, 33],
                'temperature_2m_min' => [24, 24, 25, 23, 24, 24, 22],
                'precipitation_sum' => [0, 2, 5, 1, 0, 0, 3],
                'precipitation_probability_max' => [10, 40, 80, 30, 5, 0, 55],
                'weather_code' => [2, 2, 61, 2, 1, 1, 2],
            ],
        ], 200)]);
        app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(true);
    }

    public function test_TC_FDB_004_seven_day_cards_have_date_icon_temperature_range_and_rain_chance(): void
    {
        [$farmer] = $this->farmer();
        $this->fakeWeather();

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();
        preg_match('/<ol class="fh-days".*?<\/ol>/s', $html, $list);
        $this->assertNotEmpty($list, 'the 7-day list is on the page');
        $this->assertSame(7, substr_count($list[0], '<li class="fh-day'), 'seven day cards');
        $this->assertSame(7, substr_count($list[0], 'class="fh-day-date"'), 'each card has its date');
        $this->assertSame(7, substr_count($list[0], 'class="fh-day-icon"'), 'each card has an icon');
        $this->assertSame(7, substr_count($list[0], 'data-fh-day-temp'), 'each card has a temperature range');
        $this->assertStringContainsString('25–32°C', $list[0]);
        $this->assertStringContainsString('22–33°C', $list[0]);
        $this->assertSame(7, substr_count($list[0], 'data-fh-day-chance'), 'each card has a rain chance');
        $this->assertStringContainsString('80% chance of rain', $list[0]);
    }

    public function test_TC_FDB_009_active_plantings_card_shows_the_planting_count(): void
    {
        [$farmer, $farm] = $this->farmer();
        $plan = fn (string $planted, array $extra = []) => FarmerPlantingSchedule::create(array_merge([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'barangay' => 'Balibago', 'season' => 'Dry', 'farm_type' => 'Irrigated',
            'planting_date' => $planted, 'scheduled_harvest_date' => \Carbon\Carbon::parse($planted)->addDays(115)->toDateString(),
        ], $extra));
        $plan(now()->subDays(20)->toDateString());                      // growing
        $plan(now()->addDays(10)->toDateString());                      // planned
        $plan(now()->subDays(200)->toDateString(), ['actual_yield' => 4.2, 'harvested_on' => now()->subDays(80)->toDateString()]); // harvested: not active

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-fh-kpi="plantings".*?Active plantings.*?data-fh-kpi-value\s*>2<\/span>\s*<small\s*>plantings<\/small>/s', $html);
        $this->assertStringContainsString('1 growing · 1 planned', $html);
    }

    public function test_TC_FDB_009_no_plantings_card_without_a_planting(): void
    {
        [$farmer] = $this->farmer();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertDontSee('data-fh-kpi="plantings"', false);
    }

    public function test_TC_CAL_001_month_view_shows_planting_harvest_advisories_and_announcements(): void
    {
        [$farmer, $farm] = $this->farmer();
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $day = now('Asia/Manila')->startOfMonth()->addDays(9);
        FarmerPlantingSchedule::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'barangay' => 'Balibago', 'season' => 'Dry', 'farm_type' => 'Irrigated',
            'planting_date' => $day->toDateString(), 'scheduled_harvest_date' => $day->copy()->addDays(15)->toDateString()]);
        PlantingAdvisory::factory()->create(['type' => 'Planting', 'title' => 'QA Balibago advisory', 'content' => 'Prepare seedbeds.', 'advisory_type' => 'planting', 'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'target_barangay' => 'Balibago', 'target_scope' => 'barangay', 'published_at' => $day->copy()->setTime(9, 0)->utc()]);
        PlantingAdvisory::factory()->create(['type' => 'Planting', 'title' => 'QA Other barangay advisory', 'content' => 'Not for Balibago.', 'advisory_type' => 'planting', 'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'target_barangay' => 'Cumba', 'target_scope' => 'barangay', 'published_at' => $day->copy()->setTime(9, 0)->utc()]);
        PlantingAdvisory::factory()->create(['type' => 'Planting', 'title' => 'QA Draft advisory', 'content' => 'Not published.', 'advisory_type' => 'planting', 'status' => PlantingAdvisory::STATUS_PENDING_REVIEW,
            'target_barangay' => 'Balibago', 'target_scope' => 'barangay', 'published_at' => null]);
        $post = FeedPost::create(['user_id' => $mao->id, 'title' => 'QA Seed distribution notice', 'body' => 'Seeds at the MAO office.', 'category' => 'Announcement', 'visibility' => 'All Farmers']);
        $post->forceFill(['created_at' => $day->copy()->setTime(10, 0)->utc()])->save();

        $html = $this->actingAs($farmer)->get(route('calendar.index', ['month' => $day->month, 'year' => $day->year]))->assertOk()->getContent();

        $this->assertStringContainsString('My Planting', $html);
        $this->assertStringContainsString('My Expected Harvest', $html);
        $this->assertMatchesRegularExpression('/data-kind="advisory"[^>]*title="QA Balibago advisory"/', $html);
        $this->assertMatchesRegularExpression('/data-kind="announcement"[^>]*title="QA Seed distribution notice"/', $html);
        $this->assertStringNotContainsString('QA Other barangay advisory', $html);
        $this->assertStringNotContainsString('QA Draft advisory', $html);
        // The legend names the two new kinds.
        $this->assertStringContainsString('Advisory</li>', $html);
        $this->assertStringContainsString('Announcement</li>', $html);
    }

    public function test_TC_CAL_004_upcoming_days_show_forecast_icons_from_the_saved_forecast(): void
    {
        [$farmer] = $this->farmer();
        $today = now('Asia/Manila');
        $daily = [];
        foreach (range(-1, 6) as $i) {   // yesterday must not get an icon
            $daily[] = ['date' => $today->copy()->addDays($i)->toDateString(), 'weather_code' => $i === 2 ? 61 : 1,
                'temperature_max' => 31.0, 'temperature_min' => 24.0, 'precipitation_probability' => $i === 2 ? 80.0 : 10.0];
        }
        Cache::put(LianBarangayWeatherService::STORE_KEY, ['records' => ['Balibago' => ['daily' => $daily, 'fetched_at' => now()->toIso8601String()]], 'status' => []], 3600);
        Http::fake();

        $html = $this->actingAs($farmer)->get(route('calendar.index'))->assertOk()->getContent();
        Http::assertNothingSent();

        // Today and the next six days, as far as the shown month's grid reaches (it ends on the last Saturday).
        $gridEnd = $today->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SATURDAY)->toDateString();
        $inGrid = collect(range(0, 6))->filter(fn ($i) => $today->copy()->addDays($i)->toDateString() <= $gridEnd)->count();
        $this->assertSame($inGrid, substr_count($html, 'data-fcal-forecast='), 'one icon for each upcoming day in the grid, none for past days');
        $this->assertStringContainsString('data-fcal-forecast="rain"', $html);
        $this->assertStringContainsString('80% chance of rain', $html);
    }
}
