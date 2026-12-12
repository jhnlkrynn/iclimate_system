<?php

namespace Tests\Feature;

use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Services\Advisories\AdvisoryAlertService;
use App\Services\TyphoonSafetyService;
use App\Services\Weather\LianBarangayWeatherService;
use App\Support\LianBarangays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-12-12: a "Typhoon Warning" test alert with no end date kept the farmer Safety Check-In (and a Severe Heat Map)
 * open on a clear day. Only trusted, current, forecast-backed typhoon events may open it.
 */
class TyphoonEventExpiryTest extends TestCase
{
    use RefreshDatabase;

    // ---- Phase 1: every alert expires

    public function test_old_typhoon_alert_without_end_date_is_not_an_open_event(): void
    {
        $this->maoTyphoonAlert(now()->subDays(5));

        $this->assertNull($this->service()->activeEvent());
    }

    public function test_recent_typhoon_alert_without_end_date_is_still_an_open_event(): void
    {
        $advisory = $this->maoTyphoonAlert(now()->subHours(6));

        $this->assertSame('advisory-'.$advisory->id, $this->service()->activeEvent()['key'] ?? null);
    }

    public function test_typhoon_alert_with_future_end_date_stays_open_past_three_days(): void
    {
        $advisory = $this->maoTyphoonAlert(now()->subDays(5), ['valid_until' => now()->addDay()]);

        $this->assertSame('advisory-'.$advisory->id, $this->service()->activeEvent()['key'] ?? null);
    }

