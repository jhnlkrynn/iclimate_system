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
        // SQA 2026-12-04 (TC-RPT-010): header, date and the MAO logo.
        $this->actingAs($mao)->get(route('reports.print', ['report' => $id]))->assertOk()
            ->assertSee('images/mao-lian-seal.png', false)->assertSee('Municipal Agriculture Office')->assertSee('Generated');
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
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'contact_number' => '09171234567', 'privacy_agreed_at' => now()]);
        \App\Models\FarmerProfile::create(['user_id' => $f->id, 'full_name' => $f->name, 'barangay' => 'Balibago', 'contact_number' => '09171234567', 'rsbsa_number' => '01-234-567890']);
        $id = $this->generateReport($staff, 'seasonal_production');
        $csv = $this->actingAs($staff)->get(route('reports.export', ['report' => $id]))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('$2y$', $csv);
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
        // SQA 2026-12-05: the export is back; MAO clicks Export on Harvest Training and a CSV downloads.
        $mao = $this->mao();
        $this->actingAs($mao)->get(route('analysis.harvest-training'))->assertOk()->assertSee(route('analysis.harvest-training.export'), false);
        $response = $this->actingAs($mao)->get(route('analysis.harvest-training.export'))->assertOk()->assertDownload();
        $this->assertStringStartsWith('farm_hash,barangay,farm_type,season', $response->streamedContent());
    }

    public function test_TC_RPT_021(): void
    {
        $head = User::factory()->maoHead()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'contact_number' => '09171234567', 'privacy_agreed_at' => now()]);
        \App\Models\FarmerProfile::create(['user_id' => $f->id, 'full_name' => $f->name, 'barangay' => 'Balibago', 'contact_number' => '09171234567', 'rsbsa_number' => '01-234-567890']);
        $id = $this->generateReport($head, 'seasonal_production');
        $csv = $this->actingAs($head)->get(route('reports.export', ['report' => $id]))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('$2y$', $csv);
    }
}
