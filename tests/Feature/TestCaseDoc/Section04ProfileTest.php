<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\FarmerOrganization;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Support\DefaultPasswords;
use Database\Seeders\FarmerOrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Section04ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function cpfSetup(): array
    {
        $this->seed(FarmerOrganizationSeeder::class);
        $org = FarmerOrganization::query()->where('barangay', 'Balibago')->firstOrFail();
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => null, 'contact_number' => null, 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name]);
        $base = ['barangay' => 'Balibago', 'association_choice' => (string) $org->id, 'contact_number' => '09171234567', 'farm_name' => 'Bukid 1', 'farm_type' => 'Irrigated', 'farm_size_hectares' => '1.50'];

        return [$farmer, $org, $base];
    }

    public function test_TC_PRV_001(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => null]);
        $this->actingAs($u)->get(route('farmer.dashboard'))->assertRedirect(route('privacy.consent'));
    }

    public function test_TC_PRV_002(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => null]);
        $this->actingAs($u)->post(route('privacy.consent.store'), ['privacy_agreed' => '1'])->assertRedirect(route('farmer.dashboard'));
        $this->assertNotNull($u->fresh()->privacy_agreed_at);
    }

    public function test_TC_PRV_003(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => null]);
        $this->actingAs($u)->from(route('privacy.consent'))->post(route('privacy.consent.store'), [])->assertSessionHasErrors('privacy_agreed');
        $this->actingAs($u)->get(route('farmer.dashboard'))->assertRedirect(route('privacy.consent'));
    }

    public function test_TC_PRV_004(): void
    {
        $this->get(route('privacy.notice'))->assertOk();
    }

    public function test_TC_FPW_001(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now(), 'must_change_password' => true]);
        $this->actingAs($u)->get(route('farmer.dashboard'))->assertRedirect(route('password.first-change'));
    }

    public function test_TC_FPW_002(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now(), 'must_change_password' => true]);
        $this->actingAs($u)->post(route('password.first-change.update'), ['password' => 'StrongNewPass2026!', 'password_confirmation' => 'StrongNewPass2026!'])->assertRedirect(route('farmer.dashboard'));
        $this->assertFalse((bool) $u->fresh()->must_change_password);
    }

    public function test_TC_FPW_003(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now(), 'must_change_password' => true]);
        $def = DefaultPasswords::known()[0] ?? 'Password@123';
        $this->actingAs($u)->from(route('password.first-change'))->post(route('password.first-change.update'), ['password' => $def, 'password_confirmation' => $def])->assertSessionHasErrors('password');
    }

    public function test_TC_FPW_004(): void
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now(), 'must_change_password' => true]);
        $this->actingAs($u)->from(route('password.first-change'))->post(route('password.first-change.update'), ['password' => 'StrongNewPass2026!', 'password_confirmation' => 'Mismatch2026!'])->assertSessionHasErrors('password');
    }

    public function test_TC_CPF_001(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), $base)->assertRedirect(route('farmer.dashboard'))->assertSessionHasNoErrors();
        $this->assertSame('Balibago', $farmer->fresh()->barangay);
    }

    public function test_TC_CPF_002(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['barangay' => ''] + $base)->assertSessionHasErrors('barangay');
    }

    public function test_TC_CPF_003(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['barangay' => 'Makati'] + $base)->assertSessionHasErrors('barangay');
    }

    public function test_TC_CPF_004(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['contact_number' => 'abc-123'] + $base)->assertSessionHasErrors('contact_number');
    }

    public function test_TC_CPF_005(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['contact_number' => '12345'] + $base)->assertSessionHasErrors('contact_number');
    }

    public function test_TC_CPF_006(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['contact_number' => '+63 917 123 4567'] + $base)->assertRedirect(route('farmer.dashboard'))->assertSessionHasNoErrors();
    }

    public function test_TC_CPF_007(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_name' => str_repeat('F', 121)] + $base)->assertSessionHasErrors('farm_name');
    }

    public function test_TC_CPF_008(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_type' => 'Upland'] + $base)->assertSessionHasErrors('farm_type');
    }

    public function test_TC_CPF_009(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_size_hectares' => '0'] + $base)->assertSessionHasErrors('farm_size_hectares');
    }

    public function test_TC_CPF_010(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_size_hectares' => '-2'] + $base)->assertSessionHasErrors('farm_size_hectares');
    }

    public function test_TC_CPF_011(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_size_hectares' => '1.555'] + $base)->assertSessionHasErrors('farm_size_hectares');
    }

    public function test_TC_CPF_012(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['farm_size_hectares' => '10001'] + $base)->assertSessionHasErrors('farm_size_hectares');
    }

    public function test_TC_CPF_013(): void
    {
        [$farmer, $org, $base] = $this->cpfSetup();
        $this->actingAs($farmer)->post(route('farmer.complete-profile.store'), ['other_organizations' => [$org->id, $org->id]] + $base)->assertSessionHasErrors('other_organizations.1');
    }

    public function test_TC_CPF_014(): void
    {
        [$farmer] = $this->cpfSetup();
        $this->actingAs($farmer)->from(route('farmer.dashboard'))->post(route('farmer.complete-profile.dismiss'))->assertRedirect(route('farmer.dashboard'));
    }

    public function test_TC_PRF_001(): void
    {
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->patch(route('profile.update'), ['name' => 'Juan Updated', 'email' => $f->email, 'contact_number' => '09171234567'])->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'profile-updated');
    }

    public function test_TC_PRF_002(): void
    {
        User::factory()->farmer()->create(['email' => 'taken@test.local']);
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => $f->name, 'email' => 'taken@test.local'])->assertSessionHasErrors('email');
    }

    public function test_TC_PRF_003(): void
    {
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => '', 'email' => $f->email])->assertSessionHasErrors('name');
    }

    public function test_TC_PRF_004(): void
    {
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => $f->name, 'email' => $f->email, 'address' => str_repeat('X', 501)])->assertSessionHasErrors('address');
    }

    public function test_TC_PRF_005(): void
    {
        Storage::fake('public');
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('valid.jpg', 300, 300)->size(500)])->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'photo-updated');
        $this->assertNotNull($f->fresh()->avatar_path);
    }

    public function test_TC_PRF_006(): void
    {
        Storage::fake('public');
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('profile.pdf', 100, 'application/pdf')])->assertSessionHasErrors('photo');
    }

    public function test_TC_PRF_007(): void
    {
        Storage::fake('public');
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('big.png', 100, 100)->size(3072)])->assertSessionHasErrors('photo');
    }

    public function test_TC_PRF_008(): void
    {
        Storage::fake('public');
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('anim.gif', 100, 'image/gif')])->assertSessionHasErrors('photo');
    }

    public function test_TC_PRF_009(): void
    {
        Storage::fake('public');
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('huge.jpg', 5000, 3000)])->assertSessionHasErrors('photo');
    }

    public function test_TC_PRF_010(): void
    {
        $f = User::factory()->farmer()->create(['name' => 'Juan Farmer', 'avatar_path' => null, 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->get(route('profile.edit'))->assertOk()->assertSee('JF');
    }

    public function test_TC_PRF_011(): void
    {
        $f = User::factory()->farmer()->create(['password' => Hash::make('CurrentPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->put(route('password.update'), ['current_password' => 'CurrentPass2026!', 'password' => 'NewPass2026!', 'password_confirmation' => 'NewPass2026!'])->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'password-updated');
    }

    public function test_TC_PRF_012(): void
    {
        $f = User::factory()->farmer()->create(['password' => Hash::make('CurrentPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->put(route('password.update'), ['current_password' => 'WrongPass!', 'password' => 'NewPass2026!', 'password_confirmation' => 'NewPass2026!'])->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }

    public function test_TC_PRF_013(): void
    {
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->post(route('farmer.dashboard.language'), ['language' => 'fil'])->assertRedirect();
        $this->assertSame('fil', $f->fresh()->preferred_language);
    }

    public function test_TC_PRF_014(): void
    {
        $f = User::factory()->farmer()->create(['preferred_language' => 'fil', 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->post(route('farmer.dashboard.language'), ['language' => 'en'])->assertRedirect();
        $this->assertSame('en', $f->fresh()->preferred_language);
    }

    public function test_TC_DEL_001(): void
    {
        $f = User::factory()->farmer()->create(['password' => Hash::make('NewPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->delete(route('profile.destroy'), ['password' => 'NewPass2026!'])->assertRedirect('/');
        $this->assertGuest();
        // SQA 2026-12-04 (TC-DEL-001): the account is closed as Deleted, with an audit entry, not erased.
        $closed = User::withDeleted()->find($f->id);
        $this->assertSame(User::STATUS_DELETED, $closed->status);
        $this->assertNotNull($closed->deleted_at);
        $this->assertDatabaseHas('system_logs', ['user_id' => $f->id, 'action' => 'Deleted Own Account']);
        $this->post('/login', ['email' => $f->email, 'password' => 'NewPass2026!']);
        $this->assertGuest();
    }

    public function test_TC_DEL_002(): void
    {
        $f = User::factory()->farmer()->create(['password' => Hash::make('NewPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => 'WrongPass!'])->assertSessionHasErrorsIn('userDeletion', 'password');
    }

    public function test_TC_DEL_003(): void
    {
        $f = User::factory()->farmer()->create(['password' => Hash::make('NewPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => ''])->assertSessionHasErrorsIn('userDeletion', 'password');
    }

    public function test_TC_DEL_004(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => true, 'privacy_agreed_at' => now()]);
        $target = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED]);
        $this->actingAs($mao)->delete("/users/{$target->id}", ['reason' => 'other', 'reason_other' => 'Duplicate registration requested by farmer.', 'confirm_name' => $target->name])->assertRedirect();
        $this->assertNotNull(User::withDeleted()->find($target->id)->deleted_at);
    }

    public function test_TC_DEL_005(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => true, 'privacy_agreed_at' => now()]);
        $target = User::factory()->farmer()->create(['status' => User::STATUS_DELETED, 'deleted_at' => now(), 'deleted_reason' => 'other']);
        $this->actingAs($mao)->post("/users/{$target->id}/restore")->assertRedirect();
        $this->assertNull(User::withDeleted()->find($target->id)->deleted_at);
    }

    public function test_TC_DEL_006(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $target = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED]);
        $this->actingAs($staff)->delete("/users/{$target->id}", ['reason' => 'other', 'reason_other' => 'Duplicate registration.', 'confirm_name' => $target->name])->assertForbidden();
        $this->assertNull(User::withDeleted()->find($target->id)->deleted_at);
    }

    public function test_TC_DEL_007(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $target = User::factory()->farmer()->create(['status' => User::STATUS_DELETED, 'deleted_at' => now(), 'deleted_reason' => 'other']);
        $this->actingAs($staff)->post("/users/{$target->id}/restore")->assertForbidden();
        $this->assertNotNull(User::withDeleted()->find($target->id)->deleted_at);
    }
}
