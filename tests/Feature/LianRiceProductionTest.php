<?php

namespace Tests\Feature;

use App\Models\RiceProduction;
use App\Models\User;
use App\Services\Analytics\LianRiceProduction;
use App\Support\LianBarangays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** MAO dashboard > Rice Production by Season: Lian-wide tons only, a season without a total is a gap. */
class LianRiceProductionTest extends TestCase
{
    use RefreshDatabase;

    private const SUMMARY = 'Official MAO planting summary 2020-2025; no special remark.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00:00', 'Asia/Manila'));   // Dry season 2026–2027 has started
        Http::fake(['*' => Http::response([], 500)]);
    }

    private function row(string $barangay, string $season, int $year, ?float $tons, ?string $remarks = self::SUMMARY, float $area = 10): void
    {
        RiceProduction::query()->create(['barangay' => $barangay, 'season' => $season, 'year' => $year, 'irrigation_type' => 'Irrigated', 'area_hectares' => $area,
            'total_production' => $tons, 'yield_per_hectare' => 4, 'production_month' => $year.($season === 'Wet' ? '-05-01' : '-10-01'), 'remarks' => $remarks]);
    }

    /** @return array<string, ?float> */
    private function tons(): array
    {
        return collect(app(LianRiceProduction::class)->bySeason()['seasons'] ?? [])->mapWithKeys(fn (array $s): array => [$s['season'].' '.$s['year'] => $s['tons']])->all();
    }

    public function test_the_parts_of_a_municipal_total_are_added_back_and_missing_seasons_are_gaps(): void
    {
        $this->row('Prenza', 'Wet', 2024, 100.25);
        $this->row('Balibago', 'Wet', 2024, 50.50);
        $this->row('Prenza', 'Wet', 2025, 80);

        $this->assertSame(['Wet 2024' => 150.75, 'Dry 2024' => null, 'Wet 2025' => 80.0, 'Dry 2025' => null, 'Wet 2026' => null], $this->tons());
    }

    public function test_entries_beside_a_municipal_total_are_not_added_twice_and_demo_rows_never_count(): void
    {
        $this->row('Prenza', 'Wet', 2025, 100);
        $this->row('Kapito', 'Wet', 2025, 40, null);
        $this->row('Luyahan', 'Wet', 2025, 999, '[demo_seed] Aggregated from demo farmer schedules.');

        $this->assertSame(100.0, $this->tons()['Wet 2025']);
    }

    public function test_a_few_barangays_are_not_a_lian_total_but_all_of_them_are(): void
    {
        $this->row('Prenza', 'Wet', 2025, 100);
        foreach (array_slice(LianBarangays::all(), 0, -1) as $barangay) {
            $this->row($barangay, 'Wet', 2026, 10, 'Barangay harvest report');
        }
        $this->assertNull($this->tons()['Wet 2026']);

        $this->row(LianBarangays::all()[count(LianBarangays::all()) - 1], 'Wet', 2026, 10, 'Barangay harvest report');
        $this->assertSame(10.0 * count(LianBarangays::all()), $this->tons()['Wet 2026']);
    }

    public function test_the_mao_dashboard_shows_the_graph_with_its_totals_in_both_languages_and_hides_it_without_data(): void
    {
        $mao = User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);
        $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk()->assertDontSee('data-mao-production', false);

        $this->row('Prenza', 'Wet', 2025, 1234.5);
        Cache::flush();
        $html = $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk()
            ->assertSee('Rice Production by Season')->assertSee('Lian-wide season totals')
            ->assertSee('No Lian-wide total on file: Dry (Nov–Apr) 2025–2026, Wet (May–Oct) 2026.')->getContent();
        preg_match('/id="maoProductionChart" data-chart="([^"]*)"/', $html, $m);
        $this->assertSame([1234.5, null, null], array_column(json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['seasons'], 'tons'));
        $this->assertStringContainsString('Production (tons)', $html);

        $this->assertSame(array_keys(trans('mao.dashboard.charts.production', [], 'en')), array_keys(trans('mao.dashboard.charts.production', [], 'fil')));
    }
}
