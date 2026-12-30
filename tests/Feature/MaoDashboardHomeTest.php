<?php

namespace Tests\Feature;

use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\PlantingAdvisory;
use App\Models\TyphoonSafetyResponse;
use App\Models\User;
use App\Services\Analytics\FarmerDashboardService;
use App\Services\TyphoonSafetyService;
use App\Services\Weather\LianBarangayWeatherService;
use App\Support\LianBarangays;
use App\Support\ProjectYieldDataset;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * MAO Dashboard (2026-10): four KPI tiles, the "Kailangan ng Aksyon" list, a small Heat Map preview and four charts,
 * all from saved data. The Operations page is gone (its parts moved to Advisories, Calendar and Reports),
 * the MAO sidebar is one list of ten pages, and Chatbot Knowledge belongs to IT.
 */
class MaoDashboardHomeTest extends TestCase
{
    use RefreshDatabase;

    /** The barangays given to storeForecasts(), so html() can put the saved forecasts back after dropping the cache. */
    private ?array $forecasts = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-10-06 10:00:00', 'Asia/Manila'));   // Wet season 2026 (May–October)
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);
    }

    private function mao(): User
    {
        return User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);
    }

    private function farmer(string $barangay = 'Prenza'): User
    {
        $user = User::factory()->farmer()->create(['barangay' => $barangay, 'status' => User::STATUS_ACTIVE]);
        FarmerProfile::factory()->create(['user_id' => $user->id, 'barangay' => $barangay]);
        if (\App\Support\ActiveFarm::available()) {
            \App\Models\Farm::query()->where('user_id', $user->id)->update(['verification_status' => \App\Models\Farm::VERIFICATION_APPROVED, 'verified_at' => now()]);
        }

        return $user;
    }

    /** The dashboard as a fresh visit (its prepared copy is dropped; saved forecasts are put back). */
    private function html(?User $as = null): string
    {
        Cache::flush();
        if ($this->forecasts !== null) {
            $this->storeForecasts($this->forecasts);
        }

        return $this->actingAs($as ?? $this->mao())->get(route('mao.dashboard'))->assertOk()->getContent();
    }

    /** The visible words of one KPI tile. */
    private function tile(string $html, string $key): string
    {
        $this->assertSame(1, preg_match('#<a class="mhd-tile"[^>]*data-kpi="'.$key.'">(.*?)</a>#s', $html, $m), "tile {$key}");

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $m[1]))));
    }

    /** Replaces the yield history with known monthly rows. */
    private function yieldRows(array $rows): void
    {
        $this->app->instance(ProjectYieldDataset::class, new class($rows) extends ProjectYieldDataset
        {
            public function __construct(private array $custom) {}

            public function available(): bool
            {
                return true;
            }

            public function rows(): Collection
            {
                return collect($this->custom);
            }
        });
    }

    /** Saves a calm 16-day forecast for every barangay, with very heavy rain tomorrow in the given ones (High this week). */
    private function storeForecasts(array $highRisk = []): void
    {
        $this->forecasts = $highRisk;
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $records = [];
        foreach (LianBarangays::all() as $barangay) {
            $records[$barangay] = ['barangay' => $barangay, 'temperature_c' => 28.0, 'fetched_at' => now()->toIso8601String(), 'observed_at' => now()->toIso8601String(),
                'daily' => array_map(fn (int $i) => ['date' => $today->addDays($i)->toDateString(), 'rainfall' => in_array($barangay, $highRisk, true) && $i === 1 ? 60.0 : 4.0,
                    'wind_speed_max' => 12.0, 'temperature_max' => 31.0], range(0, 15))];
        }
        Cache::forever(LianBarangayWeatherService::STORE_KEY, ['records' => $records, 'status' => []]);
    }

    // ------------------------------------------------------------ the page

    public function test_the_dashboard_is_four_tiles_the_action_list_the_map_preview_and_the_charts(): void
    {
        $this->yieldRows([['year' => 2024, 'month' => 6, 'yield' => 3.8, 'split' => null]]);
        $this->storeForecasts();
        FarmerPlantingSchedule::query()->create(['user_id' => $this->farmer()->id, 'planting_date' => '2026-06-10', 'scheduled_harvest_date' => '2026-09-28',
            'season' => 'Wet', 'farm_type' => 'Irrigated', 'barangay' => 'Prenza', 'farm_area_hectares' => 1.5]);
        $html = $this->html();

        // A tile is shown only with a figure (2026-10-07): no farmer has a saved yield estimate here, so that tile is left out.
        preg_match_all('#data-kpi="([a-z]+)"#', $html, $tiles);
        // Since 2026-10-08 a second row follows: farmers with a planting plan, harvests due and advisories in effect
        // (rice production has no records here, so it is left out too). MaoDashboardFiguresTest checks their numbers.
        // Since 2026-11-30 (f22861fd, Figma 8 tiles) the Expected yield tile always stays, empty ("—") without estimates.
        $this->assertSame(['farmers', 'area', 'yield', 'risk', 'plans', 'harvests', 'advisories'], $tiles[1]);
        foreach (['Registered farmers', 'Area planted', 'High-risk barangays'] as $label) {
            $this->assertStringContainsString($label, $html, $label);
        }
        $yieldTile = $this->tile($html, 'yield');
        $this->assertStringStartsWith('Expected yield — No estimate yet for this season', $yieldTile);
        $this->assertStringNotContainsString('vs last season', $yieldTile);
        // In reading order: tiles, Needs Action ("Kailangan ng Aksyon" in Filipino), the Heat Map preview, the charts.
        $order = array_map(fn (string $marker) => strpos($html, $marker), ['data-mao-kpis', 'Needs Action', 'id="mhdMapTitle"', 'Rice Yield by Year 2020–2025']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
        // Up to four chart cards (yield, rainfall and temperature, weather impact, planted area), each only with data: one
        // recorded season is too few for the weather-impact chart (it needs three), so that card is left out.
        foreach (['data-mao-yield', 'data-mao-climate>', 'data-mao-planted'] as $card) {
            $this->assertSame(1, substr_count($html, $card), $card);
        }
        $this->assertSame(1, substr_count($html, 'data-mao-impact'));
        $this->assertSame(1, substr_count($html, '<canvas id="riceYieldTrendChart"'));

        // What the old dashboard carried is not here any more: weather cards, the forecast row, the full map and its
        // overview, the climate chart, the planting guide, the data-source pop-up, the Refresh button, the Operations link.
        foreach (['Weather Now', 'mtd-day', 'id="barangayRiskMap"', 'data-risk-overview', 'maoRainTempChart', 'data-mao-planting', 'mtdDataSources', 'data-mao-refresh', 'More MAO tools', 'mao/operations'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, $gone);
        }
    }

    public function test_only_mao_personnel_open_the_dashboard(): void
    {
        $this->get(route('mao.dashboard'))->assertRedirect(route('login'));
        foreach ([User::ROLE_FARMER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            foreach (['mao.dashboard', 'mao.dashboard.live', 'mao.operations'] as $route) {
                $this->actingAs($user)->get(route($route))->assertForbidden();
            }
        }
    }

    public function test_the_page_reads_saved_data_only_and_empty_figures_are_left_out_never_zero(): void
    {
        $this->yieldRows([]);
        $html = $this->html();

        Http::assertNothingSent();
        $this->assertStringStartsWith('Registered farmers 0', $this->tile($html, 'farmers'));   // a real count of zero
        // MAO/IT – Naicel (2026-10-07): a figure that cannot be worked out is not shown at all (no "Walang datos pa" card);
        // what the MAO can add is asked for in the bell instead (MaoMissingDataNotificationTest).
        foreach (['area', 'risk', 'plans', 'harvests', 'production'] as $key) {
            $this->assertStringNotContainsString('data-kpi="'.$key.'"', $html, $key);
        }
        // Except Expected yield, which always stays since 2026-11-30 (f22861fd): empty, never a made-up zero.
        $this->assertStringStartsWith('Expected yield — No estimate yet for this season', $this->tile($html, 'yield'));
        // No saved forecast: no map card; no yield records: no yield or weather-impact chart; no planting dates: no
        // planted-area chart. None of them leaves an empty card behind.
        foreach (['data-heat-map-preview', 'id="mhdMapTitle"', 'data-mao-yield', 'data-mao-planted', 'data-mao-survey'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, $gone);
        }
        $this->assertStringNotContainsString('Walang datos pa', $html);
        $this->assertStringNotContainsString('class="ic-no-data', $html);
    }

    // ------------------------------------------------------------ the four tiles

    public function test_registered_farmers_counts_farmer_profiles_and_opens_farmer_profiles(): void
    {
        $this->farmer();
        $this->farmer('Balibago');
        User::factory()->farmer()->create();                                   // an account without a farm profile is not a registered farmer

        $html = $this->html();

        $this->assertStringStartsWith('Registered farmers 3', $this->tile($html, 'farmers'));
        $this->assertStringContainsString('<a class="mhd-tile" href="'.route('farmer-profiles.index').'" data-kpi="farmers">', $html);
    }

    public function test_area_planted_adds_up_this_seasons_planting_plans_only(): void
    {
        $farmer = $this->farmer();
        $plan = fn (string $date, float $area) => FarmerPlantingSchedule::query()->create(['user_id' => $farmer->id, 'planting_date' => $date,
            'scheduled_harvest_date' => CarbonImmutable::parse($date)->addDays(110)->toDateString(), 'season' => 'Wet', 'farm_type' => 'Irrigated', 'barangay' => 'Prenza', 'farm_area_hectares' => $area]);
        $plan('2026-06-10', 1.5);                                              // this Wet season (May–October 2026)
        $plan('2026-10-20', 2.25);
        $plan('2026-04-20', 9.0);                                              // last Dry season
        $plan('2026-11-05', 9.0);                                              // next Dry season

        $tile = $this->tile($this->html(), 'area');

        $this->assertStringStartsWith('Area planted 3.8 ha', $tile);
        $this->assertStringContainsString('From 2 planting plans this season', $tile);
        $this->assertStringContainsString('From 2 planting plans · Wet season (May–Oct) 2026', $tile);
    }

    public function test_expected_yield_is_the_average_of_saved_estimates_beside_the_last_recorded_season(): void
    {
        // Wet 2025 (May–Oct) averages 3.50; Dry 2025–2026 (Nov–Apr) averages 4.00 and is the last season before now.
        $this->yieldRows([
            ['year' => 2025, 'month' => 6, 'yield' => 3.4, 'split' => null], ['year' => 2025, 'month' => 9, 'yield' => 3.6, 'split' => null],
            ['year' => 2025, 'month' => 12, 'yield' => 3.8, 'split' => null], ['year' => 2026, 'month' => 2, 'yield' => 4.2, 'split' => null],
            ['year' => 2026, 'month' => 7, 'yield' => 9.9, 'split' => null],    // the current season is never "last season"
        ]);
        $targetMonth = \App\Support\RiceSeason::harvestMonth(now('Asia/Manila'))->format('Y-m');
        foreach ([[$this->farmer(), 4.2], [$this->farmer('Balibago'), 4.6]] as [$farmer, $yield]) {
            Cache::put(FarmerDashboardService::predictionCacheKey($farmer->id), ['success' => true, 'yield_tons_per_hectare' => $yield, 'target_month' => $targetMonth, 'ran_at' => now()->toIso8601String()], now()->addHours(6));
        }

        $html = $this->actingAs($this->mao())->get(route('mao.dashboard'))->assertOk()->getContent();
        $tile = $this->tile($html, 'yield');

        $this->assertStringStartsWith('Expected yield 4.40 t/ha', $tile);
        $this->assertStringContainsString('+10% vs last season', $tile);
        $this->assertStringContainsString('Dry season (Nov–Apr) 2025–2026: 4.00 t/ha', $tile);
        Http::assertNothingSent();                                             // saved estimates only: no model is run
    }

    public function test_high_risk_barangays_is_the_heat_maps_this_week_count(): void
    {
        $this->storeForecasts(['Matabungkay', 'San Diego']);
        $html = $this->html();

        $tile = $this->tile($html, 'risk');
        $this->assertStringStartsWith('High-risk barangays 2 of '.count(\App\Support\LianBarangays::all()), $tile);
        $this->assertStringContainsString('Matabungkay, San Diego', $tile);
        $this->assertStringContainsString('<a class="mhd-tile" href="'.route('heat-map.index').'" data-kpi="risk">', $html);

        // The same ratings colour the preview, and the Heat Map page opens with the same count.
        $this->assertSame(1, preg_match('#<script type="application/json" data-heat-map-preview-levels>(.*?)</script>#s', $html, $m));
        $levels = json_decode($m[1], true)['levels'];
        $this->assertCount(count(\App\Support\LianBarangays::all()), $levels);
        $this->assertSame(['Matabungkay', 'San Diego'], array_keys(array_filter($levels, fn ($l) => $l === 'high')));
        $this->actingAs($this->mao())->get(route('heat-map.index'))->assertSee('2 barangays are at high risk');

        // A calm week is a real zero, not "no data".
        $this->storeForecasts();
        $this->assertStringStartsWith('High-risk barangays 0 of '.count(\App\Support\LianBarangays::all()).' None this week', $this->tile($this->html(), 'risk'));
    }

    // ------------------------------------------------------------ Kailangan ng Aksyon

    public function test_kailangan_ng_aksyon_counts_what_waits_and_links_to_the_page_that_handles_it(): void
    {
        $mao = $this->mao();
        $advisory = fn (string $status) => PlantingAdvisory::query()->create(['title' => 'A', 'content' => 'M', 'message' => 'M', 'type' => 'Planting', 'advisory_type' => 'planting',
            'severity' => 'low', 'target_scope' => 'municipality', 'status' => $status, 'valid_from' => now()->subDay(), 'valid_until' => now()->addWeek(), 'posted_by' => $mao->id]);
        $advisory('pending_review');
        $advisory('pending_review');
        $advisory('published');
        $this->mock(TyphoonSafetyService::class, fn ($mock) => $mock->shouldReceive('activeEvent')->andReturn(['key' => 'typhoon-test', 'title' => 'Typhoon Test', 'severity' => 'Signal No. 2']));
        TyphoonSafetyResponse::query()->create(['user_id' => $this->farmer()->id, 'event_key' => 'typhoon-test', 'event_title' => 'Typhoon Test', 'status' => TyphoonSafetyResponse::STATUS_NEEDS_HELP, 'note' => 'Roof damaged', 'responded_at' => now()]);
        TyphoonSafetyResponse::query()->create(['user_id' => $this->farmer('Balibago')->id, 'event_key' => 'typhoon-test', 'event_title' => 'Typhoon Test', 'status' => TyphoonSafetyResponse::STATUS_SAFE, 'responded_at' => now()]);
        TyphoonSafetyResponse::query()->create(['user_id' => $this->farmer('Kapito')->id, 'event_key' => 'an-older-typhoon', 'event_title' => 'Older', 'status' => TyphoonSafetyResponse::STATUS_NEEDS_HELP, 'responded_at' => now()]);

        $html = $this->html($mao);

        $expected = [
            'advisories' => ['2', 'Advisories to approve', route('planting-advisories.index', ['show' => 'pending'])],
            'check-ins' => ['1', '"Needs Help" check-ins', route('planting-advisories.index').'#check-ins'],
        ];
        foreach ($expected as $key => [$count, $label, $href]) {
            $this->assertSame(1, preg_match('#<li class="mhd-action[^"]*"\s+data-mao-action="'.$key.'">(.*?)</li>#s', $html, $m), $key);
            // 2026-11 Figma redesign: each row also has one grey line saying what it is (checked separately).
            $this->assertStringContainsString('<small class="mhd-action-sub">'.e(__('mao.dashboard.actions.sub.'.$key)).'</small>', $m[1], $key);
            $row = (string) preg_replace(['#<a .*?</a>#s', '#<small class="mhd-action-sub">.*?</small>#s'], '', $m[1]);
            $this->assertSame($count.' '.$label, trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($row)))), $key);
            $this->assertStringContainsString('href="'.e($href).'"', $m[1], $key);
        }
        $this->assertStringContainsString('<span class="mtd-count">3</span>', $html);
        // 2026-12-12: the open typhoon alert is shown as a status row (not counted in the total), linking to Send Alert.
        $this->assertSame(1, preg_match('#data-mao-action="typhoon-alert">(.*?)</li>#s', $html, $m));
        $this->assertStringContainsString('Typhoon Test', $m[1]);
        $this->assertStringContainsString('href="'.e(route('mao.alerts.index')).'"', $m[1]);

        // Each remaining count's page shows exactly the items it represents.
        $this->assertStringNotContainsString('data-mao-action="field-reports"', $html);
        $this->assertStringNotContainsString(route('field-reports.index'), $html);
        $checkIns = $this->actingAs($mao)->get(route('planting-advisories.index'))->assertOk();
        $checkIns->assertSee('id="check-ins"', false)->assertSee('Typhoon Test')->assertSee('Roof damaged')
            ->assertSee('<dd data-adv-needs-help>1</dd>', false);
    }

    public function test_with_nothing_waiting_the_list_shows_zeros_and_says_so(): void
    {
        $html = $this->html();

        $this->assertSame(2, preg_match_all('#<strong class="mhd-action-count">0</strong>#', $html));
        $this->assertStringContainsString('Nothing is waiting right now.', $html);
        $this->assertStringNotContainsString('class="mtd-count"', $html);
        // Outside a typhoon the check-ins section on Advisories says no check-in is open.
        $this->actingAs($this->mao())->get(route('planting-advisories.index'))->assertSee('data-adv-checkins-closed', false);
        // Farmers never see the staff check-ins section.
        $this->actingAs($this->farmer())->get(route('planting-advisories.index'))->assertDontSee('data-adv-checkins', false);
    }

    // ------------------------------------------------------------ the chart

    public function test_the_chart_is_rice_yield_by_year_2020_to_2025(): void
    {
        $rows = [];
        foreach ([2019 => 9.0, 2020 => 3.2, 2021 => 3.4, 2023 => 3.9, 2025 => 4.1, 2026 => 9.0] as $year => $yield) {
            foreach ([3, 9] as $month) {
                $rows[] = ['year' => $year, 'month' => $month, 'yield' => $yield, 'split' => null];
            }
        }
        $this->yieldRows($rows);

        $html = $this->html();

        $this->assertSame(1, preg_match('#<canvas id="riceYieldTrendChart" data-yield="([^"]+)"#', $html, $m));
        $chart = json_decode(html_entity_decode($m[1]), true);
        $this->assertSame(['2020', '2021', '2022', '2023', '2024', '2025'], $chart['labels']);
        $this->assertSame([3.2, 3.4, null, 3.9, null, 4.1], $chart['values']);          // a year without records is a gap, not zero
        $this->assertSame([2, 2, 0, 2, 0, 2], $chart['months']);
        $this->assertStringContainsString("type: 'bar'", $html);
    }

    // ------------------------------------------------------------ moved pages, sidebar, Chatbot Knowledge

    public function test_the_operations_page_and_advisory_management_open_their_replacements(): void
    {
        $mao = $this->mao();

        $this->actingAs($mao)->get(route('mao.operations', ['schedule_season' => 'Wet']))->assertRedirect(route('mao.dashboard'));
        $this->actingAs($mao)->get(route('management.advisories.index'))->assertRedirect(route('planting-advisories.index', ['show' => 'all']));
        $this->actingAs($mao)->get(route('management.advisories.index', ['run' => 'abc']))
            ->assertRedirect(route('planting-advisories.index', ['show' => 'all', 'run' => 'abc']));
        // Farmers still cannot reach either address.
        $farmer = $this->farmer();
        $this->actingAs($farmer)->get(route('mao.operations'))->assertForbidden();
        $this->actingAs($farmer)->get(route('management.advisories.index'))->assertForbidden();
    }

    public function test_the_mao_sidebar_is_the_ten_pages_in_order(): void
    {
        $html = $this->html();

        // The menu is in the page twice (side bar and phone drawer): the same seven labels each time.
        preg_match_all('#<span class="sidebar-label">([^<]+)</span>#', $html, $labels);
        $labels = array_map('html_entity_decode', $labels[1]);
        $this->assertSame(['MAO Staff Dashboard', 'Heat Map', 'Forecast', 'Advisories & Planner', 'Records & Reports', 'Farmers & Approvals', 'Rice Varieties'], array_values(array_unique($labels)));
        $this->assertSame(0, count($labels) % 7);
        $this->assertStringNotContainsString('Field Reports', $html);
        $this->assertStringNotContainsString('field-reports.index', $html);
        $nav = [implode(' | ', $labels)];

        foreach (['Chatbot Knowledge', 'Community Feed', 'Farm Calendar', 'Planting Advisories', 'More Tools'] as $gone) {
            $this->assertStringNotContainsString($gone, $nav[0], $gone);
        }
    }

    public function test_records_is_one_item_with_climate_records_and_rice_production_as_tabs(): void
    {
        $mao = $this->mao();

        foreach (['climate-records.index' => 'Climate Records', 'rice-productions.index' => 'Harvest Records'] as $route => $active) {
            $html = $this->actingAs($mao)->get(route($route))->assertOk()->getContent();
            $this->assertSame(1, preg_match('#<nav class="ic-tabs mb-4" aria-label="Records" data-records-tabs>(.*?)</nav>#s', $html, $m), $route);
            $this->assertStringContainsString('href="'.route('climate-records.index').'"', $m[1]);
            $this->assertStringContainsString('href="'.route('rice-productions.index').'"', $m[1]);
            $this->assertMatchesRegularExpression('#class="ic-tab is-active"\s+aria-current="page"\s*>'.$active.'</a>#', $m[1]);
        }
        // Other list pages have no Records tabs.
        $this->actingAs($mao)->get(route('farmer-profiles.index'))->assertDontSee('data-records-tabs', false);
    }


}
