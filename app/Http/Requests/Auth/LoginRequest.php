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
            'email' => ['required', 'string', 'max:255'],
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

        $credentials = $this->only('email', 'password');
        $credentials['is_active'] = true;
        $credentials['email'] = $this->normalizedLoginEmail();
        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());
            $admin = \App\Models\User::where('email',$credentials['email'])->where('role','admin')->first();
            if ($admin) {
                app(\App\Services\AuditLogger::class)->record($admin,\App\Services\AuditLogger::ADMIN_LOGIN_FAILED,'authentication','Administrator sign-in failed.',$this);
                app(\App\Services\AdminSignInAlerts::class)->failed($admin, 'password');
            }

            // A staff account request that is not approved yet gets a clear answer, but only when the
            // password is right, so the message never reveals which emails asked for an account.
            $requested = \App\Models\User::where('email', $credentials['email'])->whereIn('approval_status', ['pending', 'rejected'])->first();
            if ($requested && \Illuminate\Support\Facades\Hash::check((string) $credentials['password'], $requested->password)) {
                throw ValidationException::withMessages(['email' => $requested->approval_status === 'pending'
                    ? 'Your account request is waiting for an Administrator to approve it. We will email you once it is approved.'
                    : 'Your account request was not approved. Contact the COMPASS Administrator if you think this is a mistake.']);
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // The "Administrator signed in" audit entry is written by LoginCompletion, after the
        // authenticator code when two-factor is on.
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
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
        return Str::transliterate(Str::lower($this->normalizedLoginEmail()).'|'.$this->ip());
    }

    /**
     * Use the existing nickname mapping for both authentication and throttling.
     * Preserve the spelling of other emails for existing staff accounts.
     */
    private function normalizedLoginEmail(): string
    {
        $email = trim((string) $this->input('email', ''));

        if (str_ends_with(strtolower($email), '@compasslocal')) {
            return strtolower(substr($email, 0, -strlen('@compasslocal'))).'@compass.local';
        }

        if (! str_contains($email, '@')) {
            return strtolower($email).'@compass.local';
        }

        return $email;
    }
}
