<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The last part of every sign-in (after the password, and after the authenticator code when
 * two-factor is on): one active device per account, the Administrator sign-in audit, and the
 * role's home page.
 */
class LoginCompletion
{
    public function complete(Request $request, User $user): RedirectResponse
    {
        if (! app(LoginSessionService::class)->reserve($user, $request->session()->getId(), $request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => LoginSessionService::DEVICE_MESSAGE]);
        }

        if ($user->role === 'admin') {
            app(AuditLogger::class)->record($user, AuditLogger::ADMIN_LOGIN_SUCCEEDED, 'authentication', 'Administrator signed in.', $request);
            $request->session()->put('admin_last_activity', now()->timestamp);
        }

        $redirectTo = match ($user->role) {
            'admin' => route('admin.dashboard'),
            'adviser' => route('adviser.dashboard'),
            'helper' => route('helper.dashboard'),
            'moderator' => route('moderator.dashboard'),
            'professional' => route('professional.dashboard'),
            // Seekers go straight to the request page; it forwards to an open request or chat.
            default => route('request.screening'),
        };

        // A remembered two-factor setup address (from a tab reloaded while signed out) is not a place
        // to return to: once signed in with two-factor, the admin goes to the dashboard instead.
        $intendedPath = (string) parse_url((string) $request->session()->get('url.intended', ''), PHP_URL_PATH);
        if (str_starts_with($intendedPath, '/admin/two-factor')) {
            $request->session()->forget('url.intended');
        }

        if ($user->role === 'moderator') {
            $request->session()->forget('url.intended');

            return redirect($redirectTo);
        }

        return redirect()->intended($redirectTo);
    }
}
