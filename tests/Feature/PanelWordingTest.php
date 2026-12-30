<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\User;
use App\Support\RiceSeason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/** Panel revisions: season labels name their months, farm size inputs explain a hectare, no "stored records". */
class PanelWordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_season_labels_use_the_months_of_the_rice_season_calendar(): void
    {
        $this->assertSame(['May–Oct', 'Nov–Apr'], [RiceSeason::months('Wet', 'en'), RiceSeason::months('Dry', 'en')]);
        $this->assertSame('Tag-araw (Nob–Abr) 2025–2026', RiceSeason::label('Dry', 2025, 'fil'));

        foreach (['en', 'fil'] as $locale) {
            foreach (['Wet' => 'wet', 'Dry' => 'dry'] as $season => $key) {
                foreach (["mao.dashboard.season.$key", "mao.dashboard.filter.$key", "yield_request.$key", "yield_request.season_short_$key", "yield_request.calculator.season_$key", "weather_analysis.$key",
                    "farmer.my_farm_page.season_names.$key", "farmer.calendar_page.season_words.$key", "farmer.home.harvest.season.$key", 'rice_varieties.seasons.'.($key === 'wet' ? 'ws' : 'ds')] as $line) {
                    if (! Lang::has($line, $locale, false)) {
                        $this->fail("$locale $line is missing");
                    }
                    $this->assertStringContainsString(RiceSeason::months($season, $locale), __($line, [], $locale), "$locale $line");
                }
            }
        }
    }

    public function test_every_farm_size_input_has_the_hectare_hint_in_the_users_language(): void
    {
        foreach (['farms/form', 'farmer/complete-profile', 'analysis/yield', 'farm-boundaries/edit', 'planting-schedules/_form', 'farmer-records/_activity',
            'profile/partials/update-profile-information-form', 'crud/form', 'mao/barangays'] as $view) {
            $this->assertStringContainsString('<x-hectare-hint', file_get_contents(resource_path("views/$view.blade.php")), $view);
        }
        foreach (['en' => '1 hectare = 10,000 square meters', 'fil' => '1 ektarya = 10,000 metro kuwadrado'] as $locale => $text) {
            $farmer = User::factory()->farmer()->create(['status' => User::STATUS_ACTIVE, 'preferred_language' => $locale]);
            $this->actingAs($farmer)->get(route('profile.edit'))->assertOk()->assertSee($text);
        }
        // The MAO's Yield Forecast page: its one farm size box is the calculator's.
        app()->setLocale('en');   // the Filipino request above ran in this same process
        $this->actingAs(User::factory()->maoHead()->create())->get(route('analysis.forecast'))->assertOk()
            ->assertSee('aria-describedby="ycAreaHint"', false)->assertSee('1 hectare = 10,000 square meters');
    }

    public function test_the_barangay_edit_form_keeps_the_saved_rice_area_beside_the_hint(): void
    {
        \App\Models\BarangayProfile::query()->updateOrCreate(['barangay' => 'Prenza'], ['farm_area_hectares' => 43.21]);

        // An empty box here would erase the saved area on the next Save.
        $html = $this->actingAs(User::factory()->maoHead()->create())->get(route('mao.barangays.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="farm_area_hectares"[^<>]*value="43\.21"><span[^>]*data-hectare-hint/', $html);
    }

    public function test_the_yield_outlook_tile_shows_the_expected_and_usual_yield_not_a_percentage(): void
    {
        $data = ['f' => ['kpis' => [['key' => 'farm', 'icon' => 'yield', 'label' => 'Farm size', 'value' => '1.5', 'unit' => 'ha', 'note' => null]],
            'harvest' => ['state' => 'ok', 'yield' => 4.1, 'usual' => 4.02]]];

        foreach (['en' => 'Usual: 4.02 t/ha', 'fil' => 'Karaniwan: 4.02 t/ha'] as $locale => $usual) {
            app()->setLocale($locale);
            $html = view('dashboards.farmer.kpis', $data)->render();
            $tile = strip_tags(substr($html, (int) strpos($html, 'data-fh-kpi="yield-outlook"')));
            $this->assertMatchesRegularExpression('#4\.10\s*t/ha#', $tile);
            $this->assertStringContainsString($usual, $tile);
            $this->assertStringNotContainsString('%', $tile);
        }
    }

    public function test_no_page_says_stored_records(): void
    {
        foreach (['resources/js/chart-explainer.js', 'lang/en/js.php', 'lang/fil/js.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/stored (climate |yield )?records|nakaimbak/i', file_get_contents(base_path($file)), $file);
        }
    }
}
