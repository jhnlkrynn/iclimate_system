<?php

namespace Tests\Feature\Sqa20261206;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TC-SEC-022 (owner decision 2026-12-06, option A): the mobile API signs in with a Laravel Sanctum token.
 * POST /api/mobile/login gives a token only to an account that may sign in; logout revokes it.
 */
class MobileTokenAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'ValidPass2026!';

    private function account(string $status = User::STATUS_APPROVED, string $role = User::ROLE_FARMER): User
    {
        return User::factory()->create([
            'role' => $role,
            'email' => 'mobile'.uniqid().'@test.local',
            'password' => Hash::make(self::PASSWORD),
            'status' => $status,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
    }

    private function login(User $user, string $password = self::PASSWORD): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => $password, 'device_name' => 'Test phone']);
    }

    /** Each request authenticates on its own (the test client keeps one app, whose guard would remember the user). */
    private function bearer(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_TC_SEC_022_valid_credentials_return_a_token_that_signs_the_app_in(): void
    {
        $farmer = $this->account();

        $response = $this->login($farmer)->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $farmer->id)
            ->assertJsonPath('user.role', User::ROLE_FARMER);
        $token = (string) $response->json('token');

        $this->assertMatchesRegularExpression('/^\d+\|\S{40,}$/', $token, 'a Sanctum plain-text token');
        $this->assertNotNull($response->json('expires_at'), 'the token expires (config sanctum.expiration)');
        $this->assertSame(1, $farmer->tokens()->count());
        $this->assertSame('Test phone', $farmer->tokens()->first()->name);
        $this->assertNotSame($token, $farmer->tokens()->first()->token, 'only a hash of the token is stored');

        $this->bearer($token)->getJson('/api/mobile/me')->assertOk()->assertJsonPath('user.email', $farmer->email);
    }

    public function test_TC_SEC_022_mao_staff_also_get_a_token(): void
    {
        $mao = $this->account(User::STATUS_ACTIVE, User::ROLE_MAO);

        $token = (string) $this->login($mao)->assertOk()->json('token');
        $this->bearer($token)->getJson('/api/mobile/me')->assertOk()->assertJsonPath('user.role', User::ROLE_MAO);
    }

    public function test_TC_SEC_022_wrong_password_unknown_email_and_missing_fields_get_422_and_no_token(): void
    {
        $farmer = $this->account();

        $this->login($farmer, 'Wrong!')->assertStatus(422)->assertJsonMissingPath('token')
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
        $this->postJson('/api/mobile/login', ['email' => 'nobody@test.local', 'password' => self::PASSWORD])->assertStatus(422)->assertJsonMissingPath('token');
        $this->postJson('/api/mobile/login', [])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_TC_SEC_022_no_token_or_a_made_up_one_gets_401(): void
    {
        $this->getJson('/api/mobile/me')->assertUnauthorized();
        $this->postJson('/api/mobile/logout')->assertUnauthorized();
        $this->bearer('1|not-a-real-token-'.str_repeat('x', 40))->getJson('/api/mobile/me')->assertUnauthorized();
    }

    public function test_TC_SEC_022_logout_revokes_the_token(): void
    {
        $farmer = $this->account();
        $phone = (string) $this->login($farmer)->json('token');
        $tablet = (string) $this->login($farmer)->json('token');

        $this->bearer($phone)->postJson('/api/mobile/logout')->assertOk()->assertJsonPath('message', 'Logged out.');

        $this->bearer($phone)->getJson('/api/mobile/me')->assertUnauthorized();
        $this->bearer($phone)->postJson('/api/mobile/logout')->assertUnauthorized();
        // Only the token that logged out is revoked; another device stays signed in.
        $this->bearer($tablet)->getJson('/api/mobile/me')->assertOk();
        $this->assertSame(1, $farmer->tokens()->count());
    }

    public static function refusedStatuses(): array
    {
        return [
            'pending' => [User::STATUS_PENDING, 'Your account is waiting for approval by the Municipal Agriculture Office. You can log in once it is approved.'],
            'rejected' => [User::STATUS_REJECTED, 'Your registration was not approved by the Municipal Agriculture Office. Please visit or contact the office.'],
            'inactive' => [User::STATUS_INACTIVE, 'This account is inactive. Please contact the administrator.'],
        ];
    }

    #[DataProvider('refusedStatuses')]
    public function test_TC_SEC_022_pending_rejected_and_inactive_accounts_get_no_token(string $status, string $message): void
    {
        $user = $this->account($status);

        $this->login($user)->assertStatus(422)->assertJsonMissingPath('token')->assertJsonPath('errors.email.0', $message);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_TC_SEC_022_a_deleted_account_gets_no_token(): void
    {
        $farmer = $this->account();
        app(\App\Services\Accounts\AccountDeletion::class)->deleteOwn($farmer);

        $this->login($farmer)->assertStatus(422)->assertJsonMissingPath('token');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    #[DataProvider('refusedStatuses')]
    public function test_TC_SEC_022_a_token_stops_working_once_the_account_loses_access(string $status): void
    {
        $farmer = $this->account();
        $token = (string) $this->login($farmer)->json('token');

        $farmer->forceFill(['status' => $status])->save();

        $this->bearer($token)->getJson('/api/mobile/me')->assertUnauthorized();
    }

    public function test_TC_SEC_022_deleting_the_account_revokes_its_tokens(): void
    {
        $farmer = $this->account();
        $token = (string) $this->login($farmer)->json('token');

        app(\App\Services\Accounts\AccountDeletion::class)->deleteOwn($farmer);

        $this->bearer($token)->getJson('/api/mobile/me')->assertUnauthorized();
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_TC_SEC_022_a_new_password_signs_the_app_out(): void
    {
        $farmer = $this->account();
        $token = (string) $this->login($farmer)->json('token');

        $this->postJson('/api/mobile/password', ['email' => $farmer->email, 'current_password' => self::PASSWORD,
            'password' => 'NewValidPass2026!', 'password_confirmation' => 'NewValidPass2026!'])->assertOk();

        $this->bearer($token)->getJson('/api/mobile/me')->assertUnauthorized();
        $this->assertSame(0, $farmer->tokens()->count());
    }

    public function test_TC_SEC_022_a_web_session_does_not_open_the_token_routes(): void
    {
        // The token routes are for the app's token only: a signed-in browser has no access through them.
        $this->actingAs($this->account(), 'web');
        $this->app['auth']->shouldUse('web');

        $this->getJson('/api/mobile/me')->assertUnauthorized();
    }
}
