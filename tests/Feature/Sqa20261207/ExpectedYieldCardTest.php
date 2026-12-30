<?php

namespace Tests\Feature\Sqa20261207;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Analytics\FarmerDashboardService;
use App\Services\Prediction\YieldBaselineEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TC-FDB-009 (2026-12-07): the Rice Farmer dashboard has an "Expected yield" card with the farm's own stored estimate
 * from the Yield Prediction page, not the monthly "Yield outlook".
 */
class ExpectedYieldCardTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Farm} */
    private function farmer(): array
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid sa Ilog', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 1.50, 'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return [$farmer, $farm];
    }

    /** A finished request as the Yield Prediction page stores it (the labelled baseline: shown while no model passes). */
    private function stored(User $farmer, Farm $farm, float $tHa, string $status = YieldPredictionRequest::DONE): YieldPredictionRequest
    {
        return YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => YieldPredictionRequest::SCOPE_FARM, 'barangay' => $farm->barangay,
            'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => 1.50, 'target_month' => '2027-03-01', 'status' => $status,
            'predicted_yield' => $status === YieldPredictionRequest::DONE ? $tHa : null,
            'total_tons' => $status === YieldPredictionRequest::DONE ? round($tHa * 1.5, 2) : null,
            'details' => ['method' => YieldBaselineEstimate::METHOD, 'low' => 3.10, 'high' => 4.40, 'prediction_source' => 'baseline'],
            'completed_at' => now(),
        ]);
    }

    private function card(string $html, string $key): ?string
    {
        return preg_match('/<button[^>]*data-fh-kpi="'.preg_quote($key, '/').'".*?<\/button>/s', $html, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[0]))) : null;
    }

    public function test_dashboard_shows_the_farms_stored_estimate_instead_of_the_monthly_outlook(): void
    {
        [$farmer, $farm] = $this->farmer();
        $this->stored($farmer, $farm, 3.78);

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();

        $card = $this->card($html, 'stored-yield');
        $this->assertNotNull($card, 'Expected yield card is missing');
        $this->assertStringContainsString('Expected yield', $card);
        $this->assertStringContainsString('3.78 t/ha', $card);
        $this->assertStringContainsString('Bukid sa Ilog', $card);
        $this->assertStringContainsString('Dry season', $card);
        $this->assertNull($this->card($html, 'yield-outlook'), 'the monthly Yield outlook must not replace the stored estimate');
    }

    public function test_another_farms_estimate_and_failed_runs_are_never_shown(): void
    {
        [$farmer, $farm] = $this->farmer();
        $other = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Ibang Bukid', 'barangay' => 'Kapito', 'farm_type' => 'Rainfed',
            'farm_size_hectares' => 0.5, 'is_primary' => false, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        $this->stored($farmer, $other, 2.91);
        $this->stored($farmer, $farm, 0, YieldPredictionRequest::FAILED);

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();

        $this->assertNull($this->card($html, 'stored-yield'));
        $this->assertStringNotContainsString('2.91', $html);
    }

    public function test_a_finished_estimate_appears_on_the_dashboard_without_waiting_for_the_cache(): void
    {
        [$farmer, $farm] = $this->farmer();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk();          // caches the page without a card

        $request = YieldPredictionRequest::create([
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => YieldPredictionRequest::SCOPE_FARM, 'barangay' => 'Balibago',
            'season' => 'Dry', 'farm_type' => 'Irrigated', 'area_hectares' => 1.50, 'target_month' => '2027-03-01', 'status' => YieldPredictionRequest::QUEUED,
        ]);
        RunYieldPredictionRequest::dispatchSync($request->id);                              // the real job (baseline while no model passes)
        $request->refresh();
        $this->assertSame(YieldPredictionRequest::DONE, $request->status);

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString(number_format((float) $request->predicted_yield, 2).' t/ha', (string) $this->card($html, 'stored-yield'));
    }

    /** @param  array<string, mixed>  $extra */
    private function savedModelEstimate(User $farmer, Farm $farm, string $season, string $month, float $tHa, array $extra = []): YieldPredictionRequest
    {
        return YieldPredictionRequest::create($extra + [
            'user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => YieldPredictionRequest::SCOPE_FARM, 'barangay' => $farm->barangay,
            'season' => $season, 'farm_type' => 'Irrigated', 'area_hectares' => 1.50, 'target_month' => $month, 'status' => YieldPredictionRequest::DONE,
            'predicted_yield' => $tHa, 'total_tons' => round($tHa * 1.5, 2), 'details' => ['low' => 3.34, 'high' => 4.62], 'completed_at' => now(),
        ]);
    }

    /** The background estimate Home keeps for the farm, made again as the weather changes. */
    private function backgroundEstimate(User $farmer, Farm $farm, float $tHa): void
    {
        Cache::put(FarmerDashboardService::predictionCacheKey($farmer->id, $farm->id), ['success' => true, 'yield_tons_per_hectare' => $tHa,
            'target_month' => '2027-03', 'farm_type' => 'Irrigated', 'ran_at' => now()->toIso8601String()], now()->addHour());
    }

    /** 2026-12-30: the page said 4.24 t/ha in one place and 4.23 in another for the same harvest. */
    public function test_every_figure_on_the_dashboard_uses_the_saved_estimate_of_this_season(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        config(['prediction.rice_yield.gate' => 'label']);                                                                // as on the live site
        [$farmer, $farm] = $this->farmer();
        $this->backgroundEstimate($farmer, $farm, 4.23);
        $this->savedModelEstimate($farmer, $farm, 'Dry', '2027-03-01', 4.34);
        $this->savedModelEstimate($farmer, $farm, 'Wet', '2027-09-01', 4.64, ['completed_at' => now()->addMinute()]);   // a coming season, saved later

        $html = $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('4.34 t/ha', (string) $this->card($html, 'stored-yield'));
        $this->assertStringContainsString('4.34 t/ha × 1.5 ha', (string) $this->card($html, 'expected'));
        $this->assertStringNotContainsString('4.23', $html);
        $this->assertStringNotContainsString('4.64', $html);
        $this->assertSame(4.34, app(FarmerDashboardService::class)->seasonEstimate($farmer, $farm)['yield']);
    }

    public function test_the_background_estimate_stays_when_the_saved_one_is_for_another_season_or_farm_type(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        config(['prediction.rice_yield.gate' => 'label']);                                                                // as on the live site
        [$farmer, $farm] = $this->farmer();
        $this->backgroundEstimate($farmer, $farm, 4.23);
        $this->savedModelEstimate($farmer, $farm, 'Wet', '2027-09-01', 4.64);
        $this->savedModelEstimate($farmer, $farm, 'Dry', '2026-03-01', 3.90);                                          // last year's dry season
        $home = app(FarmerDashboardService::class);
        $this->assertSame(4.23, $home->seasonEstimate($farmer, $farm)['yield']);

        $this->savedModelEstimate($farmer, $farm, 'Dry', '2027-03-01', 4.10, ['farm_type' => 'Rainfed']);
        $this->assertSame(4.23, $home->seasonEstimate($farmer, $farm)['yield']);
    }
}
