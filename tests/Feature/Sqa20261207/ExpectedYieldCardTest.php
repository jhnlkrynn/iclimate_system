<?php

namespace Tests\Feature\Sqa20261207;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\YieldBaselineEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'farm_size_hectares' => 1.50, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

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
}
