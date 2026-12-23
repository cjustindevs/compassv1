<?php

namespace App\Services;

use App\Models\HelpSeeker;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;

/**
 * What an Administrator may see about the Identity Vault: whether it works, how many records it
 * holds, and who touched which pseudonymous record. It never selects or decrypts identity fields,
 * reasons, IP addresses or browser details.
 */
class IdentityVaultOverview
{
    public const ACTIONS = [
        'store' => 'Seeker submitted details',
        'release' => 'Released to a Professional',
        'read' => 'Professional opened released details',
        'fields_disclosed' => 'Fields shown to the Professional',
        'acknowledge' => 'Professional confirmed receipt',
        'emergency_read' => 'Emergency access',
        'emergency_review' => 'Emergency access reviewed',
        'retention_delete' => 'Erased at end of retention',
        'storage_self_test' => 'Storage check',
        'legacy_import' => 'Imported from an older record',
    ];

    /** Rows the storage check writes and removes again; they are not real records. */
    private const HEALTH_PREFIX = 'PS-HEALTH-';

    public function __construct(private IdentityVaultService $vault) {}

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $base = [
            'available' => false,
            'keySet' => $this->keySet(),
            'separateDatabase' => $this->separateDatabase(),
            'retentionDays' => DataRetention::days('identity_vault.retention_days'),
        ];
        if (! $this->vault->isAvailable()) {
            return $base;
        }

        $db = DB::connection('identity_vault');
        $now = now();
        $records = fn () => $db->table('idv_identities')->where('pseudo_id', 'not like', self::HEALTH_PREFIX.'%');
        $current = fn () => $records()->where('is_active', true)->where('data_expires_at', '>', $now);
        $lastCheck = $db->table('idv_access_logs')->where('action', 'storage_self_test')->whereIn('access_status', ['success', 'failed', 'denied'])
            ->orderByDesc('accessed_at')->orderByDesc('log_id')->first(['access_status', 'accessed_at']);
        $lastErase = $db->table('idv_access_logs')->where('action', 'retention_delete')->where('access_status', 'success')->max('accessed_at');

        return [
            ...$base,
            'available' => true,
            'stored' => $current()->count(),
            'released' => $current()->where('identity_released', true)->count(),
            'expiringSoon' => $current()->where('data_expires_at', '<=', $now->copy()->addDays(30))->count(),
            'awaitingErase' => $records()->where('is_active', true)->where('data_expires_at', '<=', $now)->count(),
            'erased' => $records()->where('is_active', false)->count(),
            'emergency' => $records()->where('emergency_override', true)->count(),
            'blocked30' => $db->table('idv_access_logs')->whereIn('access_status', ['denied', 'failed'])
                ->where('pseudo_id', 'not like', self::HEALTH_PREFIX.'%')->where('accessed_at', '>=', $now->copy()->subDays(30))->count(),
            'lastCheck' => $lastCheck ? ['ok' => $lastCheck->access_status === 'success', 'at' => CarbonImmutable::parse($lastCheck->accessed_at)] : null,
            'lastErase' => $lastErase ? CarbonImmutable::parse($lastErase) : null,
        ];
    }

    /**
     * Access events, newest first, metadata only. "attempted" rows are left out: every allowed
     * action writes one before its result, so showing both would list each event twice.
     * Seekers are shown by their alias, never their account name, so a pseudonymous record is
     * not linked to a person here.
     */
    public function history(string $show = 'all', int $perPage = 25): LengthAwarePaginator
    {
        if (! $this->vault->isAvailable()) {
            return new Paginator([], 0, $perPage);
        }
        $page = DB::connection('identity_vault')->table('idv_access_logs')
            ->whereIn('access_status', $show === 'problems' ? ['denied', 'failed'] : ['success', 'denied', 'failed'])
            ->orderByDesc('accessed_at')->orderByDesc('log_id')
            ->paginate($perPage, ['log_id', 'pseudo_id', 'accessed_by_user_id', 'accessed_by_role', 'action', 'access_status', 'accessed_at'])
            ->withQueryString();
        $ids = collect($page->items())->pluck('accessed_by_user_id')->filter()->unique()->map(fn ($id) => (int) $id);
        $names = User::whereIn('id', $ids)->where('role', '!=', 'seeker')->pluck('name', 'id');
        $aliases = HelpSeeker::whereIn('user_account_id', $ids)->pluck('generated_alias', 'user_account_id');

        return $page->through(fn ($row) => [
            'id' => $row->log_id,
            'at' => CarbonImmutable::parse($row->accessed_at),
            'who' => match (true) {
                ! $row->accessed_by_user_id => 'COMPASS (scheduled task)',
                $row->accessed_by_role === 'seeker' => $aliases[(int) $row->accessed_by_user_id] ?? 'Help Seeker',
                default => $names[(int) $row->accessed_by_user_id] ?? 'Removed account',
            },
            'role' => $row->accessed_by_role ? (User::ROLE_LABELS[$row->accessed_by_role] ?? ucfirst($row->accessed_by_role)) : null,
            'action' => self::ACTIONS[$row->action] ?? ucfirst(str_replace('_', ' ', $row->action)),
            'status' => $row->access_status,
            'record' => match (true) {
                str_starts_with($row->pseudo_id, self::HEALTH_PREFIX) => 'Test value',
                $row->pseudo_id === 'unresolved' => 'No record ID',
                default => $row->pseudo_id,
            },
        ]);
    }

    private function keySet(): bool
    {
        $key = config('identity_vault.key');
        $key = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        return is_string($key) && strlen($key) === 32;
    }

    private function separateDatabase(): bool
    {
        $vault = config('database.connections.identity_vault', []);
        $main = config('database.connections.'.config('database.default'), []);

        return ($vault['database'] ?? null) !== ($main['database'] ?? null) || ($vault['host'] ?? null) !== ($main['host'] ?? null);
    }
}
