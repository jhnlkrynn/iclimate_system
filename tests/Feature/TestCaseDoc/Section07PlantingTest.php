<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Advisory;
use App\Models\ExternalWeatherData;
use App\Models\Farm;
use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\RiceVariety;
use App\Models\User;
use App\Models\WeatherForecastFeedback;
use App\Models\YieldPredictionRequest;
use App\Models\FarmerSurveyResponse;
use App\Support\VarietyHarvestEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Section07PlantingTest extends TestCase
{
    use RefreshDatabase;

    private function farmerWithFarm(): array
    {
        $u = User::factory()->farmer()->create([
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => 'Balibago']);
        $farm = Farm::create([
            'user_id' => $u->id,
            'farm_name' => 'Bukid 1',
            'barangay' => 'Balibago',
            'farm_type' => 'Irrigated',
            'farm_size_hectares' => 1.5,
            'is_primary' => true,
            'verification_status' => Farm::VERIFICATION_APPROVED,
        ]);

        return [$u, $farm];
    }

    private function activeVariety(): RiceVariety
    {
        return RiceVariety::query()->create([
            'import_key' => 'nsic-rc-222',
            'variety_name' => 'NSIC Rc 222',
            'variety_type' => 'Inbred',
            'farm_irrigated' => true,
            'farm_rainfed' => true,
            'maturity_tpr_ds' => 114,
            'maturity_tpr_ws' => 114,
            'maturity_dwsr_ds' => 107,
            'maturity_dwsr_ws' => 107,
            'yield_tpr_ds' => 6.1,
            'yield_tpr_ws' => 5.7,
            'is_active' => true,
        ]);
    }

    private function baseSchedulePayload(Farm $farm, RiceVariety $variety): array
    {
        return [
            'farm_id' => $farm->id,
            'planting_date' => '2026-06-10',
            'season' => 'Wet',
            'farm_type' => 'Irrigated',
            'farm_area' => '1.5',
            'rice_variety_id' => $variety->id,
            'crop_establishment' => VarietyHarvestEstimator::ESTABLISHMENTS[0],
            'seedling_age_days' => '21',
            'harvest_date_mode' => 'auto',
        ];
    }

    public function test_TC_PLS_001(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $this->baseSchedulePayload($farm, $variety))->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->first();
        $this->assertNotNull($schedule);
        $this->assertNotNull($schedule->scheduled_harvest_date);
    }

    public function test_TC_PLS_002(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['season' => ''] + $this->baseSchedulePayload($farm, $variety))
            ->assertSessionHasErrors('season');
    }

    public function test_TC_PLS_003(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['season' => 'Summer'] + $this->baseSchedulePayload($farm, $variety))
            ->assertSessionHasErrors('season');
    }

    public function test_TC_PLS_004(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['scheduled_harvest_date' => '2026-06-01', 'harvest_date_mode' => 'manual'] + $this->baseSchedulePayload($farm, $variety))
            ->assertSessionHasErrors('scheduled_harvest_date');
    }

    public function test_TC_PLS_005(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->put(route('farmer.planting-schedules.update', $schedule), [
            'harvest_date_mode' => 'manual',
            'scheduled_harvest_date' => '2026-10-15',
        ] + $base)->assertRedirect();
        $this->assertSame('2026-10-15', $schedule->fresh()->scheduled_harvest_date->toDateString());
    }

    public function test_TC_PLS_006(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->put(route('farmer.planting-schedules.update', $schedule), [
            'harvest_date_mode' => 'auto',
            'crop_establishment' => VarietyHarvestEstimator::DIRECT_WET,
        ] + $base)->assertRedirect();
        $directDate = $schedule->fresh()->scheduled_harvest_date->toDateString();

        $this->actingAs($farmer)->put(route('farmer.planting-schedules.update', $schedule), [
            'harvest_date_mode' => 'auto',
            'crop_establishment' => VarietyHarvestEstimator::TRANSPLANTED,
            'seedling_age_days' => '21',
        ] + $base)->assertRedirect();
        $transplantedDate = $schedule->fresh()->scheduled_harvest_date->toDateString();
        $this->assertNotSame($directDate, $transplantedDate);
    }

    public function test_TC_PLS_007(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), ['seedling_age_days' => '21'] + $this->baseSchedulePayload($farm, $variety))
            ->assertRedirect();
    }

    public function test_TC_PLS_008(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['seedling_age_days' => '4'] + $this->baseSchedulePayload($farm, $variety))
            ->assertSessionHasErrors('seedling_age_days');
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['seedling_age_days' => '61'] + $this->baseSchedulePayload($farm, $variety))
            ->assertSessionHasErrors('seedling_age_days');
    }

    public function test_TC_PLS_009(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->put(route('farmer.planting-schedules.update', $schedule), [
            'actual_yield' => '5.2',
            'harvested_on' => now()->toDateString(),
            'status' => 'harvested',
        ] + $base)->assertRedirect();
        $this->assertEquals(5.2, (float) $schedule->fresh()->actual_yield);
    }

    public function test_TC_PLS_010(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.planting-schedules.edit', $schedule))
            ->put(route('farmer.planting-schedules.update', $schedule), ['actual_yield' => '16'] + $base)
            ->assertSessionHasErrors('actual_yield');
    }

    public function test_TC_PLS_011(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.planting-schedules.edit', $schedule))
            ->put(route('farmer.planting-schedules.update', $schedule), ['harvested_on' => now()->addDay()->toDateString()] + $base)
            ->assertSessionHasErrors('harvested_on');
    }

    public function test_TC_PLS_012(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->put(route('farmer.planting-schedules.update', $schedule), ['progress_status' => FarmerPlantingSchedule::MANUAL_STATUSES[0]] + $base)->assertRedirect();
        $this->assertSame(FarmerPlantingSchedule::MANUAL_STATUSES[0], $schedule->fresh()->progress_status);
    }

    public function test_TC_PLS_013(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $base)->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.planting-schedules.edit', $schedule))
            ->put(route('farmer.planting-schedules.update', $schedule), ['notes' => str_repeat('N', 2001)] + $base)
            ->assertSessionHasErrors('notes');
    }

    public function test_TC_PLS_014(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $inactive = RiceVariety::query()->create([
            'import_key' => 'old-variety',
            'variety_name' => 'Old Variety',
            'variety_type' => 'Inbred',
            'is_active' => false,
        ]);
        $base = $this->baseSchedulePayload($farm, $variety);
        $this->actingAs($farmer)->from(route('farmer.planting-schedules.create'))
            ->post(route('farmer.planting-schedules.store'), ['rice_variety_id' => $inactive->id] + $base)
            ->assertSessionHasErrors('rice_variety_id');
    }

    public function test_TC_PLS_015(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $this->baseSchedulePayload($farm, $variety))->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->delete(route('farmer.planting-schedules.destroy', $schedule))->assertRedirect();
        $this->assertDatabaseMissing('farmer_planting_schedules', ['id' => $schedule->id]);
    }

    public function test_TC_PLS_016(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $this->baseSchedulePayload($farm, $variety))->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        [$other] = $this->farmerWithFarm();
        $rOther = $this->actingAs($other)->get(route('farmer.planting-schedules.edit', $schedule));
        $this->assertTrue(in_array($rOther->getStatusCode(), [403, 404], true));
    }

    public function test_TC_ACT_001(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertRedirect();
        $this->assertNotNull(FarmerPlantingSchedule::where('user_id', $farmer->id)->first());
    }

    public function test_TC_ACT_002(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
        ])->assertSessionHasErrors('rice_variety_id', null, 'activity');
    }

    public function test_TC_ACT_003(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'harvested',
            'farm_id' => $farm->id,
        ])->assertRedirect();
    }

    public function test_TC_ACT_004(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            // Tomorrow in Lian (the controller's BusinessClock day): now()->addDay() is still today there from 00:00 to 08:00.
            'date' => \App\Support\BusinessClock::today()->addDay()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertSessionHasErrors('date', null, 'activity');
    }

    public function test_TC_ACT_005(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->subYears(4)->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertSessionHasErrors('date', null, 'activity');
    }

    public function test_TC_ACT_006(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.my-farm'))
            ->post(route('farmer.yield-survey.store', $schedule), ['actual_yield' => '4.75'])
            ->assertRedirect();
        $this->assertEquals(4.75, (float) $schedule->fresh()->actual_yield);
    }

    public function test_TC_ACT_007(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.my-farm'))
            ->post(route('farmer.yield-survey.store', $schedule), ['actual_yield' => '4.755'])
            ->assertSessionHasErrors('actual_yield', null, 'yield_survey');
    }

    public function test_TC_ACT_008(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $farm->id,
            'rice_variety_id' => (string) $variety->id,
        ])->assertRedirect();
        $schedule = FarmerPlantingSchedule::where('user_id', $farmer->id)->firstOrFail();

        $this->actingAs($farmer)->from(route('farmer.my-farm'))
            ->post(route('farmer.yield-survey.store', $schedule), ['actual_yield' => '0'])
            ->assertSessionHasErrors('actual_yield', null, 'yield_survey');
    }

    public function test_TC_ACT_009(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        [, $otherFarm] = $this->farmerWithFarm();

        $rOther = $this->actingAs($farmer)->post(route('farmer.activities.store'), [
            'date' => now()->toDateString(),
            'kind' => 'planted',
            'farm_id' => $otherFarm->id,
            'rice_variety_id' => (string) $variety->id,
        ]);
        $this->assertTrue(in_array($rOther->getStatusCode(), [403, 404, 302], true));
    }

    public function test_TC_CAL_001(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->get(route('calendar.index'))->assertOk();
    }

    public function test_TC_CAL_002(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->get(route('calendar.index', ['month' => now()->addMonth()->format('Y-m')]))->assertOk();
    }

    public function test_TC_CAL_003(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $variety = $this->activeVariety();
        $this->actingAs($farmer)->post(route('farmer.planting-schedules.store'), $this->baseSchedulePayload($farm, $variety))->assertRedirect();
        $this->actingAs($farmer)->get(route('calendar.index', ['month' => '2026-06']))->assertOk()->assertSee('Bukid 1');
    }

    public function test_TC_CAL_004(): void
    {
        [$farmer] = $this->farmerWithFarm();
        ExternalWeatherData::query()->create([
            'source' => 'pagasa',
            'latitude' => 14.035,
            'longitude' => 120.655,
            'barangay' => 'Balibago',
            'forecast_date' => now('Asia/Manila')->addDay()->toDateString(),
            'rainfall_mm' => 3.0,
            'temperature_c' => 30.0,
            'humidity_pct' => 70.0,
            'wind_speed_kmh' => 10.0,
            'weather_condition' => 'Partly Cloudy',
            'fetched_at' => now(),
        ]);
        $this->actingAs($farmer)->get(route('calendar.index'))->assertOk();
    }

    public function test_TC_CAL_005(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->get(route('calendar.index', ['month' => '2029-01']))->assertOk();
    }

    private function seedYesterdayWeather(): string
    {
        $yesterday = now('Asia/Manila')->subDay()->toDateString();
        ExternalWeatherData::query()->create([
            'source' => 'pagasa',
            'latitude' => 14.035,
            'longitude' => 120.655,
            'barangay' => 'Balibago',
            'forecast_date' => $yesterday,
            'rainfall_mm' => 5.0,
            'temperature_c' => 29.0,
            'humidity_pct' => 75.0,
            'wind_speed_kmh' => 10.0,
            'weather_condition' => 'Light Rain',
            'fetched_at' => now()->subDay(),
        ]);

        return $yesterday;
    }

    public function test_TC_SRV_001(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $yesterday = $this->seedYesterdayWeather();
        $this->actingAs($farmer)->postJson(route('farmer.forecast-survey.store'), [
            'forecast_date' => $yesterday,
            'accuracy' => WeatherForecastFeedback::ACCURACY_VALUES[0],
            'observed_condition' => 'Light Rain',
        ])->assertOk();
    }

    public function test_TC_SRV_002(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $yesterday = $this->seedYesterdayWeather();
        $this->actingAs($farmer)->postJson(route('farmer.forecast-survey.store'), [
            'forecast_date' => $yesterday,
            'accuracy' => '',
        ])->assertUnprocessable();
    }

    public function test_TC_SRV_003(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $yesterday = $this->seedYesterdayWeather();
        $this->actingAs($farmer)->postJson(route('farmer.forecast-survey.store'), [
            'forecast_date' => $yesterday,
            'accuracy' => WeatherForecastFeedback::ACCURACY_VALUES[0],
            'observed_condition' => 'Snow',
        ])->assertUnprocessable();
    }

    public function test_TC_SRV_004(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->post(route('farmer.survey.store'), [
            'subject' => FarmerSurveyResponse::SUBJECTS[0],
            'useful' => 5,
            'accurate' => 4,
            'helpful' => 5,
            'comment' => 'Very helpful guidance.',
        ])->assertRedirect();
    }

    public function test_TC_SRV_005(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->from(route('farmer.dashboard'))->post(route('farmer.survey.store'), [
            'subject' => FarmerSurveyResponse::SUBJECTS[0],
            'useful' => 6,
            'accurate' => 4,
            'helpful' => 5,
        ])->assertSessionHasErrors('useful');
    }

    public function test_TC_SRV_006(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->from(route('farmer.dashboard'))->post(route('farmer.survey.store'), [
            'subject' => FarmerSurveyResponse::SUBJECTS[0],
            'useful' => 5,
            'accurate' => 4,
            'helpful' => 5,
            'comment' => str_repeat('C', 1001),
        ])->assertSessionHasErrors('comment');
    }

    public function test_TC_SRV_007(): void
    {
        [$farmer] = $this->farmerWithFarm();
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE]);
        $draftAdv = Advisory::create([
            'title' => 'Draft Adv',
            'content' => 'Draft content',
            'type' => 'General',
            'severity' => 'low',
            'status' => 'draft',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($farmer)->from(route('farmer.dashboard'))->post(route('farmer.survey.store'), [
            'subject' => FarmerSurveyResponse::SUBJECT_ADVISORY,
            'useful' => 5,
            'accurate' => 4,
            'helpful' => 5,
            'planting_advisory_id' => $draftAdv->id,
        ])->assertSessionHasErrors('planting_advisory_id');
    }

    public function test_TC_SRV_008(): void
    {
        [$farmer] = $this->farmerWithFarm();
        [$other] = $this->farmerWithFarm();
        $otherReq = YieldPredictionRequest::create([
            'user_id' => $other->id,
            'scope' => 'farm',
            'season' => 'Wet',
            'farm_type' => 'Irrigated',
            'area_hectares' => 1.0,
            'target_month' => now()->startOfMonth(),
            'status' => 'done',
        ]);
        $this->actingAs($farmer)->from(route('farmer.dashboard'))->post(route('farmer.survey.store'), [
            'subject' => FarmerSurveyResponse::SUBJECT_PREDICTION,
            'useful' => 5,
            'accurate' => 4,
            'helpful' => 5,
            'yield_prediction_request_id' => $otherReq->id,
        ])->assertSessionHasErrors('yield_prediction_request_id');
    }

    public function test_TC_SRV_009(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE]);
        $this->actingAs($mao)->get('/mao/climora-feedback')->assertOk();
    }

    public function test_TC_SRV_010(): void
    {
        // SQA 2026-12-05 (TC-SRV-010): the in-app usability survey is back (tests/Feature/UsabilitySurveyTest.php).
        [$farmer] = $this->farmerWithFarm();
        $this->actingAs($farmer)->get('/usability-survey')->assertOk();
    }
}
