<?php

namespace Tests\Feature;

use App\Models\ExternalWeatherData;
use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Services\Advisories\AdvisoryRuleEngine;
use App\Services\AI\FarmerActionBuilder;
use App\Services\Analytics\FarmerDashboardService;
use Database\Seeders\AdvisoryRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 2026-12-12: what farmers are warned about must match the current forecast. */
class NoFalseAlarmTest extends TestCase
{
    use RefreshDatabase;

    private const HORIZONS = ['advisory_horizons' => ['daily'], 'supersede' => true];

    public function test_an_ordinary_breeze_is_not_strong_wind(): void
    {
        $this->assertSame(35.0, (float) config('farmer_dashboard.strong_wind_kmh'));
        $this->assertNotSame(__('farmer.home.wind.strong'), FarmerDashboardService::windWords(27.0));
        $this->assertSame(__('farmer.home.wind.strong'), FarmerDashboardService::windWords(40.0));
    }

    public function test_a_newer_forecast_run_ends_the_rain_advisory_it_no_longer_supports(): void
    {
        User::factory()->maoPersonnel()->create();
        $this->seed(AdvisoryRuleSeeder::class);
        $engine = app(AdvisoryRuleEngine::class);

        // Yesterday's run: rain is coming, so "Consider Postponing Irrigation".
        $engine->generate($this->days(rain: 20, chance: 90), self::HORIZONS);
        $postpone = PlantingAdvisory::query()->where('title', 'like', '%Postponing Irrigation%')->sole();
        $this->assertSame(PlantingAdvisory::STATUS_PUBLISHED, $postpone->status);

        // Today's run: dry. The old advice ends; only the new one is in effect.
        $this->travel(6)->hours();
        ExternalWeatherData::query()->delete();
        $engine->generate($this->days(rain: 1, chance: 10, et: 4.5, soil: 0.12), self::HORIZONS);

        $this->assertSame(PlantingAdvisory::STATUS_EXPIRED, $postpone->fresh()->status);
        $active = PlantingAdvisory::query()->active()->whereNotNull('advisory_rule_id')->pluck('title')->all();
        $this->assertNotEmpty($active);
        $this->assertEmpty(array_filter($active, fn ($t) => str_contains($t, 'Postponing Irrigation')));
    }

    /** 2026-12-30: the regular refresh is what runs on the live site, and it left yesterday's rain advice up on a dry day. */
    public function test_the_regular_refresh_ends_watering_advice_the_new_forecast_no_longer_supports(): void
    {
        User::factory()->maoPersonnel()->create();
        $this->seed(AdvisoryRuleSeeder::class);
        $refresh = function ($records, bool $ok = true): void {
            $this->mock(\App\Services\Weather\OpenMeteoService::class, fn ($m) => $m->shouldReceive('fetchForecast')
                ->andReturn(['ok' => $ok, 'records' => $records, 'freshness' => 'fresh', 'message' => 'x']));
            app(\App\Services\Advisories\LocalFarmGuidanceService::class)->refresh();
        };

        $refresh($this->days(rain: 20, chance: 90));
        $postpone = PlantingAdvisory::query()->where('title', 'like', '%Postponing Irrigation%')->sole();
        $official = PlantingAdvisory::query()->create(['title' => 'Written by the MAO', 'content' => 'x', 'type' => 'Irrigation', 'advisory_type' => 'irrigation',
            'status' => 'published', 'source' => 'MAO Alert', 'valid_until' => now()->addDay(), 'posted_by' => User::query()->value('id')]);

        // No forecast could be loaded: nothing is ended.
        $this->travel(1)->hours();
        $refresh(collect(), false);
        $this->assertSame(PlantingAdvisory::STATUS_PUBLISHED, $postpone->fresh()->status);

        // A new, dry forecast.
        $this->travel(5)->hours();
        ExternalWeatherData::query()->delete();
        $refresh($this->days(rain: 0, chance: 2, et: 4.5, soil: 0.12));

        $this->assertSame(PlantingAdvisory::STATUS_EXPIRED, $postpone->fresh()->status);
        $this->assertSame('published', $official->fresh()->status);
        $this->assertSame(1, PlantingAdvisory::query()->active()->where('title', 'like', '%Supplemental Irrigation%')->count());
    }

