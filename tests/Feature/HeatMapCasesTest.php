<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\HeatmapArea;
use App\Models\TyphoonSafetyResponse;
use App\Models\User;
use App\Services\Risk\HeatMapCases;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The Heat Map's Cases layer: recorded events only, one season at a time, and no farmer names for farmers. */
class HeatMapCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*' => Http::response([], 500)]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-29 09:00', 'Asia/Manila'));   // dry season, from Nov 1
        Carbon::setTestNow(CarbonImmutable::now());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function farmer(string $barangay = 'Prenza', array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['role' => User::ROLE_FARMER, 'barangay' => $barangay, 'preferred_language' => 'en']);
        FarmerProfile::factory()->create(['user_id' => $user->id, 'barangay' => $barangay]);

        return $user;
    }

    private function mao(): User
    {
        return User::factory()->maoHead()->create();
    }

    private function harvest(User $farmer, string $date, float $actual = 3.0, float $predicted = 4.0, string $barangay = 'Prenza', array $attributes = []): FarmerPlantingSchedule
    {
        $plan = new FarmerPlantingSchedule;
        $plan->forceFill($attributes + [
            'user_id' => $farmer->id, 'barangay' => $barangay, 'season' => 'Dry', 'farm_type' => 'Irrigated', 'farm_area_hectares' => 1,
            'planting_date' => CarbonImmutable::parse($date)->subDays(110)->toDateString(), 'harvested_on' => $date,
            'actual_yield' => $actual, 'predicted_yield' => $predicted,
        ])->saveQuietly();

        return $plan;
    }

    private function answer(User $farmer, string $event, string $status = 'needs_help', string $at = '2026-12-05 10:00'): TyphoonSafetyResponse
    {
        return TyphoonSafetyResponse::query()->create(['user_id' => $farmer->id, 'event_key' => $event, 'event_title' => 'Typhoon '.$event,
            'status' => $status, 'responded_at' => CarbonImmutable::parse($at, 'Asia/Manila')->timezone(config('app.timezone'))]);
    }

    private function total(string $barangay, string $period = 'current'): int
    {
        return app(HeatMapCases::class)->layer($this->mao(), $period, 'en')['barangays'][$barangay]['total'];
    }

    public function test_only_recorded_losses_and_needs_help_answers_are_cases(): void
    {
        $farmer = $this->farmer();
        $this->harvest($farmer, '2026-12-01');
        $this->harvest($farmer, '2026-12-02', actual: 4.0, predicted: 4.0);   // as expected
        $this->harvest($farmer, '2026-12-03', actual: 5.0, predicted: 4.0);   // above
        $this->harvest($farmer, '2026-12-04', attributes: ['actual_yield' => null]);
        $this->harvest($farmer, '2026-12-05', attributes: ['predicted_yield' => null]);
        $this->answer($farmer, 'ALFA');
        $this->answer($farmer, 'BRAVO', 'safe');
        HeatmapArea::query()->where('barangay', 'Balibago')->update(['risk_level' => 'severe']);

        $layer = app(HeatMapCases::class)->layer($this->mao(), 'current', 'en');

        $this->assertSame(['harvest' => 1, 'help' => 1], $layer['barangays']['Prenza']['by_type']);
        $this->assertSame(2, $layer['total']);
        $this->assertSame(0, $layer['barangays']['Balibago']['total']);
        $this->assertCount(19, $layer['barangays']);
    }

    public function test_season_limits_are_the_first_and_last_day_in_manila(): void
    {
        $farmer = $this->farmer();
        $this->harvest($farmer, '2026-10-31');
        $this->harvest($farmer, '2026-11-01');
        $this->harvest($farmer, '2026-04-30');
        $this->answer($farmer, 'LAST-WET', at: '2026-10-31 23:30');
        $this->answer($farmer, 'FIRST-DRY', at: '2026-11-01 00:30');   // still Oct 31 in UTC

        $this->assertSame(2, $this->total('Prenza'));
        $this->assertSame(2, $this->total('Prenza', 'previous'));
        $this->assertSame(5, $this->total('Prenza', 'all'));
        $this->assertSame(2, $this->total('Prenza', 'anything-else'));
    }

    public function test_a_case_is_counted_once_under_the_official_barangay_name(): void
    {
        $farmer = $this->farmer('Barangay 1 (Pob.)');
        $farm = Farm::withoutEvents(fn () => Farm::query()->create(['user_id' => $farmer->id, 'farm_name' => 'A', 'barangay' => 'Barangay 1 (Pob.)', 'farm_size_hectares' => 1]));
        foreach (['Barangay 1 (Pob.)', 'BARANGAY 1 POB'] as $spelling) {
            $this->harvest($farmer, '2026-12-01', barangay: $spelling, attributes: ['farm_id' => $farm->id]);   // the same harvest twice
        }
        $this->harvest($farmer, '2026-12-08', barangay: 'BARANGAY 1 POB', attributes: ['farm_id' => $farm->id]);

        $this->assertSame(2, $this->total('Barangay 1 (Pob.)'));
    }

    public function test_an_answer_changed_to_safe_is_no_longer_a_case(): void
    {
        $answer = $this->answer($this->farmer(), 'ALFA');
        $this->assertSame(1, $this->total('Prenza'));
        $answer->update(['status' => 'safe']);
        $this->assertSame(0, $this->total('Prenza'));
    }

    public function test_demo_records_are_left_out_and_only_mao_is_told(): void
    {
        $this->harvest($this->farmer(), '2026-12-01', attributes: ['prediction_source' => 'demo_seed']);
        $this->harvest($this->farmer(), '2026-12-02', attributes: ['notes' => '[demo_seed] WS 2026.']);
        $this->answer($this->farmer('Prenza', ['email' => 'someone@iclimate.test']), 'ALFA');

        $mao = $this->actingAs($this->mao())->getJson('/api/heat-map?layer=cases')->assertOk();
        $this->assertSame(0, $mao->json('summary.total'));
        $this->assertStringContainsString('3 sample records are not counted.', $mao->json('html'));
        $this->assertStringNotContainsString('sample', $this->actingAs($this->farmer())->getJson('/api/heat-map?layer=cases')->json('html'));
    }

    public function test_zero_cases_use_the_neutral_colour_and_more_cases_are_darker(): void
    {
        $json = $this->actingAs($this->mao())->getJson('/api/heat-map?layer=cases')->assertOk()->json();
        $this->assertSame(['cases_0'], collect($json['barangays'])->pluck('level')->unique()->all());
        $this->assertStringContainsString('No cases recorded for this period.', $json['html']);
        $this->assertStringContainsString('Dry season (Nov 2026 – Apr 2027)', $json['legend']);
        $this->assertStringContainsString('10 or more cases', $json['legend']);

        $levels = array_map(HeatMapCases::levelFor(...), [0, 1, 2, 3, 5, 6, 9, 10, 500]);
        $this->assertSame(['cases_0', 'cases_1', 'cases_1', 'cases_2', 'cases_2', 'cases_3', 'cases_3', 'cases_4', 'cases_4'], $levels);
        $light = array_map(fn (string $hex): int => array_sum(array_map('hexdec', str_split(substr($hex, 1), 2))), array_values(HeatMapCases::colors()));
        $sorted = $light;
        rsort($sorted);
        $this->assertSame($sorted, $light);
    }

    public function test_farmers_get_totals_only_and_never_a_name(): void
    {
        $other = $this->farmer('Prenza', ['name' => 'Private Person']);
        $this->harvest($other, '2026-12-01');
        $this->answer($other, 'ALFA');
        $viewer = $this->farmer('Balibago');

        $this->actingAs($viewer);
        $api = $this->getJson('/api/heat-map?layer=cases')->assertOk();
        $detail = $this->getJson('/heat-map/cases/Prenza/detail')->assertOk();
        $page = $this->get('/heat-map?range=cases&season=all')->assertOk();
        foreach ([$api->getContent(), $detail->getContent(), $page->getContent()] as $body) {
            $this->assertStringNotContainsString('Private Person', $body);
            $this->assertStringNotContainsString('by_type', $body);
            $this->assertStringNotContainsString('data-heat-map-case-types', $body);
            $this->assertStringNotContainsString('data-heat-map-case-records', $body);
        }
        $this->assertStringContainsString('2 cases', $detail->json('html'));
        $this->assertNull(app(HeatMapCases::class)->records($viewer, 'Prenza', 'all'));
        $this->assertNull(app(HeatMapCases::class)->records(null, 'Prenza', 'all'));
    }

    public function test_mao_sees_counts_by_type_and_farmer_names(): void
    {
        $farmer = $this->farmer('Prenza', ['name' => 'Private Person']);
        $this->harvest($farmer, '2026-12-01');
        $this->answer($farmer, 'ALFA');

        $html = $this->actingAs($this->mao())->getJson('/heat-map/cases/Prenza/detail')->assertOk()->json('html');
        foreach (['2 cases', 'Private Person', 'Harvested 3.00 t/ha, expected 4.00 t/ha', 'Needed help: Typhoon ALFA', 'Dec 1, 2026', 'data-heat-map-case-types'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->getJson('/heat-map/cases/Nowhere/detail')->assertNotFound();
    }

    public function test_the_page_has_the_layer_its_legend_and_season_choice_in_both_languages(): void
    {
        $html = $this->actingAs($this->mao())->get('/heat-map')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-heat-map-legend="cases"\s+hidden/', $html);
        $this->assertStringContainsString('<option value="cases"', $html);
        $this->assertStringNotContainsString('Cases / occurrences', $html);

        $fil = $this->farmer('Prenza', ['preferred_language' => 'fil']);
        $this->harvest($fil, '2026-12-01');
        $html = $this->actingAs($fil)->withSession(['locale' => 'fil'])->get('/heat-map?range=cases')->assertOk()->getContent();
        foreach (['Mga naitalang kaso sa bawat barangay', '1 kaso sa Lian', 'Ngayong season', '10 o higit pang kaso', 'Tag-araw ('] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('farmer.heat_map', $html);
    }

    public function test_sample_cases_fill_every_barangay_and_period_only_when_switched_on_and_say_so(): void
    {
        $mao = $this->mao();
        $cases = app(\App\Services\Risk\HeatMapCases::class);
        $losses = app(\App\Services\Reports\HarvestLosses::class);
        $this->assertSame(0, $cases->layer($mao, 'all', 'en')['total']);
        $this->assertSame(0, $losses->build($mao)['recorded']);
        $this->actingAs($mao)->get('/reports')->assertOk()->assertDontSee('Includes sample data');

        config(['iclimate.sample_cases' => true]);
        foreach (['current', 'previous', 'all'] as $period) {
            $layer = $cases->layer($mao, $period, 'en');
            $this->assertTrue($layer['includes_samples']);
            $this->assertSame('Includes sample data', $layer['source']);
            $this->assertGreaterThan(0, $layer['by_type']['help']);
            if ($period !== 'previous') {
                $this->assertSame([], array_keys(array_filter($layer['barangays'], fn (array $b): bool => $b['total'] === 0)), $period);
            }
            foreach ([$this->farmer(), $mao] as $viewer) {
                $json = $this->actingAs($viewer)->getJson("/api/heat-map?layer=cases&period=$period")->assertOk();
                $this->assertStringContainsString('Includes sample data', $json->json('legend'));
            }
        }

        // The loss list holds the same harvests as the map, and nothing was saved: estimates and averages never see them.
        $this->assertSame($cases->layer($mao, 'all', 'en')['by_type']['harvest'], $losses->build($mao)['recorded']);
        $this->assertSame($cases->layer($mao, 'current', 'en')['by_type']['harvest'], $losses->build($mao, 'Dry-2026')['totals']['harvests']);
        $this->assertSame(0, FarmerPlantingSchedule::query()->count());
        $this->assertTrue($losses->forFarmer($this->farmer())->isEmpty());
        $this->actingAs($mao)->get('/reports')->assertOk()->assertSee('Includes sample data');
    }

    public function test_the_seeded_sample_harvests_count_only_when_samples_are_on(): void
    {
        $this->harvest($this->farmer(), '2026-12-01', attributes: ['prediction_source' => 'demo_seed']);
        $cases = app(\App\Services\Risk\HeatMapCases::class);
        $off = $cases->layer($this->mao(), 'current', 'en');
        $this->assertSame([0, 1, false], [$off['total'], $off['demo'], $off['includes_samples']]);

        config(['iclimate.sample_cases' => true]);
        $on = $cases->layer($this->mao(), 'current', 'en');
        $this->assertSame([4, 0], [$on['barangays']['Prenza']['total'], $on['demo']]);   // 3 from SampleCases and this one
    }
}