    public function test_new_mao_alerts_get_an_end_date_unless_the_mao_chooses_one(): void
    {
        $mao = $this->mao();
        $service = app(AdvisoryAlertService::class);

        $typhoon = $service->create($this->alertData(['title' => 'Typhoon Warning', 'type' => 'typhoon']), $mao)['advisories']->first();
        $general = $service->create($this->alertData(['title' => 'Plant early', 'type' => 'general']), $mao)['advisories']->first();
        $chosen = $service->create($this->alertData(['title' => 'Flood', 'type' => 'flood', 'valid_until' => now()->addHours(10)]), $mao)['advisories']->first();

        $this->assertEqualsWithDelta(now()->addDays(3)->timestamp, $typhoon->valid_until->timestamp, 5);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $general->valid_until->timestamp, 5);
        $this->assertEqualsWithDelta(now()->addHours(10)->timestamp, $chosen->valid_until->timestamp, 5);
    }

    // ---- Phase 2: only trusted sources

    public function test_rain_advisory_that_mentions_a_storm_does_not_open_a_check_in(): void
    {
        PlantingAdvisory::factory()->create($this->published([
            'title' => 'Heavy rainfall warning: storm signal no. 1 nearby',
            'summary' => 'Thunderstorm and tropical storm conditions possible.',
            'source' => 'Weather Rules',
        ]));
        PlantingAdvisory::factory()->create($this->published([
            'title' => 'Prepare for typhoon season',
            'source' => 'MAO Alert',
            'metadata' => ['alert_type' => 'general'],
        ]));
        PlantingAdvisory::factory()->create($this->published([
            'title' => 'Rainfall Advisory No. 3',
            'summary' => 'Tropical cyclone Ada brings rain.',
            'source' => PlantingAdvisory::SOURCE_PAGASA_ONLINE_ADVISORY,
            'metadata' => ['bulletin_type' => 'rainfall'],
        ]));
        PlantingAdvisory::factory()->create($this->published([
            'title' => 'PAGASA Weekly Weather Outlook',
            'summary' => 'A tropical cyclone may enter PAR.',
            'source' => PlantingAdvisory::SOURCE_PAGASA_WEEKLY_OUTLOOK,
        ]));

        $this->assertNull($this->service()->activeEvent());
        $this->assertNull($this->service()->unconfirmedEvent());
    }

    public function test_pagasa_cyclone_bulletin_opens_a_check_in_even_on_a_calm_forecast(): void
    {
        $this->saveForecast(rain: 0.0, wind: 10.0);
        $advisory = PlantingAdvisory::factory()->create($this->published([
            'title' => 'Tropical Cyclone Bulletin No. 4',
            'source' => PlantingAdvisory::SOURCE_PAGASA_ONLINE_ADVISORY,
            'metadata' => ['bulletin_type' => 'cyclone'],
        ]));

        $this->assertSame('advisory-'.$advisory->id, $this->service()->activeEvent()['key'] ?? null);
    }

    // ---- Phase 3: checked against the forecast

    public function test_typhoon_mao_alert_on_a_calm_forecast_is_hidden_from_farmers_and_flagged_for_the_mao(): void
    {
        $this->saveForecast(rain: 0.4, wind: 20.0);   // the 2026-12-12 screenshot: clear, 4% rain, 20 km/h
        $advisory = $this->maoTyphoonAlert(now()->subHour(), ['valid_until' => now()->addDays(2)]);

        $this->assertNull($this->service()->activeEvent());
        $this->assertSame('advisory-'.$advisory->id, $this->service()->unconfirmedEvent()['key'] ?? null);
    }

    public function test_typhoon_mao_alert_backed_by_strong_wind_opens_the_check_in(): void
    {
        $this->saveForecast(rain: 5.0, wind: 70.0);
        $advisory = $this->maoTyphoonAlert(now()->subHour(), ['valid_until' => now()->addDays(2)]);

        $this->assertSame('advisory-'.$advisory->id, $this->service()->activeEvent()['key'] ?? null);
        $this->assertNull($this->service()->unconfirmedEvent());
    }

    // ---- Phase 4: MAO controls

    public function test_typhoon_alert_needs_the_mao_to_confirm_it(): void
    {
        $mao = $this->mao();
        $form = ['title' => 'Typhoon Warning', 'type' => 'typhoon', 'severity' => 'high', 'message' => 'Stay safe.', 'recipients' => 'all', 'send' => 'now'];

        $this->actingAs($mao)->post(route('mao.alerts.store'), $form)->assertSessionHasErrors('confirm_typhoon');
        $this->assertDatabaseCount('planting_advisories', 0);

        $this->actingAs($mao)->post(route('mao.alerts.store'), $form + ['confirm_typhoon' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('planting_advisories', 1);
    }

    public function test_mao_can_end_an_alert_now(): void
    {
        $mao = $this->mao();
        $advisory = app(AdvisoryAlertService::class)->create($this->alertData(['title' => 'Typhoon Warning', 'type' => 'typhoon']), $mao)['advisories']->first();
        $this->assertNotNull($this->service()->activeEvent());

        $this->actingAs($mao)->post(route('mao.alerts.end', $advisory->metadata['alert_batch']))->assertSessionHas('success');

        $this->travel(2)->seconds();
        $this->assertNull($this->service()->activeEvent());
    }

    private function service(): TyphoonSafetyService
    {
        return new TyphoonSafetyService;
    }

    private function mao(): User
    {
        return User::factory()->create(['role' => 'mao']);
    }

    private function alertData(array $overrides): array
    {
        return $overrides + ['severity' => 'high', 'message' => 'Stay safe.', 'recommended_action' => null, 'barangays' => [], 'scheduled_for' => null];
    }

    private function published(array $overrides): array
    {
        return $overrides + [
            'summary' => 'Weather update.',
            'message' => 'Weather update.',
            'content' => 'Weather update.',
            'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'published_at' => now()->subHour(),
            'valid_from' => now()->subHour(),
            'valid_until' => now()->addDay(),
        ];
    }

    private function maoTyphoonAlert($postedAt, array $overrides = []): PlantingAdvisory
    {
        return PlantingAdvisory::factory()->create($overrides + [
            'title' => 'Typhoon Warning',
            'summary' => 'Ihanda ang palayan sa malakas na ulan.',
            'message' => 'Ihanda ang palayan sa malakas na ulan.',
            'content' => 'Ihanda ang palayan sa malakas na ulan.',
            'source' => 'MAO Alert',
            'metadata' => ['alert_type' => 'typhoon', 'alert_batch' => 'test-batch'],
            'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'published_at' => $postedAt,
            'created_at' => $postedAt,
            'valid_from' => null,
            'valid_until' => null,
        ]);
    }

    /** Every barangay gets the same forecast for today and tomorrow. */
    private function saveForecast(float $rain, float $wind): void
    {
        $today = CarbonImmutable::now('Asia/Manila');
        $daily = [
            ['date' => $today->toDateString(), 'rainfall' => $rain, 'wind_speed_max' => $wind],
            ['date' => $today->addDay()->toDateString(), 'rainfall' => $rain, 'wind_speed_max' => $wind],
        ];
        $records = collect(LianBarangays::all())->mapWithKeys(fn ($b) => [$b => ['daily' => $daily, 'fetched_at' => now()->toIso8601String()]])->all();

        $this->mock(LianBarangayWeatherService::class, fn ($mock) => $mock->shouldReceive('savedForecasts')->andReturn($records));
    }
}
