<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** SQA run 2026-12-05: TC-SEC-018 (a login lockout is in the audit log with user, time and details). */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function failLogin(string $email): void
    {
        $this->post(route('login'), ['email' => $email, 'password' => 'wrong-password', 'captcha_answer' => 'nope']);
    }

    public function test_TC_SEC_018_a_lockout_is_audited_once_with_the_account_time_and_details(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $farmer = User::factory()->farmer()->create(['email' => 'juan@lian.test', 'status' => User::STATUS_APPROVED]);
        RateLimiter::clear('juan@lian.test|127.0.0.1');

        foreach (range(1, 4) as $attempt) {
            $this->failLogin('juan@lian.test');
        }
        $this->assertSame(0, SystemLog::query()->where('action', 'Login Lockout')->count(), 'not locked yet after 4 failures');

        $this->failLogin('juan@lian.test');   // the fifth failure starts the lock
        $rows = SystemLog::query()->where('action', 'Login Lockout')->get();
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame($farmer->id, (int) $row->user_id, 'the account the lock protects');
        $this->assertNotNull($row->created_at);
        $details = json_decode((string) $row->details, true);
        $this->assertSame('too many failed sign-in attempts', $details['context']['reason']);
        $this->assertSame(5, $details['context']['failed_attempts']);
        $this->assertGreaterThan(0, $details['context']['locked_for_seconds']);
        $this->assertNotEmpty($details['context']['locked_until']);
        $this->assertSame('127.0.0.1', $details['ip']);
        $this->assertStringNotContainsString('juan@lian.test', (string) $row->details, 'the attempted email is not stored');

        // Trying again while locked is refused and does not add rows.
        $this->post(route('login'), ['email' => 'juan@lian.test', 'password' => 'password', 'captcha_answer' => 'nope'])->assertSessionHasErrors('email');
        $this->failLogin('juan@lian.test');
        $this->assertSame(1, SystemLog::query()->where('action', 'Login Lockout')->count());
        $this->assertGuest();
    }

    public function test_a_lockout_for_an_email_with_no_account_is_recorded_without_a_user(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->failLogin('nobody@lian.test');
        }
        $row = SystemLog::query()->where('action', 'Login Lockout')->sole();
        $this->assertNull($row->user_id);
        $this->assertSame('no account with this email', json_decode((string) $row->details, true)['context']['account']);
    }
}