    /** 2026-12-30: "good for planting" from a 16-day forecast stayed up on the live site after its last forecast day. */
    public function test_automatic_advice_ends_once_its_forecast_dates_have_passed(): void
    {
        $mao = User::factory()->maoPersonnel()->create();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 00:30', 'Asia/Manila'));   // still Dec 27 in UTC
        $make = fn (string $title, ?string $period, array $more = []) => PlantingAdvisory::query()->create($more + [
            'title' => $title, 'content' => 'x', 'type' => 'Planting', 'advisory_type' => 'planting', 'status' => 'published',
            'source' => 'Open-Meteo + iClimate Rules', 'generated_automatically' => true, 'valid_until' => now()->addDays(14), 'posted_by' => $mao->id,
            'metadata' => $period ? ['weather_basis' => ['forecast_period' => $period]] : [],
        ]);
        $past = $make('Past', '2026-12-12 to 2026-12-27');
        $lastDay = $make('Last day is today', '2026-12-13 to 2026-12-28');
        $approved = $make('Approved by the MAO', '2026-12-12 to 2026-12-27', ['approved_by' => $mao->id]);
        $written = $make('Written by the MAO', '2026-12-12 to 2026-12-27', ['generated_automatically' => false]);
        $pagasa = $make('PAGASA', null, ['source' => 'PAGASA Online Advisory Page']);

        // Also when no new forecast could be loaded.
        $this->mock(\App\Services\Weather\OpenMeteoService::class, fn ($m) => $m->shouldReceive('fetchForecast')
            ->andReturn(['ok' => false, 'records' => collect(), 'freshness' => 'unavailable', 'message' => 'x']));
        app(\App\Services\Advisories\LocalFarmGuidanceService::class)->refresh();

        $this->assertSame(PlantingAdvisory::STATUS_EXPIRED, $past->fresh()->status);
        foreach ([$lastDay, $approved, $written, $pagasa] as $kept) {
            $this->assertSame('published', $kept->fresh()->status, $kept->title);
        }
    }

    public function test_a_run_that_still_supports_an_advisory_keeps_it(): void
    {
        User::factory()->maoPersonnel()->create();
        $this->seed(AdvisoryRuleSeeder::class);
        $engine = app(AdvisoryRuleEngine::class);

        $engine->generate($this->days(rain: 20, chance: 90), self::HORIZONS);
        $engine->generate($this->days(rain: 20, chance: 90), self::HORIZONS);

        $this->assertSame(PlantingAdvisory::STATUS_PUBLISHED, PlantingAdvisory::query()->where('title', 'like', '%Postponing Irrigation%')->sole()->status);
    }

    public function test_the_assistant_does_not_call_a_storm_word_a_typhoon(): void
    {
        $advisory = new PlantingAdvisory(['title' => 'Thunderstorm advisory', 'summary' => 'Storm signal not raised; light rain.']);
        $ctx = \App\Services\AI\FarmerChatContext::for(User::factory()->farmer()->create());

        $actions = FarmerActionBuilder::build($ctx, [], [], collect([$advisory]), null, false);

        $this->assertEmpty(array_filter($actions, fn ($a) => str_contains((string) $a, 'Typhoon alert')));
    }

    public function test_the_same_advice_in_several_windows_is_listed_once(): void
    {
        User::factory()->maoPersonnel()->create();
        $this->seed(AdvisoryRuleSeeder::class);
        app(AdvisoryRuleEngine::class)->generate($this->days(rain: 20, chance: 90), ['advisory_horizons' => ['hourly', 'daily', 'weekly'], 'supersede' => true]);

        $all = PlantingAdvisory::query()->active()->where('title', 'like', '%Postponing Irrigation%')->count();
        $shown = PlantingAdvisory::query()->active()->latestRuns()->where('title', 'like', '%Postponing Irrigation%')->get();

        $this->assertGreaterThan(1, $all);
        $this->assertCount(1, $shown);
        $this->assertStringStartsWith('Hourly Update', $shown->first()->title);   // the nearest window
    }

    public function test_warnings_never_come_from_a_forecast_that_stopped_refreshing(): void
    {
        $this->assertTrue(FarmerDashboardService::forecastTooOld(now()->subHours(13)->toIso8601String()));
        $this->assertTrue(FarmerDashboardService::forecastTooOld(null));
        $this->assertFalse(FarmerDashboardService::forecastTooOld(now()->subMinutes(20)->toIso8601String()));
    }

    public function test_the_assistant_uses_the_heat_maps_weekly_rating_not_the_older_stored_one(): void
    {
        $this->mock(\App\Services\Risk\BarangayWeekRiskService::class, fn ($m) => $m->shouldReceive('forBarangay')
            ->andReturn(['level' => 'low', 'reason' => 'calm', 'updated_at' => now()]));
        $stored = new \App\Models\HeatmapArea(['barangay' => 'Binubusan', 'risk_level' => 'Moderate', 'risk_type' => 'Typhoon', 'risk_computed_at' => now()]);

        $row = \App\Services\AI\ClimateRiskReplies::withWeeklyRating($stored, 'Binubusan');

        $this->assertSame('Low', $row->risk_level);
        $this->assertSame('general conditions', $row->risk_type);
        $this->assertSame('Moderate', $stored->risk_level);   // the stored row itself is untouched
    }

    private function days(float $rain, float $chance, float $et = 3, float $soil = 0.24)
    {
        return collect(range(1, 3))->map(fn ($day) => ExternalWeatherData::query()->create([
            'source' => 'Open-Meteo', 'location_name' => 'Lian, Batangas', 'latitude' => 14.033, 'longitude' => 120.650,
            'forecast_date' => now()->addDays($day - 1)->toDateString(),
            'temperature_max' => 31, 'temperature_min' => 24, 'rainfall_mm' => $rain, 'precipitation_probability' => $chance,
            'wind_speed' => 12, 'evapotranspiration_mm' => $et, 'soil_moisture' => $soil, 'fetched_at' => now(),
        ]));
    }
}
