<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\Security\CaptchaService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Emails are stored lowercase, so a stray space or capital letter must not fail a valid sign-in.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }

        $this->ensureIsNotRateLimited();
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        if ($validator->errors()->has('captcha_answer') && filled($this->input('email'))) {
            RateLimiter::hit($this->throttleKey(), self::lockoutSeconds());
            $this->auditLockoutOnce();
        }

        parent::failedValidation($validator);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requiresCaptcha = app(CaptchaService::class)->requiresCaptcha($this, 'login');

        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'captcha_answer' => [$requiresCaptcha ? 'required' : 'nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Get custom validation messages for login.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'captcha_answer.required' => 'Please answer the security check before logging in.',
            'captcha_answer.max' => 'The security check answer is too long.',
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $captcha = app(CaptchaService::class);
        $requiresCaptcha = $captcha->requiresCaptcha($this, 'login');

        if ($requiresCaptcha && ! $captcha->validate($this, 'login', $this->input('captcha_answer'))) {
            RateLimiter::hit($this->throttleKey(), self::lockoutSeconds());
            $this->auditLockoutOnce();
            $captcha->recordFailedAttempt($this, 'login');
            $this->auditFailure('captcha');

            throw ValidationException::withMessages([
                'captcha_answer' => 'The security check answer is incorrect. Please try again.',
            ])->redirectTo(url('/').'#login');
        }

        try {
            // Never "remember me": the sign-in lasts only while the browser is open, so the next visit starts at the
            // landing sign-in card. A stale "remember" field from an old form is ignored.
            $authenticated = Auth::attempt($this->only('email', 'password'), false);
        } catch (RuntimeException) {
            $authenticated = false;
        }

        // A shared password (published default or copied hash) proves nothing about who is signing in: no session is
        // kept. The account goes to recovery: an email link to a working address, or a code from MAO Staff.
        if ($authenticated && \App\Services\Accounts\PasswordChange::lockdownFor($this)
            && \App\Services\Accounts\PasswordChange::isShared($user = Auth::user(), (string) $this->input('password'))) {
            \App\Services\Accounts\PasswordChange::flagIfDefault($user, (string) $this->input('password'));
            $method = \App\Services\Accounts\AccountRecovery::method($user);
            $emailSent = $method === \App\Services\Accounts\AccountRecovery::METHOD_EMAIL
                ? \App\Services\Accounts\AccountRecovery::sendEmailLink($user)
                : false;
            Auth::guard('web')->logout();
            RateLimiter::clear($this->throttleKey());
            $status = $emailSent
                ? 'We sent a password-reset link to your email. Please open it to set a new password.'
                : 'This account uses a default password and must set a new password before signing in. Request a reset link below or use a code from the Municipal Agriculture Office.';
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                redirect()->route('password.request')->with('status', $status)->withInput(['email' => $user->email])
            );
        }

        if ($authenticated && ! config('auth.default_password_lockdown', true)
            && config('auth.force_default_password_change', true)
            && \App\Services\Accounts\PasswordChange::isShared($user = Auth::user(), (string) $this->input('password'))
            && ! $user->must_change_password) {
            $user->forceFill(['must_change_password' => true])->saveQuietly();
            \App\Auth\CachedEloquentUserProvider::forget($user->getKey());
        }

        if (! $authenticated) {
            // A deleted account with its correct password: it is not signed in, but the person is told why (or, for
            // Deceased, only that the account is no longer active). A wrong password says nothing about the account.
            if (($deleted = $this->deletedAccount()) !== null) {
                $this->auditFailure('deleted account');
                if (! \App\Services\Accounts\AccountDeletion::showsPanel($deleted->deleted_reason)) {
                    throw ValidationException::withMessages(['email' => trans('user_deletion.no_longer_active', [], $deleted->mailLocale())]);
                }
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    redirect()->route('account.deleted')->with('deleted_account_id', $deleted->getKey())
                );
            }

            RateLimiter::hit($this->throttleKey(), self::lockoutSeconds());
            $this->auditLockoutOnce();
            $captcha->recordFailedAttempt($this, 'login');
            $this->auditFailure('credentials');

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ])->redirectTo(url('/').'#login');
        }

        if (! Auth::user()?->hasApplicationAccess()) {
            $status = in_array(Auth::user()?->role, User::ROLES, true) ? Auth::user()->status : User::STATUS_INACTIVE;
            Auth::logout();
            RateLimiter::hit($this->throttleKey(), self::lockoutSeconds());
            $this->auditLockoutOnce();
            $captcha->recordFailedAttempt($this, 'login');
            $this->auditFailure('inactive or unsupported role');

            throw ValidationException::withMessages([
                'email' => User::signInRefusal($status),   // Manuscript – Naicel: Pending / Rejected say why
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        $captcha->resetAttempts($this, 'login');
    }

    /** The deleted account with this email, when the password given is its own (deleted accounts never sign in). */
    private function deletedAccount(): ?User
    {
        $user = User::withDeleted()->where('email', $this->string('email')->toString())->where('status', User::STATUS_DELETED)->first();

        try {
            return $user !== null && \Illuminate\Support\Facades\Hash::check((string) $this->input('password'), (string) $user->password) ? $user : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * SQA 2026-12-05 (TC-SEC-018): one "Login Lockout" audit row per lockout, written when the lock starts: the account
     * it protects (when one has this email; the attempted email itself is never stored), the failed attempts, how
     * long the lock lasts and when it ends. Attempts made while locked do not add more rows.
     */
    private function auditLockoutOnce(): void
    {
        $key = $this->throttleKey();
        $maxAttempts = max(3, (int) \App\Support\SystemSettings::get('lockout_attempts', 5));
        if (! RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return;
        }
        $seconds = max(1, RateLimiter::availableIn($key));
        if (! \Illuminate\Support\Facades\Cache::add('login-lockout-audited:'.sha1($key), true, $seconds)) {
            return;
        }
        $account = rescue(fn () => User::query()->where('email', $this->string('email')->toString())->first(), null, false);
        \App\Services\SystemAuditLogger::record('Login Lockout', $this, [
            'reason' => 'too many failed sign-in attempts',
            'failed_attempts' => RateLimiter::attempts($key),
            'locked_for_seconds' => $seconds,
            'locked_until' => now()->addSeconds($seconds)->toIso8601String(),
            'account' => $account ? 'registered account (user '.$account->id.')' : 'no account with this email',
        ], $account);
    }

    /** Recorded for the IT dashboard's security panel. The attempted email is never stored, only the IP (via the logger). */
    private function auditFailure(string $reason): void
    {
        \App\Services\SystemAuditLogger::record('Failed Login', $this, ['reason' => $reason]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), max(3, (int) \App\Support\SystemSettings::get('lockout_attempts', 5)))) {   // Manuscript – Naicel: Security settings
            return;
        }

        event(new Lockout($this));
        $this->auditLockoutOnce();

        $seconds = RateLimiter::availableIn($this->throttleKey());
        $message = trans('auth.throttle', [
            'seconds' => $seconds,
            'minutes' => ceil($seconds / 60),
        ]);

        if ($this->expectsJson()) {
            throw new ThrottleRequestsException($message, null, [
                'Retry-After' => $seconds,
            ]);
        }

        throw ValidationException::withMessages([
            'email' => $message,
        ])->redirectTo(url('/').'#login');
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    /** Manuscript – Naicel (2026-10-08): how long a lockout lasts (Security settings; default 1 minute). */
    private static function lockoutSeconds(): int
    {
        return 60 * max(1, (int) \App\Support\SystemSettings::get('lockout_minutes', 1));
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
