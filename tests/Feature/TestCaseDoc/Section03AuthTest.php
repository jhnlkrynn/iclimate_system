<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\AuditLog;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Services\Accounts\AccountRecovery;
use App\Services\Security\CaptchaService;
use App\Support\DefaultPasswords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class Section03AuthTest extends TestCase
{
    use RefreshDatabase;

    private function captchaSession(string $context = 'register', string $answer = '7'): array
    {
        return [
            CaptchaService::SESSION_KEY => [
                'context' => $context,
                'question' => 'What is 3 + 4?',
                'answer_hash' => Hash::make($answer),
                'created_at' => now()->timestamp,
            ],
        ];
    }

    private function validReg(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan.delacruz@test.local',
            'password' => 'FarmerPass2026!',
            'password_confirmation' => 'FarmerPass2026!',
            'captcha_answer' => '7',
            'privacy_agreed' => '1',
        ];
    }

    public function test_TC_REG_001(): void
    {
        $this->withSession($this->captchaSession())->post('/register', $this->validReg())->assertRedirect('/');
        $u = User::where('email', 'juan.delacruz@test.local')->first();
        $this->assertNotNull($u);
        $this->assertSame(User::STATUS_PENDING, $u->status);
    }

    public function test_TC_REG_002(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['name' => '', 'email' => 'r2@test.local']))->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('users', ['email' => 'r2@test.local']);
    }

    public function test_TC_REG_003(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['email' => 'juan@']))->assertSessionHasErrors('email');
    }

    public function test_TC_REG_004(): void
    {
        User::factory()->farmer()->create(['email' => 'dup@test.local']);
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['email' => 'dup@test.local']))->assertSessionHasErrors('email');
    }

    public function test_TC_REG_005(): void
    {
        User::factory()->farmer()->create(['email' => 'closed@test.local', 'status' => User::STATUS_DELETED]);
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['email' => 'closed@test.local']))->assertSessionHasErrors('email');
    }

    public function test_TC_REG_006(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['password' => 'abc123', 'password_confirmation' => 'abc123']))->assertSessionHasErrors('password');
    }

    public function test_TC_REG_007(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['password' => 'Farmer2026!', 'password_confirmation' => 'Farmer2027!']))->assertSessionHasErrors('password');
    }

    public function test_TC_REG_008(): void
    {
        $known = DefaultPasswords::known()[0] ?? 'Password@123';
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['password' => $known, 'password_confirmation' => $known]))->assertSessionHasErrors('password');
    }

    public function test_TC_REG_009(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['captcha_answer' => '']))->assertSessionHasErrors('captcha_answer');
    }

    public function test_TC_REG_010(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['captcha_answer' => '99']))->assertSessionHasErrors('captcha_answer');
    }

    public function test_TC_REG_011(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['privacy_agreed' => '0']))->assertSessionHasErrors('privacy_agreed');
    }

    public function test_TC_REG_012(): void
    {
        $this->withSession($this->captchaSession())->post('/register', $this->validReg(['name' => str_repeat('A', 255), 'email' => 'r12@test.local']))->assertRedirect('/');
        $this->assertDatabaseHas('users', ['email' => 'r12@test.local']);
    }

    public function test_TC_REG_013(): void
    {
        $this->from('/register')->withSession($this->captchaSession())->post('/register', $this->validReg(['name' => str_repeat('A', 256), 'email' => 'r13@test.local']))->assertSessionHasErrors('name');
    }

    public function test_TC_REG_014(): void
    {
        $statuses = [];
        for ($i = 1; $i <= 6; $i++) {
            $statuses[] = $this->withSession($this->captchaSession())->post('/register', $this->validReg(['email' => "rl{$i}@test.local"]))->getStatusCode();
        }
        $this->assertSame(429, $statuses[5]);
    }

    public function test_TC_REG_015(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE]);
        $this->withSession($this->captchaSession())->post('/register', $this->validReg(['email' => 'r15@test.local']))->assertRedirect('/');
        $this->actingAs($mao)->get('/mao/farmer-approvals')->assertOk()->assertSee('r15@test.local');
    }

    public function test_TC_AUTH_001(): void
    {
        User::factory()->farmer()->create(['email' => 'f1@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->post('/login', ['email' => 'f1@test.local', 'password' => 'ValidPass2026!'])->assertRedirect('/farmer/dashboard');
    }

    public function test_TC_AUTH_002(): void
    {
        User::factory()->maoPersonnel()->create(['email' => 'm1@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->post('/login', ['email' => 'm1@test.local', 'password' => 'ValidPass2026!'])->assertRedirect('/mao/dashboard');
    }

    public function test_TC_AUTH_003(): void
    {
        User::factory()->farmer()->create(['email' => 'f3@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        $this->from('/login')->post('/login', ['email' => 'f3@test.local', 'password' => 'WrongPass1!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_TC_AUTH_004(): void
    {
        User::factory()->farmer()->create(['email' => 'f4@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        $this->from('/login')->post('/login', ['email' => 'f4@test.local', 'password' => 'WrongPass1!']);
        $e1 = session('errors')->first('email');
        $this->flushSession();
        $this->from('/login')->post('/login', ['email' => 'unknown@test.local', 'password' => 'WrongPass1!']);
        $this->assertSame($e1, session('errors')->first('email'));
    }

    public function test_TC_AUTH_005(): void
    {
        $this->from('/login')->post('/login', ['email' => '', 'password' => ''])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_TC_AUTH_006(): void
    {
        User::factory()->farmer()->create(['email' => 'pend@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_PENDING]);
        $this->from('/login')->post('/login', ['email' => 'pend@test.local', 'password' => 'ValidPass2026!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_TC_AUTH_007(): void
    {
        User::factory()->farmer()->create(['email' => 'rej@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_REJECTED]);
        $this->from('/login')->post('/login', ['email' => 'rej@test.local', 'password' => 'ValidPass2026!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_TC_AUTH_008(): void
    {
        User::factory()->farmer()->create(['email' => 'inact@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_INACTIVE]);
        $this->from('/login')->post('/login', ['email' => 'inact@test.local', 'password' => 'ValidPass2026!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_TC_AUTH_009(): void
    {
        User::factory()->farmer()->create(['email' => 'del@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_DELETED, 'deleted_at' => now(), 'deleted_reason' => 'duplicate']);
        $this->post('/login', ['email' => 'del@test.local', 'password' => 'ValidPass2026!'])->assertRedirect(route('account.deleted'));
        $this->assertGuest();
    }

    public function test_TC_AUTH_010(): void
    {
        User::factory()->farmer()->create(['email' => 'cap@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        for ($i = 1; $i <= 3; $i++) {
            $this->post('/login', ['email' => 'cap@test.local', 'password' => 'WrongPass1!']);
        }
        $this->followingRedirects()->get('/login')->assertSee(route('captcha.image', ['context' => 'login']), false);
    }

    public function test_TC_AUTH_011(): void
    {
        User::factory()->farmer()->create(['email' => 'cap2@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        for ($i = 1; $i <= 3; $i++) {
            $this->post('/login', ['email' => 'cap2@test.local', 'password' => 'WrongPass1!']);
        }
        $this->from('/login')->withSession($this->captchaSession('login', '7'))
            ->post('/login', ['email' => 'cap2@test.local', 'password' => 'ValidPass2026!', 'captcha_answer' => '99'])
            ->assertSessionHasErrors('captcha_answer');
        $this->assertGuest();
    }

    public function test_TC_AUTH_012(): void
    {
        User::factory()->farmer()->create(['email' => 'lock@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        for ($i = 1; $i <= 6; $i++) {
            $this->withSession($this->captchaSession('login', '7'))
                ->post('/login', ['email' => 'lock@test.local', 'password' => 'WrongPass1!', 'captcha_answer' => '7']);
        }
        $err = strtolower((string) session('errors')->first('email'));
        $this->assertTrue(str_contains($err, 'too many') || str_contains($err, 'seconds'));
    }

    public function test_TC_AUTH_013(): void
    {
        User::factory()->farmer()->create(['email' => 'lock2@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED]);
        for ($i = 1; $i <= 6; $i++) {
            $this->withSession($this->captchaSession('login', '7'))
                ->post('/login', ['email' => 'lock2@test.local', 'password' => 'WrongPass1!', 'captcha_answer' => '7']);
        }
        $this->travel(65)->seconds();
        $this->withSession($this->captchaSession('login', '7'))
            ->post('/login', ['email' => 'lock2@test.local', 'password' => 'ValidPass2026!', 'captcha_answer' => '7'])
            ->assertRedirect();
    }

    public function test_TC_AUTH_014(): void
    {
        $def = DefaultPasswords::known()[0] ?? 'Password@123';
        User::factory()->farmer()->create(['email' => 'def@test.local', 'password' => Hash::make($def), 'status' => User::STATUS_APPROVED]);
        $this->post('/login', ['email' => 'def@test.local', 'password' => $def])->assertRedirect(route('password.request'));
        $this->assertGuest();
    }

    public function test_TC_AUTH_015(): void
    {
        $f = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($f)->post('/logout')->assertRedirect(url('/').'#login');
        $this->assertGuest();
        $this->get('/farmer/dashboard')->assertRedirect('/login');
    }

    public function test_TC_AUTH_016(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_TC_AUTH_017(): void
    {
        User::factory()->farmer()->create(['email' => 'juan@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->post('/login', ['email' => 'JUAN@TEST.LOCAL', 'password' => 'ValidPass2026!'])->assertRedirect('/farmer/dashboard');
    }

    public function test_TC_PWR_001(): void
    {
        User::factory()->farmer()->create(['email' => 'pwr1@test.local', 'status' => User::STATUS_APPROVED]);
        $this->post('/forgot-password', ['email' => 'pwr1@test.local'])->assertSessionHas('status');
    }

    public function test_TC_PWR_002(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@test.local'])->assertSessionHasErrors('email');
    }

    public function test_TC_PWR_003(): void
    {
        $u = User::factory()->farmer()->create(['email' => 'pwr3@test.local', 'status' => User::STATUS_APPROVED]);
        $token = Password::createToken($u);
        $this->post('/reset-password', ['token' => $token, 'email' => 'pwr3@test.local', 'password' => 'NewValidPass2026!', 'password_confirmation' => 'NewValidPass2026!'])->assertRedirect();
        $this->post('/login', ['email' => 'pwr3@test.local', 'password' => 'NewValidPass2026!'])->assertRedirect();
    }

    public function test_TC_PWR_004(): void
    {
        $u = User::factory()->farmer()->create(['email' => 'pwr4@test.local', 'status' => User::STATUS_APPROVED]);
        $token = Password::createToken($u);
        $this->post('/reset-password', ['token' => $token, 'email' => 'pwr4@test.local', 'password' => 'NewValidPass2026!', 'password_confirmation' => 'NewValidPass2026!'])->assertRedirect();
        $this->from("/reset-password/{$token}")->post('/reset-password', ['token' => $token, 'email' => 'pwr4@test.local', 'password' => 'AnotherPass2026!', 'password_confirmation' => 'AnotherPass2026!'])->assertSessionHasErrors('email');
    }

    public function test_TC_PWR_005(): void
    {
        $u = User::factory()->farmer()->create(['email' => 'pwr5@test.local', 'status' => User::STATUS_APPROVED]);
        $token = Password::createToken($u);
        $this->from("/reset-password/{$token}")->post('/reset-password', ['token' => $token, 'email' => 'pwr5@test.local', 'password' => 'NewValidPass2026!', 'password_confirmation' => 'Mismatch2026!'])->assertSessionHasErrors('password');
    }

    public function test_TC_PWR_006(): void
    {
        User::factory()->farmer()->create(['email' => 'pwr6@test.local', 'status' => User::STATUS_APPROVED]);
        $statuses = [];
        for ($i = 1; $i <= 6; $i++) {
            $statuses[] = $this->post('/forgot-password', ['email' => 'pwr6@test.local'])->getStatusCode();
        }
        $this->assertContains(429, $statuses);
    }

    public function test_TC_PWR_007(): void
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'barangay' => 'Balibago']);
        $this->actingAs($mao)->post(route('mao.farmer-approvals.recovery-code', $farmer), [
            'verification_method' => array_key_first(AccountRecovery::VERIFICATION_METHODS),
            'identity_confirmed' => '1',
        ])->assertSessionHas('recovery_code');
    }

    public function test_TC_RES_001(): void
    {
        $rej = User::factory()->farmer()->create(['email' => 'res1@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_REJECTED, 'barangay' => 'Balibago']);
        FarmerProfile::create(['user_id' => $rej->id, 'full_name' => 'Resub', 'barangay' => 'Balibago']);
        $this->post('/registration/resubmit', ['email' => 'res1@test.local', 'password' => 'ValidPass2026!', 'resubmission_note' => 'Updated my barangay and farm details accurately.'])->assertRedirect();
        $this->assertSame(User::STATUS_PENDING, $rej->fresh()->status);
    }

    public function test_TC_RES_002(): void
    {
        $rej = User::factory()->farmer()->create(['email' => 'res2@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_REJECTED]);
        $this->from('/registration/resubmit')->post('/registration/resubmit', ['email' => 'res2@test.local', 'password' => 'ValidPass2026!', 'resubmission_note' => 'fixed'])->assertSessionHasErrors('resubmission_note');
    }

    public function test_TC_RES_003(): void
    {
        $rej = User::factory()->farmer()->create(['email' => 'res3@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_REJECTED]);
        $this->from('/registration/resubmit')->post('/registration/resubmit', ['email' => 'res3@test.local', 'password' => 'ValidPass2026!', 'resubmission_note' => str_repeat('a', 2001)])->assertSessionHasErrors('resubmission_note');
    }

    public function test_TC_RES_004(): void
    {
        $rej = User::factory()->farmer()->create(['email' => 'res4@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_REJECTED]);
        $statuses = [];
        for ($i = 1; $i <= 6; $i++) {
            $statuses[] = $this->post('/registration/resubmit', ['email' => 'res4@test.local', 'password' => 'ValidPass2026!', 'resubmission_note' => 'Updated my barangay and farm details accurately.'])->getStatusCode();
        }
        $this->assertContains(429, $statuses);
    }

    public function test_TC_AUTH_018(): void
    {
        $chair = User::factory()->farmer()->create(['email' => 'chairman@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $org = \App\Models\FarmerOrganization::create(['name' => 'Test Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        \App\Models\AssociationChairmanAssignment::create(['farmer_organization_id' => $org->id, 'user_id' => $chair->id, 'status' => 'active']);
        $this->post('/login', ['email' => 'chairman@test.local', 'password' => 'ValidPass2026!'])->assertRedirect(route('farmer.dashboard'));
        $this->actingAs($chair)->get(route('association-chairman.dashboard'))->assertOk();
    }

    public function test_TC_AUTH_019(): void
    {
        $head = User::factory()->maoHead()->create(['email' => 'maohead@test.local', 'password' => Hash::make('ValidPass2026!'), 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->post('/login', ['email' => 'maohead@test.local', 'password' => 'ValidPass2026!'])->assertRedirect(route('mao.dashboard'));
        $this->actingAs($head)->get(route('mao.dashboard'))->assertOk()->assertSee(route('users.index'));
    }
}
