<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\ClimateRecord;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Support\ClimateHistory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The MAO dashboard's climate-gap notice, the user list's Barangay filter, and validated-only climate records. */
class MaoAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake(['*' => Http::response([], 500)]);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Manila'));
    }

    private function maoHead(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => true, 'privacy_agreed_at' => now()]);
    }

    private function climate(string $date, bool $validated = true): ClimateRecord
    {
        $record = ClimateRecord::query()->create(['record_date' => $date, 'rainfall' => 120, 'temperature' => 28, 'humidity' => 80, 'wind_speed' => 9,
            'season' => 'Wet', 'source' => 'MAO Lian weather log']);
        // verified_at is set only by the Validate action (not mass-assignable), as here.
        $record->forceFill(['verified_at' => $validated ? now() : null])->save();

        return $record;
    }

    public function test_TC_MDB_004_the_dashboard_names_the_climate_months_that_are_missing_or_not_validated(): void
    {
        // July to November entered; November not validated yet; December (this month) has nothing.
        foreach (['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10'] as $date) {
            $this->climate($date);
        }
        $this->climate('2026-11-10', false);

        $html = $this->actingAs($this->maoHead())->get(route('mao.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-mao-climate-gaps', $html);
        $this->assertStringContainsString('No climate record yet for December 2026.', $html);
        $this->assertStringContainsString('Entered but not validated yet: November 2026.', $html);
        $this->assertStringContainsString(route('climate-records.create'), $html);
        $this->assertStringNotContainsString('October 2026', $html, 'a month that has a validated record is not named');
    }

    public function test_TC_MDB_004_filipino_and_no_notice_when_every_month_is_there(): void
    {
        $mao = $this->maoHead();
        $mao->forceFill(['preferred_language' => 'fil'])->save();
        $html = $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Wala pang climate record para sa', $html);
        $this->assertStringContainsString('Disyembre 2026', $html);

        foreach (range(0, 5) as $back) {
            $this->climate(CarbonImmutable::parse('2026-12-01')->subMonths($back)->addDays(2)->toDateString());
        }
        Cache::flush();
        $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk()->assertDontSee('data-mao-climate-gaps', false);
    }

    public function test_TC_USR_001_the_barangay_filter_keeps_only_users_registered_there(): void
    {
        $head = $this->maoHead();
        $juan = User::factory()->farmer()->create(['name' => 'Juan Dela Cruz', 'status' => User::STATUS_APPROVED, 'barangay' => 'Cumba']);
        FarmerProfile::create(['user_id' => $juan->id, 'full_name' => 'Juan Dela Cruz', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
        User::factory()->farmer()->create(['name' => 'Maria Santos', 'status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        // An account still marked Cumba whose farmer profile says another barangay is not a Cumba user.
        $moved = User::factory()->farmer()->create(['name' => 'Pedro Moved', 'status' => User::STATUS_APPROVED, 'barangay' => 'Cumba']);
        FarmerProfile::create(['user_id' => $moved->id, 'full_name' => 'Pedro Moved', 'barangay' => 'Prenza', 'farm_type' => 'Rainfed']);
        // A staff account in Cumba (no farmer profile) is.
        User::factory()->maoPersonnel()->create(['name' => 'Ana Staff', 'status' => User::STATUS_ACTIVE, 'barangay' => 'Cumba']);

        $page = $this->actingAs($head)->get(route('users.index', ['barangay' => 'Cumba']))->assertOk();
        $page->assertSee('Juan Dela Cruz')->assertSee('Ana Staff')->assertDontSee('Maria Santos')->assertDontSee('Pedro Moved');
        $page->assertSee('name="barangay"', false);

        // Together with role, status and the name sort.
        $this->actingAs($head)->get(route('users.index', ['barangay' => 'Cumba', 'role' => 'farmer', 'status' => User::STATUS_APPROVED, 'sort' => 'name_asc']))
            ->assertOk()->assertSee('Juan Dela Cruz')->assertDontSee('Ana Staff')->assertDontSee('Maria Santos');
        $this->actingAs($head)->get(route('users.index', ['barangay' => 'Balibago']))->assertOk()->assertSee('Maria Santos')->assertDontSee('Juan Dela Cruz');
    }

    public function test_TC_VAL_001_models_read_only_validated_climate_records(): void
    {
        $mao = $this->maoHead();
        $records = [];
        foreach (range(1, 6) as $back) {
            $records[] = $this->climate(CarbonImmutable::parse('2026-12-01')->subMonths($back)->addDays(4)->toDateString(), false);
        }
        $this->assertSame(0, ClimateHistory::entered()->count(), 'nothing validated: the models do not use the entries');
        $this->assertNotSame('MAO Lian weather log', ClimateHistory::forModels()[0]['source'] ?? null, 'they fall back to the station record');

        $this->actingAs($mao)->post(route('records.validate', ['type' => 'climate-records', 'id' => $records[0]->id]))->assertRedirect();
        $this->assertNotNull($records[0]->fresh()->verified_at);
        $this->assertSame([$records[0]->id], ClimateHistory::entered()->pluck('id')->all(), 'the validated record is used, the others are not');

        $this->actingAs($mao)->post(route('records.validate-all', ['type' => 'climate-records']))->assertRedirect();
        $this->assertSame(6, ClimateHistory::entered()->count());
        $this->assertSame(6, collect(ClimateHistory::forModels())->where('source', 'MAO Lian weather log')->count(), 'six validated months: the models use the entries');

        $this->actingAs($mao)->post(route('records.unvalidate', ['type' => 'climate-records', 'id' => $records[0]->id]))->assertRedirect();
        $this->assertNotContains($records[0]->id, ClimateHistory::entered()->pluck('id')->all());
    }
}
