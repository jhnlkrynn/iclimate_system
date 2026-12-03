<?php

namespace Tests\Feature\TestCaseDoc;

use App\Http\Controllers\ReportController;
use App\Models\Farm;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Section15ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function farmer(): User
    {
        return User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
    }

    private function generateReport(User $mao, string $type = 'climate_trend', array $extra = []): int
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $r = $this->actingAs($mao)->post(route('reports.generate'), array_merge(['report_type' => $type], $extra))->assertRedirect();
        $loc = (string) $r->headers->get('Location');
        if (preg_match('/\/(\d+)(?:\?|$)/', $loc, $m)) {
            return (int) $m[1];
        }

        return (int) (Report::latest('id')->value('id') ?? 1);
    }

    public function test_TC_RPT_001(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $mao = $this->mao();
        foreach (array_keys(ReportController::REPORT_TYPES) as $type) {
            $r = $this->actingAs($mao)->post(route('reports.generate'), ['report_type' => $type])->assertRedirect();
            $this->actingAs($mao)->get((string) $r->headers->get('Location'))->assertOk();
        }
    }

    public function test_TC_RPT_002(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->actingAs($this->mao())->from(route('reports.index'))->post(route('reports.generate'), ['report_type' => ''])
            ->assertSessionHasErrors('report_type');
    }

    public function test_TC_RPT_003(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->actingAs($this->mao())->from(route('reports.index'))->post(route('reports.generate'), ['report_type' => 'salary'])
            ->assertSessionHasErrors('report_type');
    }

    public function test_TC_RPT_004(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend', ['date_from' => '2026-01-01', 'date_to' => '2026-06-30']);
        $this->actingAs($mao)->get(route('reports.show', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_005(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->actingAs($this->mao())->from(route('reports.index'))->post(route('reports.generate'), [
            'report_type' => 'climate',
            'date_from' => '2026-06-30',
            'date_to' => '2026-01-01',
        ])->assertSessionHasErrors('date_to');
    }

    public function test_TC_RPT_006(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->actingAs($this->mao())->from(route('reports.index'))->post(route('reports.generate'), [
            'report_type' => 'rice_production',
            'year' => 1899,
        ])->assertSessionHasErrors('year');
    }

    public function test_TC_RPT_007(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'seasonal_production', ['barangay' => 'Matabungkay']);
        $this->actingAs($mao)->get(route('reports.show', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_008(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend', ['date_from' => '1999-01-01', 'date_to' => '1999-01-02']);
        $this->actingAs($mao)->get(route('reports.show', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_009(): void
    {
        $mao = $this->mao();
        for ($i = 0; $i < 55; $i++) {
            Farm::create(['user_id' => $this->farmer()->id, 'farm_name' => "Farm {$i}", 'barangay' => 'Balibago', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.0]);
        }
        $id = $this->generateReport($mao, 'seasonal_production');
        $this->actingAs($mao)->get(route('reports.show', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_010(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend');
        $this->actingAs($mao)->get(route('reports.print', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_011(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend');
        $this->actingAs($mao)->get(route('reports.export.pdf', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_012(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend');
        $this->actingAs($mao)->get(route('reports.export.xlsx', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_013(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend');
        $this->actingAs($mao)->get(route('reports.export', ['report' => $id]))->assertOk();
    }

    public function test_TC_RPT_015(): void
    {
        $mao = $this->mao();
        $id = $this->generateReport($mao, 'climate_trend');
        $this->actingAs($mao)->post(route('reports.publish', $id))->assertRedirect();
    }

    public function test_TC_RPT_016(): void
    {
        $mao = $this->mao();
        $this->farmer();
        $id = $this->generateReport($mao, 'seasonal_production');
        $rReg = $this->actingAs($mao)->get(route('reports.export', ['report' => $id]))->assertOk();
        $this->assertStringNotContainsString('$2y$', $rReg->streamedContent());
    }

    public function test_TC_RPT_017(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->get(route('farmer.reports.index'))->assertOk();
        $this->actingAs($farmer)->get(route('farmer.reports.pdf'))->assertOk();
    }

    public function test_TC_RPT_018(): void
    {
        $this->actingAs($this->farmer())->get(route('reports.index'))->assertForbidden();
    }

    public function test_TC_RPT_020(): void
    {
        // Current design: harvest training export removed; route redirects to mao.dashboard
        $this->actingAs($this->mao())->get(route('analysis.harvest-training.export'))->assertRedirect(route('mao.dashboard'));
    }
}
