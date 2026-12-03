<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\MaoActivityLog;
use App\Models\ClimateRecord;
use App\Models\FarmerProfile;
use App\Models\MaoActivity;
use App\Models\RiceVariety;
use App\Models\User;
use App\Services\Accounts\AccountRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Section14MaoAdminTest extends TestCase
{
    use RefreshDatabase;

    private function maoHead(): User
    {
        return User::factory()->maoPersonnel()->create([
            'status' => User::STATUS_ACTIVE,
            'is_mao_head' => true,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
    }

    private function scopedMao(User $head): User
    {
        $this->actingAs($head)->post(route('mao.personnel.store'), [
            'name' => 'Scoped MAO',
            'email' => 'scopedmao' . uniqid() . '@test.local',
            'position' => 'Technician',
            'station_type' => User::STATION_TYPES[1] ?? User::STATION_TYPES[0],
            'barangays' => ['Balibago'],
        ])->assertRedirect();

        $u = User::where('name', 'Scoped MAO')->latest('id')->firstOrFail();
        $u->forceFill(['privacy_agreed_at' => now(), 'must_change_password' => false])->save();

        return $u;
    }

    private function pendingFarmer(string $barangay = 'Balibago'): User
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_PENDING, 'barangay' => $barangay]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => $barangay]);

        return $u;
    }

    public function test_TC_MDB_001(): void
    {
        $this->actingAs($this->maoHead())->get(route('mao.dashboard'))->assertOk();
    }

    public function test_TC_MDB_002(): void
    {
        $mao = $this->maoHead();
        $this->pendingFarmer('Balibago');
        $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk();
    }

    public function test_TC_MDB_003(): void
    {
        $mao = $this->maoHead();
        $this->pendingFarmer('Balibago');
        $this->actingAs($mao)->get(route('mao.dashboard'))->assertOk();
    }

    public function test_TC_MDB_004(): void
    {
        $this->actingAs($this->maoHead())->get(route('mao.dashboard'))->assertOk();
    }

    public function test_TC_MDB_005(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($this->maoHead())->get(route('mao.dashboard'))->assertOk();
    }

    public function test_TC_MDB_006(): void
    {
        $head = $this->maoHead();
        $scoped = $this->scopedMao($head);
        $this->actingAs($scoped)->post(route('mao.view.switch'), ['view' => 'municipal'])->assertRedirect();
    }

    public function test_TC_MDB_007(): void
    {
        $this->actingAs($this->maoHead())->post(route('mao.view.switch'), ['view' => 'assigned'])->assertForbidden();
    }

    public function test_TC_APR_001(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->get(route('mao.farmer-approvals.index'))->assertOk()->assertSee($pending->email);
    }

    public function test_TC_APR_002(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->post(route('mao.farmer-approvals.approve', $pending))->assertRedirect();
        $this->assertSame(User::STATUS_APPROVED, $pending->fresh()->status);
    }

    public function test_TC_APR_003(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->post(route('mao.farmer-approvals.reject', $pending), [
            'reason' => 'other',
            'note' => 'Incomplete barangay registration details.',
        ])->assertRedirect();
        $this->assertSame(User::STATUS_REJECTED, $pending->fresh()->status);
    }

    public function test_TC_APR_004(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->from(route('mao.farmer-approvals.show', $pending))
            ->post(route('mao.farmer-approvals.reject', $pending), ['reason' => 'other', 'note' => ''])
            ->assertSessionHasErrors('note');
    }

    public function test_TC_APR_005(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->from(route('mao.farmer-approvals.show', $pending))
            ->post(route('mao.farmer-approvals.reject', $pending), ['reason' => 'other', 'note' => 'short'])
            ->assertSessionHasErrors('note');
    }

    public function test_TC_APR_006(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->from(route('mao.farmer-approvals.show', $pending))
            ->post(route('mao.farmer-approvals.reject', $pending), ['reason' => 'other', 'note' => str_repeat('a', 401)])
            ->assertSessionHasErrors('note');
    }

    public function test_TC_APR_007(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->post(route('mao.farmer-approvals.approve', $pending))->assertRedirect();
        $rConflict = $this->actingAs($head)->post(route('mao.farmer-approvals.reject', $pending), ['reason' => 'duplicate']);
        $this->assertTrue(in_array($rConflict->getStatusCode(), [302, 409], true));
        $this->assertSame(User::STATUS_APPROVED, $pending->fresh()->status);
    }

    public function test_TC_APR_008(): void
    {
        $head = $this->maoHead();
        $scoped = $this->scopedMao($head);
        $pendingOther = $this->pendingFarmer('Cumba');
        $this->actingAs($scoped)->post(route('mao.farmer-approvals.approve', $pendingOther))->assertForbidden();
    }

    public function test_TC_APR_009(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($head)->post(route('mao.farmer-approvals.reject', $pending), ['reason' => 'other', 'note' => 'Missing ID document for verification.'])->assertRedirect();
        $this->actingAs($head)->post(route('mao.farmer-approvals.reconsider', $pending), ['resubmission_note' => 'Farmer brought updated ID to MAO office.'])->assertRedirect();
        $this->assertSame(User::STATUS_PENDING, $pending->fresh()->status);
    }

    public function test_TC_APR_010(): void
    {
        $head = $this->maoHead();
        $approved = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($head)->post(route('mao.farmer-approvals.recovery-code', $approved), [
            'verification_method' => array_key_first(AccountRecovery::VERIFICATION_METHODS),
            'identity_confirmed' => '1',
        ])->assertSessionHas('recovery_code');
    }

    public function test_TC_APR_011(): void
    {
        $head = $this->maoHead();
        $scoped = $this->scopedMao($head);
        $pending = $this->pendingFarmer('Balibago');
        $this->actingAs($scoped)->post(route('mao.farmer-approvals.approve', $pending))->assertRedirect();
        $this->assertSame(User::STATUS_APPROVED, $pending->fresh()->status);
    }

    public function test_TC_APR_012(): void
    {
        $head = $this->maoHead();
        $pending = $this->pendingFarmer('Cumba');
        $this->actingAs($head)->post(route('mao.farmer-approvals.approve', $pending))->assertRedirect();
        $this->assertSame(User::STATUS_APPROVED, $pending->fresh()->status);
    }

    public function test_TC_APR_013(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('mao.farmer-approvals.index'))->assertForbidden();
    }

    public function test_TC_USR_001(): void
    {
        $head = $this->maoHead();
        $this->actingAs($head)->get(route('users.index', ['role' => 'farmer', 'status' => 'Approved']))->assertOk();
    }

    public function test_TC_USR_002(): void
    {
        $head = $this->maoHead();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($head)->put(route('users.update', $farmer), [
            'name' => 'Updated Farmer Name',
            'email' => $farmer->email,
            'role' => User::ROLE_FARMER,
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Balibago',
        ])->assertRedirect();
        $this->assertSame('Updated Farmer Name', $farmer->fresh()->name);
    }

    public function test_TC_USR_003(): void
    {
        $head = $this->maoHead();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($head)->from(route('users.index'))->delete(route('users.destroy', $farmer), [
            'reason' => 'other',
            'reason_other' => 'Valid reason with enough characters.',
            'confirm_name' => 'Wrong Name',
        ])->assertSessionHasErrors('confirm_name');
    }

    public function test_TC_USR_004(): void
    {
        $head = $this->maoHead();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($head)->delete(route('users.destroy', $farmer), [
            'reason' => 'other',
            'reason_other' => 'Valid reason with enough characters.',
            'confirm_name' => $farmer->name,
        ])->assertRedirect();
        $this->assertNotNull(User::withDeleted()->find($farmer->id)->deleted_at);
    }

    public function test_TC_USR_005(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
    }

    public function test_TC_USR_006(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($staff)->post(route('users.store'), ['name' => 'X', 'email' => 'x@test.local', 'password' => 'ValidPass2026!', 'role' => User::ROLE_FARMER, 'status' => User::STATUS_APPROVED])->assertForbidden();
        $this->actingAs($staff)->put(route('users.update', $farmer), ['name' => 'Changed', 'email' => $farmer->email, 'role' => User::ROLE_FARMER, 'status' => User::STATUS_APPROVED])->assertForbidden();
    }

    public function test_TC_USR_007(): void
    {
        $head = $this->maoHead();
        $this->actingAs($head)->from(route('users.index'))->delete(route('users.destroy', $head), [
            'reason' => 'other',
            'reason_other' => 'Self deletion test.',
            'confirm_name' => $head->name,
        ])->assertRedirect();
        $this->assertTrue(session()->has('error') || session()->has('errors'));
        $this->assertNull(User::withDeleted()->find($head->id)->deleted_at);
    }

    public function test_TC_USR_008(): void
    {
        $head = $this->maoHead();
        $otherMao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $this->actingAs($head)->put(route('users.update', $otherMao), [
            'name' => $otherMao->name,
            'email' => $otherMao->email,
            'role' => User::ROLE_MAO,
            'status' => User::STATUS_ACTIVE,
            'is_mao_head' => '1',
        ])->assertRedirect();
        $this->assertTrue((bool) $otherMao->fresh()->is_mao_head);
        $this->assertFalse((bool) $head->fresh()->is_mao_head);
    }

    public function test_TC_USR_009(): void
    {
        $head = $this->maoHead();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($head)->post(route('users.reset-password', $farmer))->assertRedirect();
    }

    public function test_TC_USR_010(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $this->actingAs($staff)->post(route('users.reset-password', $farmer))->assertForbidden();
    }

    public function test_TC_MPS_001(): void
    {
        $head = $this->maoHead();
        $this->actingAs($head)->post(route('mao.personnel.store'), [
            'name' => 'New MAO Staff',
            'email' => 'newstaff@test.local',
            'position' => 'Agriculturist',
            'station_type' => User::STATION_TYPES[0],
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'newstaff@test.local']);
    }

    public function test_TC_MPS_002(): void
    {
        $head = $this->maoHead();
        $this->actingAs($head)->post(route('mao.personnel.store'), [
            'name' => 'New MAO Staff',
            'email' => 'dup@test.local',
            'position' => 'Agriculturist',
            'station_type' => User::STATION_TYPES[0],
        ])->assertRedirect();
        $this->actingAs($head)->from(route('mao.personnel.index'))->post(route('mao.personnel.store'), [
            'name' => 'Dup Staff',
            'email' => 'dup@test.local',
            'position' => 'Agriculturist',
            'station_type' => User::STATION_TYPES[0],
        ])->assertSessionHasErrors('email');
    }

    public function test_TC_MPS_003(): void
    {
        $head = $this->maoHead();
        $this->actingAs($head)->from(route('mao.personnel.index'))->post(route('mao.personnel.store'), [
            'name' => 'Bad Station',
            'email' => 'badstation@test.local',
            'position' => 'Agriculturist',
            'station_type' => 'Barangay',
        ])->assertSessionHasErrors('station_type');
    }

    public function test_TC_MPS_004(): void
    {
        $head = $this->maoHead();
        $staff = $this->scopedMao($head);
        $this->actingAs($head)->put(route('mao.personnel.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'position' => 'Technician',
            'station_type' => User::STATION_TYPES[0],
            'status' => User::STATUS_INACTIVE,
        ])->assertRedirect();
        $this->assertSame(User::STATUS_INACTIVE, $staff->fresh()->status);
    }

    public function test_TC_MPS_005(): void
    {
        $head = $this->maoHead();
        $staff = $this->scopedMao($head);
        $this->actingAs($head)->post(route('mao.personnel.reset-password', $staff))->assertRedirect();
        $this->assertTrue((bool) $staff->fresh()->must_change_password);
    }

    public function test_TC_MPS_006(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $this->actingAs($staff)->get(route('mao.personnel.index'))->assertOk();
        $this->actingAs($staff)->post(route('mao.personnel.store'), ['name' => 'X', 'email' => 'x@test.local', 'position' => 'Tech', 'station_type' => User::STATION_TYPES[0]])->assertForbidden();
    }

    public function test_TC_MPS_007(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $this->actingAs($staff)->get(route('mao.personnel.index'))->assertOk()->assertDontSee('Add MAO Staff');
    }

    public function test_TC_MPS_008(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('mao.personnel.index'))->assertForbidden();
    }

    public function test_TC_REC_001(): void
    {
        $this->actingAs($this->maoHead())->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => 12.5,
            'temperature' => 28,
            'humidity' => 80,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertRedirect();
    }

    public function test_TC_REC_002(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->addDay()->toDateString(),
            'rainfall' => 10,
            'temperature' => 28,
            'humidity' => 80,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('record_date');
    }

    public function test_TC_REC_003(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => -1,
            'temperature' => 28,
            'humidity' => 80,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('rainfall');
    }

    public function test_TC_REC_004(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => 1501,
            'temperature' => 28,
            'humidity' => 80,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('rainfall');
    }

    public function test_TC_REC_005(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => 10,
            'temperature' => 28,
            'humidity' => 101,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('humidity');
    }

    public function test_TC_REC_006(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => 10,
            'temperature' => 28,
            'humidity' => 80,
            'wind_speed' => 251,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('wind_speed');
    }

    public function test_TC_REC_007(): void
    {
        $this->actingAs($this->maoHead())->from(route('climate-records.index'))->post(route('climate-records.store'), [
            'record_date' => now()->toDateString(),
            'rainfall' => 10,
            'temperature' => 73,
            'humidity' => 80,
            'wind_speed' => 10,
            'season' => 'Wet',
            'source' => 'PAGASA',
        ])->assertSessionHasErrors('temperature');
    }

    public function test_TC_REC_008(): void
    {
        $this->actingAs($this->maoHead())->post(route('rice-productions.store'), [
            'barangay' => 'Balibago',
            'season' => 'WS',
            'year' => 2024,
            'season_label' => 'WS 2024',
            'area_hectares' => 50,
            'average_yield' => 4.2,
            'production_mt' => 210,
        ])->assertRedirect();
    }

    public function test_TC_REC_009(): void
    {
        $this->actingAs($this->maoHead())->from(route('rice-productions.index'))->post(route('rice-productions.store'), [
            'barangay' => 'Balibago',
            'season' => 'Summer',
            'year' => 2024,
            'season_label' => 'X',
            'area_hectares' => 50,
            'average_yield' => 4.2,
            'production_mt' => 210,
        ])->assertSessionHasErrors('season');
    }

    public function test_TC_REC_010(): void
    {
        $this->actingAs($this->maoHead())->from(route('rice-productions.index'))->post(route('rice-productions.store'), [
            'barangay' => 'Balibago',
            'season' => 'WS',
            'year' => 1899,
            'season_label' => 'X',
            'area_hectares' => 50,
            'average_yield' => 4.2,
            'production_mt' => 210,
        ])->assertSessionHasErrors('year');
    }

    public function test_TC_IMP_001(): void
    {
        $this->actingAs($this->maoHead())->get(route('records.import.template', ['type' => 'climate-records']))->assertOk();
    }

    public function test_TC_IMP_002(): void
    {
        $csvContent = "record_date,rainfall,temperature,humidity,wind_speed,season,source\n2025-05-01,15.0,29.0,80.0,10.0,Wet,PAGASA\n";
        $csvFile = UploadedFile::fake()->createWithContent('climate.csv', $csvContent);
        $this->actingAs($this->maoHead())->post(route('records.import.store', ['type' => 'climate-records']), ['file' => $csvFile])->assertRedirect();
    }

    public function test_TC_IMP_003(): void
    {
        $this->actingAs($this->maoHead())->from(route('records.import', ['type' => 'climate-records']))
            ->post(route('records.import.store', ['type' => 'climate-records']), [])
            ->assertSessionHasErrors('file');
    }

    public function test_TC_IMP_004(): void
    {
        $this->actingAs($this->maoHead())->from(route('records.import', ['type' => 'climate-records']))
            ->post(route('records.import.store', ['type' => 'climate-records']), ['file' => UploadedFile::fake()->create('data.xlsx', 50)])
            ->assertSessionHasErrors('file');
    }

    public function test_TC_IMP_005(): void
    {
        $big = UploadedFile::fake()->create('big.csv', 6000, 'text/csv');
        $this->actingAs($this->maoHead())->from(route('records.import', ['type' => 'climate-records']))
            ->post(route('records.import.store', ['type' => 'climate-records']), ['file' => $big])
            ->assertSessionHasErrors('file');
    }

    public function test_TC_IMP_006(): void
    {
        $csvContent = "record_date,rainfall,temperature,humidity,wind_speed,season,source\n2025-05-01,-10.0,29.0,80.0,10.0,Wet,PAGASA\n2025-05-02,12.0,29.0,80.0,10.0,Wet,PAGASA\n";
        $csvFile = UploadedFile::fake()->createWithContent('mixed.csv', $csvContent);
        $this->actingAs($this->maoHead())->post(route('records.import.store', ['type' => 'climate-records']), ['file' => $csvFile])->assertRedirect();
    }

    public function test_TC_IMP_007(): void
    {
        $csvContent = "record_date,rainfall,temperature,humidity,wind_speed,season,source\n2025-05-01,15.0,29.0,80.0,10.0,Wet,PAGASA\n";
        $csvFile = UploadedFile::fake()->createWithContent('dup.csv', $csvContent);
        $mao = $this->maoHead();
        $this->actingAs($mao)->post(route('records.import.store', ['type' => 'climate-records']), ['file' => $csvFile])->assertRedirect();
        $this->actingAs($mao)->post(route('records.import.store', ['type' => 'climate-records']), ['file' => UploadedFile::fake()->createWithContent('dup2.csv', $csvContent)])->assertRedirect();
    }

    public function test_TC_IMP_008(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('records.import', ['type' => 'climate-records']))->assertForbidden();
    }

    public function test_TC_VAL_001(): void
    {
        $mao = $this->maoHead();
        $rec = ClimateRecord::create(['record_date' => '2025-05-01', 'rainfall' => 15, 'temperature' => 29, 'humidity' => 80, 'wind_speed' => 10, 'season' => 'Wet', 'source' => 'PAGASA']);
        $this->actingAs($mao)->post(route('records.validate', ['type' => 'climate-records', 'id' => $rec->id]))->assertRedirect();
    }

    public function test_TC_VAL_002(): void
    {
        $mao = $this->maoHead();
        $rec = ClimateRecord::create(['record_date' => '2025-05-01', 'rainfall' => 15, 'temperature' => 29, 'humidity' => 80, 'wind_speed' => 10, 'season' => 'Wet', 'source' => 'PAGASA', 'is_validated' => true]);
        $this->actingAs($mao)->post(route('records.unvalidate', ['type' => 'climate-records', 'id' => $rec->id]))->assertRedirect();
    }

    public function test_TC_VAL_003(): void
    {
        $mao = $this->maoHead();
        ClimateRecord::create(['record_date' => '2025-05-01', 'rainfall' => 15, 'temperature' => 29, 'humidity' => 80, 'wind_speed' => 10, 'season' => 'Wet', 'source' => 'PAGASA']);
        $this->actingAs($mao)->post(route('records.validate-all', ['type' => 'climate-records']))->assertRedirect();
    }

    public function test_TC_VAR_001(): void
    {
        $this->actingAs($this->maoHead())->get(route('rice-varieties.index'))->assertOk();
    }

    public function test_TC_VAR_002(): void
    {
        $this->actingAs($this->maoHead())->post(route('rice-varieties.store'), [
            'variety_name' => 'NSIC Rc 222',
            'nsic_reg_no' => 'NSIC 2010 Rc 222',
            'year_approved' => 2010,
            'variety_type' => 'Inbred',
            'maturity_tpr_ws' => 114,
            'maturity_tpr_ds' => 114,
        ])->assertRedirect();
        $this->assertDatabaseHas('rice_varieties', ['variety_name' => 'NSIC Rc 222']);
    }

    public function test_TC_VAR_003(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->post(route('rice-varieties.store'), [
            'variety_name' => 'NSIC Rc 222',
            'nsic_reg_no' => 'NSIC 2010 Rc 222',
            'year_approved' => 2010,
            'variety_type' => 'Inbred',
            'maturity_tpr_ws' => 114,
            'maturity_tpr_ds' => 114,
        ])->assertRedirect();
        $this->actingAs($mao)->from(route('rice-varieties.index'))->post(route('rice-varieties.store'), [
            'variety_name' => 'NSIC Rc 222 Dup',
            'nsic_reg_no' => 'NSIC 2010 Rc 222',
            'year_approved' => 2010,
            'variety_type' => 'Inbred',
        ])->assertSessionHasErrors();
    }

    public function test_TC_VAR_004(): void
    {
        $this->actingAs($this->maoHead())->from(route('rice-varieties.index'))->post(route('rice-varieties.store'), ['variety_name' => ''])
            ->assertSessionHasErrors('variety_name');
    }

    public function test_TC_VAR_005(): void
    {
        $mao = $this->maoHead();
        $v = RiceVariety::create(['import_key' => 'rc-508', 'variety_name' => 'NSIC Rc 508', 'variety_type' => 'Inbred', 'is_active' => true]);
        $this->actingAs($mao)->patch(route('rice-varieties.toggle', $v))->assertRedirect();
        $this->assertFalse((bool) $v->fresh()->is_active);
    }

    public function test_TC_VAR_006(): void
    {
        $this->actingAs($this->maoHead())->from(route('rice-varieties.index'))
            ->post(route('rice-varieties.import'), ['file' => UploadedFile::fake()->create('varieties.xlsx', 20)])
            ->assertRedirect();
    }

    public function test_TC_VAR_007(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $v = RiceVariety::create(['import_key' => 'rc-222', 'variety_name' => 'NSIC Rc 222', 'variety_type' => 'Inbred', 'maturity_tpr_ws' => 114, 'is_active' => true]);
        $this->actingAs($farmer)->getJson(route('rice-varieties.estimate', [
            'variety' => $v->id,
            'date' => '2026-06-10',
            'season' => 'Wet',
        ]))->assertOk();
    }

    public function test_TC_VAR_008(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $v = RiceVariety::create(['import_key' => 'rc-222', 'variety_name' => 'NSIC Rc 222', 'variety_type' => 'Inbred', 'maturity_tpr_ws' => 114, 'is_active' => true]);
        $this->actingAs($farmer)->getJson(route('rice-varieties.estimate', [
            'rice_variety_id' => $v->id,
            'planting_date' => '',
        ]))->assertUnprocessable();
    }

    public function test_TC_PLN_001(): void
    {
        $this->actingAs($this->maoHead())->post(route('mao.planner.store'), [
            'activity_type' => MaoActivity::TYPES[0],
            'barangay' => 'Balibago',
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'title' => 'Seed Distribution',
        ])->assertRedirect();
        $this->assertDatabaseHas('mao_activities', ['title' => 'Seed Distribution']);
    }

    public function test_TC_PLN_002(): void
    {
        $this->actingAs($this->maoHead())->from(route('mao.planner.index'))->post(route('mao.planner.store'), [
            'activity_type' => MaoActivity::TYPES[0],
            'starts_on' => now()->addDays(5)->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'title' => 'Bad Dates',
        ])->assertSessionHasErrors('ends_on');
    }

    public function test_TC_PLN_003(): void
    {
        $this->actingAs($this->maoHead())->from(route('mao.planner.index'))->post(route('mao.planner.store'), [
            'activity_type' => MaoActivity::TYPES[0],
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'title' => str_repeat('T', 161),
        ])->assertSessionHasErrors('title');
    }

    public function test_TC_PLN_004(): void
    {
        $this->actingAs($this->maoHead())->from(route('mao.planner.index'))->post(route('mao.planner.store'), [
            'activity_type' => 'Party',
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'title' => 'Bad Type',
        ])->assertSessionHasErrors('activity_type');
    }

    public function test_TC_PLN_005(): void
    {
        $this->actingAs($this->maoHead())->post(route('mao.planner.store'), [
            'activity_type' => MaoActivity::TYPES[0],
            'barangay' => '',
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'title' => 'All Barangays Plan',
        ])->assertRedirect();
        $this->assertDatabaseHas('mao_activities', ['title' => 'All Barangays Plan']);
    }

    public function test_TC_PLN_006(): void
    {
        $mao = $this->maoHead();
        $mao2 = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($mao)->post(route('mao.planner.store'), [
            'activity_type' => MaoActivity::TYPES[0],
            'barangay' => 'Balibago',
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'title' => 'Protected Plan',
        ])->assertRedirect();
        $plan = MaoActivity::where('title', 'Protected Plan')->firstOrFail();
        $this->actingAs($mao2)->delete(route('mao.planner.destroy', $plan))->assertForbidden();
    }

    public function test_TC_LOG_001(): void
    {
        $mao = $this->maoHead();
        $action = MaoActivityLog::ACTIONS[0];
        MaoActivityLog::create(['user_id' => $mao->id, 'user_name' => $mao->name, 'action' => $action, 'description' => 'Unique log entry text']);
        $this->actingAs($mao)->get(route('mao.activity-log.index'))->assertOk()->assertSee('Unique log entry text');
    }

    public function test_TC_LOG_002(): void
    {
        $mao = $this->maoHead();
        $action = MaoActivityLog::ACTIONS[0];
        MaoActivityLog::create(['user_id' => $mao->id, 'user_name' => $mao->name, 'action' => $action, 'description' => 'Filtered log match']);
        $this->actingAs($mao)->get(route('mao.activity-log.index', ['action' => $action]))->assertOk()->assertSee('Filtered log match');
    }

    public function test_TC_LOG_003(): void
    {
        $this->actingAs($this->maoHead())->from(route('mao.activity-log.index'))->get(route('mao.activity-log.index', [
            'from' => now()->toDateString(),
            'to' => now()->subDays(5)->toDateString(),
        ]))->assertSessionHasErrors();
    }

    public function test_TC_LOG_004(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)->get(route('mao.activity-log.index'))->assertForbidden();
    }
}
