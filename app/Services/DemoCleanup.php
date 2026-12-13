<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * After the defense: remove the synthetic defense batch and close the demo/test accounts.
 *
 * - The defense batch is removed by the exact record IDs saved in its import audit entry,
 *   children first, in one transaction. Nothing else is deleted.
 * - Demo and test accounts (the seeded addresses and the reserved example.com, example.test and
 *   compass.local domains) are deactivated, given a random password and signed out. They are not
 *   deleted, because real Seekers may have sessions with a demo Helper and deleting the account
 *   would take those records with it.
 */
class DemoCleanup
{
    public const DEMO_DOMAINS = ['example.com', 'example.test', 'compass.local'];

    /** Seeded demo accounts on the institutional domain, listed one by one so real accounts are never matched. */
    public const DEMO_EMAILS = [
        'adviser@compass.edu.ph', 'adviser2@compass.edu.ph', 'juan@compass.edu.ph', 'kai@compass.edu.ph',
        'luna@compass.edu.ph', 'marco@compass.edu.ph', 'maria@compass.edu.ph', 'maya@compass.edu.ph',
        'moderator@compass.edu.ph', 'noel@compass.edu.ph', 'professional@compass.edu.ph', 'rina@compass.edu.ph',
        'sasha@compass.edu.ph', 'seeker@compass.edu.ph', 'helper@compass.edu.ph', 'tara@compass.edu.ph', 'theo@compass.edu.ph',
    ];

    public function __construct(private DefenseDemoData $demo, private AuditLogger $audit)
    {
    }

    /** @return Collection<int, User> demo/test accounts that are still active */
    public function accounts(): Collection
    {
        return User::query()->where('is_active', true)
            ->where(function ($q) {
                $q->whereIn(DB::raw('lower(email)'), self::DEMO_EMAILS);
                foreach (self::DEMO_DOMAINS as $domain) {
                    $q->orWhere(DB::raw('lower(email)'), 'like', '%@'.$domain);
                }
            })
            ->orderBy('role')->orderBy('email')->get(['id', 'name', 'email', 'role']);
    }

    /** @return array<string, list<int|string>> remaining defense-batch record IDs by table, in creation order */
    public function batch(): array
    {
        $manifest = $this->demo->existing()?->metadata['record_ids'] ?? [];
        $left = [];
        foreach ($manifest as $table => $ids) {
            $found = DB::table($table)->whereIn('id', $ids)->pluck('id')->all();
            if ($found) {
                $left[$table] = $found;
            }
        }

        return $left;
    }

    /** @return array{batch: array<string, int>, accounts: Collection<int, User>} */
    public function preview(): array
    {
        return ['batch' => array_map('count', $this->batch()), 'accounts' => $this->accounts()];
    }

    /** True when at least one active Administrator would remain after the demo accounts close. */
    public function adminRemains(): bool
    {
        return User::where('role', 'admin')->where('is_active', true)
            ->whereNotIn('id', $this->accounts()->pluck('id'))->exists();
    }

    /** @return array{batch: array<string, int>, accounts: int} */
    public function apply(): array
    {
        if (! $this->adminRemains()) {
            throw new RuntimeException('Every active Administrator is a demo account. Create your own Administrator account first.');
        }

        return DB::transaction(function () {
            // The showcase history goes too; its accounts are on the demo domain and are closed below.
            $removed = app(ShowcaseData::class)->remove(false);
            // Children were created after their parents, so remove the tables in reverse order.
            foreach (array_reverse($this->batch(), true) as $table => $ids) {
                $removed[$table] = ($removed[$table] ?? 0) + DB::table($table)->whereIn('id', $ids)->delete();
            }

            $accounts = $this->accounts();
            foreach ($accounts as $account) {
                User::whereKey($account->id)->update([
                    'is_active' => false,
                    'password' => Hash::make(Str::random(64)),
                    'remember_token' => null,
                ]);
            }
            if ($accounts->isNotEmpty() && config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                    ->whereIn('user_id', $accounts->pluck('id'))->delete();
            }

            $this->audit->record(null, 'demo_data_removed', 'demo_data',
                'Demo cleanup: removed '.array_sum($removed).' defense demo records and deactivated '.$accounts->count().' demo/test '.Str::plural('account', $accounts->count()).'.');

            return ['batch' => $removed, 'accounts' => $accounts->count()];
        });
    }
}
