<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\Session;
use App\Models\StaffAgreementAcceptance;
use App\Models\StaffAgreementDecision;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The staff confidentiality agreement. Its text is set by an Administrator on System configuration (the
 * P-DAF Volunteer Agreement is loaded on deploy when none is set); until then nobody is asked. Each staff
 * member accepts a version once, a changed text is a new version, and a password reset asks again.
 * Every accept and decline is kept as history.
 */
class StaffAgreement
{
    public const SETTING = 'staff.agreement_text';

    public const ROLES = ['helper', 'moderator', 'adviser', 'professional'];

    public const DEFAULT_TEXT = 'agreements/pdaf-volunteer-agreement.md';

    public const ROLE_NAMES = ['helper' => 'Helper', 'moderator' => 'Moderator', 'adviser' => 'Adviser', 'professional' => 'Professional'];

    public const REASONS = [
        'new' => 'Please read it before you start. Every COMPASS staff member accepts it.',
        'password_reset' => 'Asked again because your password was reset.',
        'updated' => 'Asked again because the agreement was updated.',
        'declined_before' => 'Asked again because you did not accept it last time.',
    ];

    public function text(): ?string
    {
        $text = trim((string) SystemSetting::get(self::SETTING, ''));

        return $text === '' ? null : $text;
    }

    public function version(): ?string
    {
        $text = $this->text();

        return $text === null ? null : hash('sha256', $text);
    }

