<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\AssociationChairmanAssignment;
use App\Models\AssociationChairmanInvitation;
use App\Models\AssociationReportingPeriod;
use App\Models\AssociationYieldReport;
use App\Models\FarmerOrganization;
use App\Models\FarmerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Section12bChairmanReportingTest extends TestCase
{
    use RefreshDatabase;

    private function maoHead(): User
    {
        return User::factory()->maoHead()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function scopedMao(string $barangay = 'Balibago'): User
    {
        $head = $this->maoHead();
        $email = 'scoped'.uniqid().'@test.local';
        $this->actingAs($head)->post(route('mao.personnel.store'), [
            'name' => 'Scoped MAO',
            'email' => $email,
            'position' => 'Technician',
            'station_type' => User::STATION_TYPES[1] ?? User::STATION_TYPES[0],
            'barangays' => [$barangay],
        ])->assertRedirect();
        $u = User::where('email', $email)->firstOrFail();
        $u->forceFill(['privacy_agreed_at' => now(), 'must_change_password' => false])->save();

        return $u;
    }

    private function chairmanSetup(string $barangay = 'Balibago'): array
    {
        $mao = $this->maoHead();
        $chairman = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => $barangay, 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $chairman->id, 'full_name' => $chairman->name, 'barangay' => $barangay]);
        $org = FarmerOrganization::create(['name' => 'Assoc '.$barangay.' '.uniqid(), 'barangay' => $barangay, 'farm_type' => 'Irrigated']);
        AssociationChairmanAssignment::create(['farmer_organization_id' => $org->id, 'user_id' => $chairman->id, 'assigned_by' => $mao->id, 'status' => 'active', 'activated_at' => now()]);
        $period = AssociationReportingPeriod::create(['period_key' => '2026-wet-'.uniqid(), 'label' => 'Wet Season 2026', 'reporting_year' => 2026, 'due_at' => now()->addWeek()]);

        return [$mao, $chairman, $org, $period];
    }

    public function test_TC_ASC_001(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->post(route('mao.association-reports.periods.store'), [
            'period_key' => '2026-wet',
            'label' => 'Wet Season 2026',
            'reporting_year' => 2026,
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('association_reporting_periods', ['period_key' => '2026-wet']);
    }

    public function test_TC_ASC_002(): void
    {
        $mao = $this->maoHead();
        $data = ['period_key' => '2026-wet', 'label' => 'Wet Season 2026', 'reporting_year' => 2026, 'due_at' => now()->addWeek()->toDateTimeString()];
        $this->actingAs($mao)->post(route('mao.association-reports.periods.store'), $data)->assertRedirect();
        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.periods.store'), $data)->assertSessionHasErrors('period_key');
    }

    public function test_TC_ASC_003(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.periods.store'), [
            'period_key' => '2026-wet',
            'label' => 'Wet Season 2026',
            'reporting_year' => 2026,
            'due_at' => '',
        ])->assertSessionHasErrors('due_at');
    }

    public function test_TC_ASC_004(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.periods.store'), [
            'period_key' => '1999-wet',
            'label' => 'Old',
            'reporting_year' => 1999,
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertSessionHasErrors('reporting_year');
        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.periods.store'), [
            'period_key' => '2201-wet',
            'label' => 'Future',
            'reporting_year' => 2201,
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertSessionHasErrors('reporting_year');
    }

    public function test_TC_ASC_005(): void
    {
        $mao = $this->maoHead();
        $org = FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $this->actingAs($mao)->post(route('mao.association-reports.associations.invite', $org), [
            'name' => 'Juan Chairman',
            'email' => 'newchair@test.local',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'newchair@test.local']);
        $this->assertDatabaseCount('association_chairman_invitations', 1);
    }

    public function test_TC_ASC_006(): void
    {
        $mao = $this->maoHead();
        $existing = User::factory()->farmer()->create(['email' => 'taken@test.local']);
        $org = FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.associations.invite', $org), [
            'name' => 'Dup Chair',
            'email' => $existing->email,
        ])->assertSessionHasErrors('email');
    }

    public function test_TC_ASC_007(): void
    {
        $mao = $this->maoHead();
        $org = FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $user = User::factory()->farmer()->create(['email' => 'invitee@test.local', 'status' => User::STATUS_PENDING, 'barangay' => 'Balibago']);
        $assign = AssociationChairmanAssignment::create(['farmer_organization_id' => $org->id, 'user_id' => $user->id, 'assigned_by' => $mao->id, 'status' => 'pending']);
        AssociationChairmanInvitation::create([
            'association_chairman_assignment_id' => $assign->id,
            'token_hash' => hash('sha256', 'plain-token-123'),
            'expires_at' => now()->addDays(7),
            'invited_by' => $mao->id,
        ]);
        $this->post('/association-chairman/invitations/plain-token-123', [
            'password' => 'StrongPass2026!',
            'password_confirmation' => 'StrongPass2026!',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'invitee@test.local', 'status' => User::STATUS_PENDING]);
    }

    public function test_TC_ASC_008(): void
    {
        $mao = $this->maoHead();
        $org = FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $user = User::factory()->farmer()->create(['email' => 'shortpw@test.local', 'status' => User::STATUS_PENDING, 'barangay' => 'Balibago']);
        $assign = AssociationChairmanAssignment::create(['farmer_organization_id' => $org->id, 'user_id' => $user->id, 'assigned_by' => $mao->id, 'status' => 'pending']);
        AssociationChairmanInvitation::create([
            'association_chairman_assignment_id' => $assign->id,
            'token_hash' => hash('sha256', 'short-token'),
            'expires_at' => now()->addDays(7),
            'invited_by' => $mao->id,
        ]);
        $this->from('/association-chairman/invitations/short-token')->post('/association-chairman/invitations/short-token', [
            'password' => 'ShortPass1!',
            'password_confirmation' => 'ShortPass1!',
        ])->assertSessionHasErrors('password');
    }

    public function test_TC_ASC_009(): void
    {
        $r = $this->get('/association-chairman/invitations/invalid-tampered-token');
        $this->assertTrue(in_array($r->getStatusCode(), [200, 404, 410], true));
    }

    public function test_TC_ASC_010(): void
    {
        $mao = $this->maoHead();
        $org = FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        $sameBrgy = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        $otherBrgy = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now()]);

        $this->actingAs($mao)->from(route('mao.association-reports.index'))->post(route('mao.association-reports.associations.assign', $org), [
            'user_id' => $otherBrgy->id,
        ])->assertSessionHasErrors();

        $this->actingAs($mao)->post(route('mao.association-reports.associations.assign', $org), [
            'user_id' => $sameBrgy->id,
        ])->assertRedirect();
        $this->actingAs($sameBrgy)->get(route('association-chairman.dashboard'))->assertOk();
    }

    public function test_TC_ASC_011(): void
    {
        [, $chairman, , ] = $this->chairmanSetup();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $payload = ['period_key' => 'x', 'label' => 'X', 'reporting_year' => 2026, 'due_at' => now()->addWeek()->toDateTimeString()];
        $this->actingAs($farmer)->post(route('mao.association-reports.periods.store'), $payload)->assertForbidden();
        $this->actingAs($chairman)->post(route('mao.association-reports.periods.store'), $payload)->assertForbidden();
    }

    public function test_TC_ASC_012(): void
    {
        $scoped = $this->scopedMao('Balibago');
        $cumbaOrg = FarmerOrganization::create(['name' => 'Cumba Assoc', 'barangay' => 'Cumba', 'farm_type' => 'Rainfed']);
        $cumbaFarmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now()]);
        $this->actingAs($scoped)->post(route('mao.association-reports.associations.assign', $cumbaOrg), [
            'user_id' => $cumbaFarmer->id,
        ])->assertForbidden();
    }

    public function test_TC_AYR_001(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->get(route('association-chairman.dashboard'))->assertOk()->assertSee($period->label);
    }

    public function test_TC_AYR_002(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'draft',
            'remarks' => 'Partial draft',
        ])->assertRedirect();
        $this->assertDatabaseHas('association_yield_reports', ['reporting_period_id' => $period->id, 'status' => 'draft']);
    }

    public function test_TC_AYR_003(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'planting_date' => '2026-06-01',
            'harvest_date' => '2026-09-25',
            'variety_planted' => 'NSIC Rc 222',
            'irrigation_type' => 'Irrigated',
            'area_harvested_hectares' => 10,
            'production_tons' => 45,
            'farmers_covered' => 5,
        ])->assertRedirect();
        $this->assertDatabaseHas('association_yield_reports', ['reporting_period_id' => $period->id, 'status' => 'submitted']);
    }

    public function test_TC_AYR_004(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'planting_date' => '2026-09-01',
            'harvest_date' => '2026-08-01',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
        ])->assertSessionHasErrors('harvest_date');
    }

    public function test_TC_AYR_005(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 0,
            'production_tons' => 10,
        ])->assertSessionHasErrors('area_harvested_hectares');
    }

    public function test_TC_AYR_006(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => -5,
        ])->assertSessionHasErrors('production_tons');
    }

    public function test_TC_AYR_007(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'irrigation_type' => 'Upland',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
        ])->assertSessionHasErrors('irrigation_type');
    }

    public function test_TC_AYR_008(): void
    {
        Storage::fake('local');
        [, $chairman, , $period] = $this->chairmanSetup();
        $pdf = UploadedFile::fake()->create('supporting.pdf', 1024, 'application/pdf');
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
            'supporting_document' => $pdf,
        ])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($chairman)->get(route('association-reports.document', $report))->assertOk();
    }

    public function test_TC_AYR_009(): void
    {
        Storage::fake('local');
        [, $chairman, , $period] = $this->chairmanSetup();
        $big = UploadedFile::fake()->create('huge.pdf', 12288, 'application/pdf');
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
            'supporting_document' => $big,
        ])->assertSessionHasErrors('supporting_document');
    }

    public function test_TC_AYR_010(): void
    {
        Storage::fake('local');
        [, $chairman, , $period] = $this->chairmanSetup();
        $bad = UploadedFile::fake()->create('report.docx', 100);
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
            'supporting_document' => $bad,
        ])->assertSessionHasErrors('supporting_document');
    }

    public function test_TC_AYR_011(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->from(route('association-chairman.reports.create', $period))->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
            'remarks' => str_repeat('R', 5001),
        ])->assertSessionHasErrors('remarks');
    }

    public function test_TC_AYR_012(): void
    {
        Storage::fake('local');
        [, $chairman, , $period] = $this->chairmanSetup();
        $pdf = UploadedFile::fake()->create('supporting.pdf', 100, 'application/pdf');
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
            'supporting_document' => $pdf,
        ])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();

        [, $otherChairman] = $this->chairmanSetup('Cumba');
        $this->actingAs($otherChairman)->get(route('association-reports.document', $report))->assertForbidden();
    }

    public function test_TC_AYR_013(): void
    {
        [$mao, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 2,
            'production_tons' => 8,
            'remarks' => 'First try',
        ])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($mao)->post(route('mao.association-reports.reports.review', $report), [
            'action' => 'needs_revision',
            'notes' => 'Fix area',
        ])->assertRedirect();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 4,
            'production_tons' => 8,
            'remarks' => 'Resubmitted',
        ])->assertRedirect();
        $this->assertSame('submitted', $report->fresh()->status);
    }

    public function test_TC_AYR_014(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get('/association-chairman')->assertForbidden();
    }

    public function test_TC_AYR_015(): void
    {
        [, , , $period] = $this->chairmanSetup();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
        ])->assertForbidden();
    }

    public function test_TC_AYR_016(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->get('/association-chairman')->assertForbidden();
    }

    public function test_TC_AYR_017(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 5,
            'production_tons' => 20,
        ])->assertRedirect();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), [
            'action' => 'submit',
            'area_harvested_hectares' => 6,
            'production_tons' => 24,
        ])->assertForbidden();
    }

    public function test_TC_ARV_001(): void
    {
        [$mao, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), ['action' => 'submit', 'area_harvested_hectares' => 5, 'production_tons' => 20])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($mao)->post(route('mao.association-reports.reports.review', $report), ['action' => 'under_review'])->assertRedirect();
        $this->assertSame('under_review', $report->fresh()->status);
    }

    public function test_TC_ARV_002(): void
    {
        [$mao, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), ['action' => 'submit', 'area_harvested_hectares' => 5, 'production_tons' => 20])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($mao)->post(route('mao.association-reports.reports.review', $report), ['action' => 'accept', 'notes' => 'Verified'])->assertRedirect();
        $this->assertSame('accepted', $report->fresh()->status);
    }

    public function test_TC_ARV_003(): void
    {
        [$mao, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), ['action' => 'submit', 'area_harvested_hectares' => 5, 'production_tons' => 20])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($mao)->post(route('mao.association-reports.reports.review', $report), ['action' => 'needs_revision', 'notes' => 'Please verify hectares'])->assertRedirect();
        $this->assertSame('needs_revision', $report->fresh()->status);
    }

    public function test_TC_ARV_004(): void
    {
        [$mao, $chairman, , $period] = $this->chairmanSetup();
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), ['action' => 'submit', 'area_harvested_hectares' => 5, 'production_tons' => 20])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();
        $this->actingAs($mao)->from(route('mao.association-reports.reports.show', $report))->post(route('mao.association-reports.reports.review', $report), ['action' => 'delete'])->assertSessionHasErrors('action');
    }

    public function test_TC_ARV_005(): void
    {
        [$mao, $chairman, $org, $period] = $this->chairmanSetup();
        $report = AssociationYieldReport::create(['reporting_period_id' => $period->id, 'farmer_organization_id' => $org->id, 'chairman_user_id' => $chairman->id, 'status' => 'draft']);
        $this->actingAs($mao)->post(route('mao.association-reports.reports.remind', $report))->assertRedirect();
    }

    public function test_TC_ARV_006(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('mao.association-reports.index'))->assertForbidden();
    }

    public function test_TC_ARV_007(): void
    {
        [, $chairman, , $period] = $this->chairmanSetup('Cumba');
        $this->actingAs($chairman)->post(route('association-chairman.reports.store', $period), ['action' => 'submit', 'area_harvested_hectares' => 5, 'production_tons' => 20])->assertRedirect();
        $report = AssociationYieldReport::firstOrFail();

        $scoped = $this->scopedMao('Balibago');
        $this->actingAs($scoped)->post(route('mao.association-reports.reports.review', $report), ['action' => 'accept', 'notes' => 'Ok'])->assertForbidden();
    }
}
