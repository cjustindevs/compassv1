<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administrator two-factor setup: scan the QR code, confirm with a first code, keep the recovery
 * codes (shown once), make new recovery codes, or turn it off when the deployment does not require it.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    public function show(Request $request): View
    {
        // New recovery codes arrive here once, after the form redirects (so a reload never re-posts
        // the form or shows a "Method Not Allowed" page). They are gone after this page is shown.
        return $this->page($request, $request->session()->get('two_factor_new_codes'),
            $request->session()->get('two_factor_message'), (bool) $request->session()->get('two_factor_just_enabled'));
    }

    private function showCodes(array $codes, string $message, bool $justEnabled = false): RedirectResponse
    {
        return redirect()->route('admin.two-factor')
            ->with('two_factor_new_codes', $codes)
            ->with('two_factor_message', $message)
            ->with('two_factor_just_enabled', $justEnabled);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return redirect()->route('admin.two-factor');
        }
        $request->validate(['code' => 'required|string|max:12'], ['code.required' => 'Enter the 6-digit code from your app.']);
        $secret = $request->session()->get('two_factor_setup_secret');
        if (! $secret || ! $this->twoFactor->verify($secret, $request->input('code'), $user->id)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check that the app shows COMPASS and type its newest 6-digit code.']);
        }
        [$plain, $hashes] = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $hashes, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget('two_factor_setup_secret');
        app(AuditLogger::class)->record($user, 'two_factor_enabled', 'authentication', 'Two-factor sign-in turned on.', $request);

        return $this->showCodes($plain, 'Two-factor sign-in is on. Save your recovery codes now; they are shown only once.', true);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);
        $request->validate(['code' => 'required|string|max:12'], ['code.required' => 'Enter the 6-digit code from your app.']);
        if (! $this->twoFactor->verify($user->two_factor_secret, $request->input('code'), $user->id)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Use the newest 6-digit code in your app.']);
        }
        [$plain, $hashes] = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $hashes])->save();
        app(AuditLogger::class)->record($user, 'two_factor_recovery_codes_regenerated', 'authentication', 'New recovery codes created; the old ones no longer work.', $request);

        return $this->showCodes($plain, 'New recovery codes made. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);
        if ($this->twoFactor->requiredFor($user)) {
            throw ValidationException::withMessages(['disable' => 'Two-factor sign-in is required for Administrator accounts and cannot be turned off.']);
        }
        $request->validate(['password' => 'required|current_password', 'code' => 'required|string|max:12'],
            ['password.current_password' => 'That password is not right.']);
        if (! $this->twoFactor->verify($user->two_factor_secret, $request->input('code'), $user->id)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Use the newest 6-digit code in your app.']);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        app(AuditLogger::class)->record($user, 'two_factor_disabled', 'authentication', 'Two-factor sign-in turned off.', $request);

        return redirect()->route('admin.two-factor')->with('success', 'Two-factor sign-in is off.');
    }

    private function page(Request $request, ?array $newCodes = null, ?string $message = null, bool $justEnabled = false): View
    {
        $user = $request->user();
        $setup = null;
        if (! $user->hasTwoFactor()) {
            $secret = $request->session()->get('two_factor_setup_secret');
            if (! $secret) {
                $secret = $this->twoFactor->generateSecret();
                $request->session()->put('two_factor_setup_secret', $secret);
            }
            $setup = [
                'qr' => $this->twoFactor->qrSvg($this->twoFactor->otpauthUrl($user, $secret)),
                'key' => trim(chunk_split($secret, 4, ' ')),
            ];
        }

        $required = $this->twoFactor->requiredFor($user);
        // Required setup (and the recovery codes right after it) is a focused page without the Admin
        // sidebar and search, because no other Admin page opens until two-factor is on.
        $focused = $required && (! $user->hasTwoFactor() || $justEnabled);

        return view($focused ? 'admin.two-factor-setup' : 'admin.two-factor', [
            'admin' => $user,
            'enabled' => $user->hasTwoFactor(),
            'required' => $required,
            'setup' => $setup,
            'newCodes' => $newCodes,
            'codesLeft' => count($user->two_factor_recovery_codes ?? []),
            'message' => $message,
        ]);
    }
}
