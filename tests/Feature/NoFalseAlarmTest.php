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
