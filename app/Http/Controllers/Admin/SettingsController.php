<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ActiveSessionCatalog;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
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
            'referralTurnaroundDays' => app(\App\Services\ReferralAging::class)->turnaroundDays(),
            'interfaceLanguage' => 'English',
        ]);
    }

    /** Program rules that apply to everyone (Referral Aging turnaround period). */
    public function updateProgram(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'referral_turnaround_days' => ['required', 'integer', 'min:'.\App\Services\ReferralAging::MIN_DAYS, 'max:'.\App\Services\ReferralAging::MAX_DAYS],
        ], ['referral_turnaround_days.*' => 'Enter a whole number of days from '.\App\Services\ReferralAging::MIN_DAYS.' to '.\App\Services\ReferralAging::MAX_DAYS.'.']);
        $before = app(\App\Services\ReferralAging::class)->turnaroundDays();
        \App\Models\SystemSetting::put(\App\Services\ReferralAging::SETTING, (int) $data['referral_turnaround_days']);
        \App\Services\SupportAudit::record('program_setting_changed', $request->user(), [
            'setting' => \App\Services\ReferralAging::SETTING, 'from' => $before, 'to' => (int) $data['referral_turnaround_days'],
        ]);

        return redirect()->to(route('admin.settings').'#settings-program')->with('program_status', 'Referral turnaround period saved.');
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