    /** The text with headings and bold. Any HTML in it is shown as text and never run. */
    public function html(): ?HtmlString
    {
        $text = $this->text();

        return $text === null ? null : new HtmlString(Str::markdown($text, [
            'html_input' => 'escape', 'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]));
    }

    public function needsAcceptance(?User $user): bool
    {
        if (! $user || ! $user->is_active || ! in_array($user->role, self::ROLES, true)) return false;
        $version = $this->version();

        return $version !== null && ! $this->accepted($user, $version);
    }

    /** Why the person is being asked now (a key of REASONS). */
    public function reason(User $user): string
    {
        if ($user->staff_agreement_due_at && $user->staff_agreement_due_reason === 'password_reset') return 'password_reset';
        $last = StaffAgreementDecision::where('user_account_id', $user->id)->latest('decided_at')->latest('id')->first();
        if ($last?->decision === StaffAgreementDecision::DECLINED && $last->version === $this->version()) return 'declined_before';

        return StaffAgreementAcceptance::where('user_account_id', $user->id)->exists() ? 'updated' : 'new';
    }

    /** A password reset asks a staff member to accept the agreement again at their next sign-in. */
    public function requireAgain(User $user, string $reason = 'password_reset'): void
    {
        if (! in_array($user->role, self::ROLES, true)) return;
        $user->forceFill(['staff_agreement_due_at' => now(), 'staff_agreement_due_reason' => $reason])->saveQuietly();
        AuditLog::create(['user_account_id' => $user->id, 'action' => 'staff_agreement_reconfirm_required', 'module' => 'staff_agreement',
            'description' => 'The confidentiality agreement will be asked again ('.str_replace('_', ' ', $reason).').',
            'target_type' => 'users', 'target_id' => $user->id, 'outcome' => 'success', 'metadata' => ['reason' => $reason]]);
    }

    /**
     * Record that the user accepted the version they were shown. Returns false, recording nothing, when the
     * text changed after the page was opened, so nobody is recorded as accepting terms they never saw.
     */
    public function accept(User $user, Request $request, string $shownVersion): bool
    {
        $version = $this->version();
        if ($version === null) return true;
        if (! hash_equals($version, $shownVersion)) return false;
        if ($this->accepted($user, $version)) return true;
        $reason = $this->reason($user);
        $row = ['accepted_at' => now(), 'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000), 'updated_at' => now()];
        // Insert-or-ignore: a double-click's second request skips the duplicate without an error (which on PostgreSQL
        // would also break any transaction around it), and only the request that saved the row records history.
        $clear = ['staff_agreement_due_at' => null, 'staff_agreement_due_reason' => null];
        $saved = StaffAgreementAcceptance::query()->insertOrIgnore($row + ['user_account_id' => $user->id, 'version' => $version, 'created_at' => now()]);
        if ($saved === 0) {
            // Accepting the same version again after a password reset. Clearing the request is the guard: only one of
            // two racing requests clears it, and only that one moves the acceptance date on and records history.
            if (User::whereKey($user->id)->whereNotNull('staff_agreement_due_at')->update($clear) === 0) {
                return true;
            }
            StaffAgreementAcceptance::where('user_account_id', $user->id)->where('version', $version)->update($row);
        } else {
            User::whereKey($user->id)->update($clear);
        }
        $user->forceFill($clear)->syncOriginalAttributes(array_keys($clear));
        $this->decide($user, $request, $version, StaffAgreementDecision::ACCEPTED, $reason);
        $this->audit($user, 'staff_agreement_accepted', 'Accepted the staff confidentiality agreement.', ['version' => $version, 'reason' => $reason], $request);
        Notification::create(['user_account_id' => $user->id, 'title' => 'Confidentiality agreement accepted',
            'message' => 'You accepted the confidentiality agreement on '.now()->timezone('Asia/Manila')->format('M j, Y, g:i A').' (Philippine Time). You can read it anytime in Settings.',
            'notification_type' => 'system', 'status' => 'unread', 'link' => route('staff-agreement.view', [], false)]);

        return true;
    }

    /**
     * Record that the user did not accept the version they were shown and tell the Administrators. The caller signs
     * them out. Returns false when the text changed after the page was opened.
     */
    public function decline(User $user, Request $request, string $shownVersion): bool
    {
        $version = $this->version();
        if ($version === null || ! hash_equals($version, $shownVersion)) return false;
        if ($user->role === 'helper' && $user->helper && Session::where('helper_id', $user->helper->id)->where('session_status', 'active')->exists()) {
            throw ValidationException::withMessages(['decision' => 'You have a live session. Finish it first; you can decide about the agreement afterwards.']);
        }
        $reason = $this->reason($user);
        $this->decide($user, $request, $version, StaffAgreementDecision::DECLINED, $reason);
        $this->audit($user, 'staff_agreement_declined', 'Did not accept the staff confidentiality agreement and was signed out.', ['version' => $version, 'reason' => $reason], $request);
        $role = self::ROLE_NAMES[$user->role] ?? ucfirst($user->role);
        foreach (User::where('role', 'admin')->where('is_active', true)->get() as $admin) {
            Notification::create(['user_account_id' => $admin->id, 'title' => 'Confidentiality agreement not accepted',
                'message' => $user->name.' ('.$role.') did not accept the confidentiality agreement and was signed out. Their account is still active; they are asked again at their next sign-in.',
                'notification_type' => 'system', 'status' => 'unread', 'link' => route('admin.configuration', [], false).'#config-agreement-title']);
        }

        return true;
    }

    public function save(string $text, ?User $admin, ?Request $request = null): void
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === ($this->text() ?? '')) return;
        SystemSetting::put(self::SETTING, $text === '' ? null : $text);
        $this->audit($admin, 'staff_agreement_changed', $text === ''
            ? 'Removed the staff confidentiality agreement; staff are no longer asked to accept it.'
            : 'Changed the staff confidentiality agreement; staff accept the new version.', ['version' => $this->version()], $request ?? request());
    }

    /** Puts the P-DAF Volunteer Agreement in place when no agreement text is set. Returns whether it was loaded. */
    public function loadDefault(): bool
    {
        if ($this->text() !== null) return false;
        $this->save((string) file_get_contents(resource_path(self::DEFAULT_TEXT)), null);

        return true;
    }

    /** @return array{accepted: int, staff: int} */
    public function progress(): array
    {
        $version = $this->version();
        $staff = User::whereIn('role', self::ROLES)->where('is_active', true);
        if ($version === null) return ['staff' => (clone $staff)->count(), 'accepted' => 0];

        return [
            'staff' => (clone $staff)->count(),
            'accepted' => (clone $staff)->get()->reject(fn (User $user) => $this->needsAcceptance($user))->count(),
        ];
    }

    /**
     * Every active staff member and where they stand on the current version: declined first, then not yet decided,
     * then accepted. @return Collection<int, array{name: string, role: string, status: string, date: ?\Carbon\Carbon}>
     */
    public function statusList(): Collection
    {
        $version = $this->version();
        if ($version === null) return collect();
        $staff = User::whereIn('role', self::ROLES)->where('is_active', true)->orderBy('name')->get();
        $decisions = StaffAgreementDecision::whereIn('user_account_id', $staff->pluck('id'))->where('version', $version)
            ->orderBy('decided_at')->orderBy('id')->get()->keyBy('user_account_id');
        $order = ['declined' => 0, 'waiting' => 1, 'accepted' => 2];

        return $staff->map(function (User $user) use ($decisions) {
            $last = $decisions->get($user->id);
            $status = ! $this->needsAcceptance($user) ? 'accepted' : ($last?->decision === StaffAgreementDecision::DECLINED ? 'declined' : 'waiting');

            return ['name' => $user->name, 'role' => self::ROLE_NAMES[$user->role] ?? ucfirst($user->role), 'status' => $status,
                'date' => $status === 'waiting' ? null : $last?->decided_at];
        })->sortBy(fn ($row) => $order[$row['status']])->values();
    }

    /** The person's own decisions, newest first. */
    public function history(User $user, int $limit = 10): Collection
    {
        return StaffAgreementDecision::where('user_account_id', $user->id)->latest('decided_at')->latest('id')->limit($limit)->get();
    }

    private function accepted(User $user, string $version): bool
    {
        // A password reset (staff_agreement_due_at) asks again until the person accepts, which clears it.
        return ! $user->staff_agreement_due_at
            && StaffAgreementAcceptance::where('user_account_id', $user->id)->where('version', $version)->exists();
    }

    private function decide(User $user, Request $request, string $version, string $decision, string $reason): void
    {
        StaffAgreementDecision::create(['user_account_id' => $user->id, 'version' => $version, 'decision' => $decision, 'reason' => $reason,
            'decided_at' => now(), 'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000)]);
    }

    private function audit(?User $actor, string $action, string $description, array $metadata, Request $request): void
    {
        AuditLog::create(['user_account_id' => $actor?->id, 'action' => $action, 'module' => 'staff_agreement',
            'description' => $description, 'target_type' => 'system_settings', 'outcome' => 'success', 'metadata' => $metadata,
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000)]);
    }
}
