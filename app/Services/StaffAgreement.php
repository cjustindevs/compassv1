<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\StaffAgreementAcceptance;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The staff confidentiality agreement. Its text is set by an Administrator on
 * System configuration; until then nobody is asked. Each staff member accepts
 * a version once, and a changed text is a new version.
 */
class StaffAgreement
{
    public const SETTING = 'staff.agreement_text';

    public const ROLES = ['helper', 'moderator', 'adviser', 'professional'];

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

    public function needsAcceptance(?User $user): bool
    {
        if (! $user || ! $user->is_active || ! in_array($user->role, self::ROLES, true)) return false;
        $version = $this->version();

        return $version !== null && ! $this->accepted($user, $version);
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
        // Insert-or-ignore: a double-click's second request skips the duplicate without an error (which on PostgreSQL
        // would also break any transaction around it), and only the request that saved the row records the audit entry.
        $saved = StaffAgreementAcceptance::query()->insertOrIgnore(['user_account_id' => $user->id, 'version' => $version, 'accepted_at' => now(),
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000), 'created_at' => now(), 'updated_at' => now()]);
        if ($saved === 0) {
            return true;
        }
        $this->audit($user, 'staff_agreement_accepted', 'Accepted the staff confidentiality agreement.', ['version' => $version], $request);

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

    /** @return array{accepted: int, staff: int} */
    public function progress(): array
    {
        $version = $this->version();
        $staff = User::whereIn('role', self::ROLES)->where('is_active', true);

        return [
            'staff' => (clone $staff)->count(),
            'accepted' => $version === null ? 0 : (clone $staff)->whereIn('id', StaffAgreementAcceptance::where('version', $version)->select('user_account_id'))->count(),
        ];
    }

    private function accepted(User $user, string $version): bool
    {
        return StaffAgreementAcceptance::where('user_account_id', $user->id)->where('version', $version)->exists();
    }

    private function audit(?User $actor, string $action, string $description, array $metadata, Request $request): void
    {
        AuditLog::create(['user_account_id' => $actor?->id, 'action' => $action, 'module' => 'staff_agreement',
            'description' => $description, 'target_type' => 'system_settings', 'outcome' => 'success', 'metadata' => $metadata,
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000)]);
    }
}
