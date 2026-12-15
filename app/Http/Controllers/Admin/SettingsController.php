<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ActiveSessionCatalog;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    private const ACCOUNT_BOOLEAN_PREFERENCES = [
        'email_notifications',
        'show_email',
        'allow_data_research',
    ];

    /**
     * Display the current administrator's personal workspace settings.
     */
    public function index(Request $request, ActiveSessionCatalog $sessionCatalog): View
    {
        $sessionLoadFailed = false;

        try {
            $activeSessions = $sessionCatalog->sessions($request, $request->user());
        } catch (Throwable $exception) {
            report($exception);
            $sessionLoadFailed = true;
            $activeSessions = collect([$sessionCatalog->currentSession($request)]);
        }

        $passwordChangedAt = AuditLog::query()
            ->where('user_account_id', $request->user()->getKey())
            ->where('action', AuditLogger::PASSWORD_CHANGED)
            ->latest('created_at')
            ->value('created_at');

        return view('admin.settings.index', [
            'admin' => $request->user(),
            'activeSessions' => $activeSessions,
            'sessionLoadFailed' => $sessionLoadFailed,
            'passwordChangedLabel' => $passwordChangedAt
                ? 'Last changed '.CarbonImmutable::parse($passwordChangedAt)->diffForHumans()
                : 'Last change date unavailable',
            'twoFactorEnabled' => $request->user()->hasTwoFactor(),
            'twoFactorRequired' => app(\App\Services\TwoFactorService::class)->requiredFor($request->user()),
            'emergencySmsAvailable' => false,
            'interfaceLanguage' => 'English',
        ]);
    }

    /**
     * Sign this Administrator out everywhere except the device in use (for example a lost laptop or a
     * session someone else may have). Needs the current password. API tokens are signed out too.
     */
    public function signOutOtherSessions(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validateWithBag('signOutSessions', ['current_password' => ['required', 'current_password']]);
        $removed = app(\App\Services\LoginSessionService::class)->revokeOthers($request->user(), $request->session()->getId());
        $audit->record($request->user(), 'admin_sessions_signed_out', 'security',
            'Administrator signed out '.$removed.' other '.($removed === 1 ? 'session' : 'sessions').'.', $request);

        return redirect()->route('admin.settings')->with('profile_status', $removed
            ? 'Signed out of '.$removed.' other '.($removed === 1 ? 'session' : 'sessions').'. Only this device is signed in now.'
            : 'No other sessions were signed in. Only this device is signed in.');
    }

    /**
     * Update the Administrator's own name and email. Changing the email needs the current password.
     */
    public function updateProfile(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);
        $emailChanged = $request->input('email') !== strtolower((string) $user->email);
        $data = $request->validateWithBag('updateProfile', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->getKey())],
            'current_password' => [Rule::requiredIf($emailChanged), 'nullable', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Enter your current password to change your email address.',
            'current_password.current_password' => 'The current password is incorrect.',
        ]);

        $changes = [];
        if ($data['name'] !== $user->name) {
            $user->name = $data['name'];
            $changes[] = 'name';
        }
        if ($emailChanged) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
            $changes[] = 'email address';
        }
        $back = redirect()->to(route('admin.settings').'#settings-profile');
        if (! $changes) {
            return $back->with('profile_status', 'No changes to save.');
        }

        $user->save();
        $audit->record($user, 'admin_profile_updated', 'settings', 'Administrator changed their own '.implode(' and ', $changes).'.', $request, $user);

        return $back->with('profile_status', 'Profile saved.');
    }

    /**
     * Persist one supported account-level boolean preference immediately.
     */
    public function updatePreference(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'setting' => ['required', 'string', Rule::in(self::ACCOUNT_BOOLEAN_PREFERENCES)],
            'enabled' => ['required', 'boolean'],
        ]);

        $request->user()->forceFill([
            $validated['setting'] => $validated['enabled'],
        ])->save();

        return response()->json([
            'saved' => true,
            'setting' => $validated['setting'],
            'enabled' => (bool) $validated['enabled'],
        ]);
    }
}
