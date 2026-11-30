<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminSignInAlerts;
use App\Services\AuditLogger;
use App\Services\LoginCompletion;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Second sign-in step: the 6-digit code from the authenticator app, or a one-time recovery code. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login')->withErrors(['email' => 'Sign in again to continue.']);
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'The sign-in took too long. Sign in again.']);
        }
        $data = $request->validate([
            'code' => 'nullable|string|max:12',
            'recovery_code' => 'nullable|string|max:20',
        ]);

        $key = 'two-factor-challenge:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many tries. Wait '.RateLimiter::availableIn($key).' seconds and try again.']);
        }

        $usedRecovery = false;
        if (filled($data['recovery_code'] ?? null)) {
            $passed = $usedRecovery = $twoFactor->useRecoveryCode($user, $data['recovery_code']);
        } else {
            $passed = filled($data['code'] ?? null) && $twoFactor->verify($user->two_factor_secret, $data['code'], $user->id);
        }

        if (! $passed) {
            RateLimiter::hit($key, 60);
            app(AuditLogger::class)->record($user, 'two_factor_failed', 'authentication', 'Wrong authenticator or recovery code at sign-in.', $request);
            if ($user->role === 'admin') {
                app(AdminSignInAlerts::class)->failed($user, 'code');
            }
            throw ValidationException::withMessages([filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code' => filled($data['recovery_code'] ?? null)
                ? 'That recovery code is not valid or was already used.'
                : 'That code is not right. Use the newest 6-digit code in your authenticator app.']);
        }

        RateLimiter::clear($key);
        $pending = $request->session()->pull('login.two_factor');
        Auth::guard('web')->loginUsingId($user->id, (bool) ($pending['remember'] ?? false));
        $request->session()->regenerate();
        app(AdminSignInAlerts::class)->clear($user);
        app(AuditLogger::class)->record($user, $usedRecovery ? 'two_factor_recovery_code_used' : 'two_factor_passed', 'authentication',
            $usedRecovery ? 'Signed in with a recovery code ('.count($user->fresh()->two_factor_recovery_codes ?? []).' left).' : 'Authenticator code accepted at sign-in.', $request);

        $response = app(LoginCompletion::class)->complete($request, $user->fresh());
        if ($usedRecovery && count($user->fresh()->two_factor_recovery_codes ?? []) <= 2) {
            $response->with('warning', 'You have few recovery codes left. Make new ones in Settings → Two-factor sign-in.');
        }

        return $response;
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('login.two_factor');
        if (! $pending || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('login.two_factor');

            return null;
        }
        $user = User::whereKey($pending['id'] ?? 0)->where('is_active', true)->first();

        return $user && $user->hasTwoFactor() ? $user : null;
    }
}
