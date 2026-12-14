<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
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

        $identifier = $this->input('email');
        $password = $this->input('password');
        $remember = $this->boolean('remember');

        $user = null;
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $user = \App\Models\User::where('email', $identifier)->first();
        } else {
            // Same matching as checkout's account lookup: a customer who ordered as 01712… must get
            // in typing +8801712… (and the other way round), and older accounts may hold 8801… / +8801….
            $digits = preg_replace('/[^0-9]/', '', normalize_digits($identifier));
            $local = \App\Support\PhoneValidator::normalize($identifier) ?? $digits;
            $variants = array_values(array_unique(array_filter([$digits, $local, '88' . $local, '+88' . $local, ltrim($local, '0')])));
            $user = $digits === '' ? null : \App\Models\User::whereIn('phone', $variants)->orderBy('id')->first();
        }

        if (! $user || ! \Illuminate\Support\Facades\Hash::check($password, $user->getAuthPassword())) {
            RateLimiter::hit($this->throttleKey(), (int) setting('login_lockout_minutes', 15) * 60);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // an account switched off in Admin → Users must not sign in
        if (! ($user->is_active ?? true)) {
            throw ValidationException::withMessages([
                'email' => 'This account has been disabled. Please contact the shop.',
            ]);
        }

        // Staff stay signed in for the admin idle window (Settings → Security, default 24 h) even
        // though the session itself lasts only SESSION_LIFETIME: the remember cookie bridges the
        // gap, and AdminIdleLogout ends it once the panel hasn't been used for that long.
        if (\App\Http\Middleware\AdminIdleLogout::hours() > 0 && $user->canAccessAdmin()) {
            $remember = true;
        }

        // The global toggle is a true kill switch: even an account that already
        // completed 2FA setup skips the challenge while it's off, not just accounts
        // that never set it up — otherwise turning it "off" would silently do nothing
        // for anyone who'd already confirmed 2FA before.
        if (setting('two_factor_enabled', '1') === '1' && $user->hasTwoFactorEnabled()) {
            // Password verified but 2FA still required — stash a short-lived pending-login
            // marker instead of fully authenticating, so the session has no access yet.
            session([
                '2fa_pending_user_id' => $user->id,
                '2fa_pending_remember' => $remember,
            ]);
            RateLimiter::clear($this->throttleKey());
            return;
        }

        \Illuminate\Support\Facades\Auth::login($user, $remember);
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), (int) setting('login_max_attempts', 5))) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
