<?php

namespace App\Services;

use App\Models\SeekerRequestDraft;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The cleanup rules behind Admin > Data Retention. Each rule finds records past their keeping
 * period, blanks the sensitive fields, then deletes the rows (Identity Vault records are erased
 * in place so the vault history keeps who used them and when). Every run updates
 * data_retention_status; runs that remove something are written to the Audit Logs.
 */
class DataRetention
{
    /** Runs every minute on short-lived technical data, so automatic runs are not audited. */
    private const QUIET = ['voice_signals', 'health_samples'];

    private const NOUNS = [
        'seeker_drafts' => ['unsent request draft', 'unsent request drafts'],
        'voice_signals' => ['voice call connection message', 'voice call connection messages'],
        'sign_in_sessions' => ['expired sign-in', 'expired sign-ins'],
        'password_resets' => ['password reset link', 'password reset links'],
        'identity_vault' => ['Identity Vault record', 'Identity Vault records'],
        'voice_recordings' => ['voice call recording', 'voice call recordings'],
        'health_samples' => ['System Health check', 'System Health checks'],
    ];

    public function __construct(private AuditLogger $audit, private IdentityVaultService $vault)
    {
    }

    /**
     * Panel, Dec 23: nothing is kept for less than this many days, and no setting can lower it. Voice call
     * connection messages and password reset links are the only exceptions, kept short for security.
     */
    public const MIN_DAYS = 30;

    /** A keeping period in days from config, never below MIN_DAYS. */
    public static function days(string $configKey, int $default = 365): int
    {
        return max(self::MIN_DAYS, (int) config($configKey, $default));
    }

    /** @return array<string, array{label: string, what: string, kept: string, why: string, when: string}> */
    public function definitions(): array
    {
        $rules = [
            'seeker_drafts' => [
                'label' => 'Unsent request drafts',
                'what' => 'Answers a Help Seeker started in the request form but did not send.',
                'kept' => SeekerRequestDraft::RETENTION_DAYS.' days after they were last saved',
                'why' => 'A month gives a Seeker time to come back and finish, even in a busy school month. A draft left longer is rarely finished, and private answers should not stay longer than needed.',
                'when' => 'Every hour',
            ],
            'voice_signals' => [
                'label' => 'Voice call connection messages',
                'what' => 'Short messages that let two browsers start a voice call. They never hold audio or chat.',
                'kept' => '2 minutes',
                'why' => 'Kept short for security. They are only needed for the seconds it takes to connect a call; keeping them longer adds nothing and leaves call details lying around.',
                'when' => 'Every minute',
            ],
        ];
        if ($this->sessionsInDatabase()) {
            $rules['sign_in_sessions'] = [
                'label' => 'Expired sign-ins',
                'what' => 'Sign-ins that timed out after '.$this->duration((int) config('session.lifetime', 120)).' without activity, with their IP address and browser name. Signing out ends a sign-in at once, as before.',
                'kept' => self::MIN_DAYS.' days after the last activity',
                'why' => 'A month lets an Administrator look into a sign-in someone reports as suspicious. An expired sign-in cannot be used to get back in.',
                'when' => 'Every day',
            ];
        }
        $rules['password_resets'] = [
            'label' => 'Password reset links',
            'what' => 'Links sent by email to set or reset a password.',
            'kept' => $this->duration($this->resetMinutes()).' after they are sent',
            'why' => 'Kept short for security. A reset link opens the account, so it stops working and is removed soon after it is sent. A new link can be requested anytime.',
            'when' => 'Every day',
        ];
        $rules['identity_vault'] = [
            'label' => 'Identity Vault records',
            'what' => "Seekers' real names and contact details shared for a referral. The vault history keeps who used a record and when, without the details.",
            'kept' => self::days('identity_vault.retention_days').' days, then the details are erased',
            'why' => "A full year covers a referral's appointments and follow-up through the school year. After that the real name is erased and the case keeps only the alias.",
            'when' => 'Every day',
        ];
        $rules['voice_recordings'] = [
            'label' => 'Voice call recordings',
            'what' => 'Encrypted recordings of voice sessions, kept for supervision and review. The record that a recording existed stays, without the audio.',
            'kept' => self::days('voice.recording.retention_days').' days, then the audio is deleted',
            'why' => 'A full year covers supervision, evaluation and any complaint review in the school year. The audio stays encrypted while it is kept.',
            'when' => 'Every day',
        ];
        $rules['health_samples'] = [
            'label' => 'System Health checks',
            'what' => 'The 5-minute checks behind the availability figures. No personal data.',
            'kept' => AvailabilityHistory::KEEP_DAYS.' days',
            'why' => 'The availability figures cover the last month, so older checks are not needed. They hold no personal data.',
            'when' => 'Every day',
        ];

        return $rules;
    }

    /** How many records are past their keeping period now; null when the rule cannot be checked. */
    public function due(string $rule): ?int
    {
        try {
            return match ($rule) {
                'seeker_drafts' => DB::table('seeker_request_drafts')->where($this->dueFilter($rule))->count(),
                'voice_signals' => DB::table('voice_signals')->where($this->dueFilter($rule))->count(),
                'sign_in_sessions' => $this->sessionsInDatabase() ? DB::connection(config('session.connection'))->table($this->sessionTable())->where($this->dueFilter($rule))->count() : null,
                'password_resets' => DB::table($this->resetTable())->where($this->dueFilter($rule))->count(),
                'identity_vault' => $this->vault->isAvailable() ? DB::connection('identity_vault')->table('idv_identities')->where($this->dueFilter($rule))->count() : null,
                'health_samples' => DB::table('health_samples')->where($this->dueFilter($rule))->count(),
                'voice_recordings' => app(VoiceRecordingService::class)->dueForDeletion(),
            };
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Run one rule. $by is the Administrator for a manual run, null for the schedule.
     * A failure is remembered on the rule and thrown again.
     */
    public function run(string $rule, ?User $by = null, bool $audit = true): int
    {
        abort_unless(isset(self::NOUNS[$rule]), 404);
        try {
            $removed = match ($rule) {
                'seeker_drafts' => $this->erase(null, 'seeker_request_drafts', $this->dueFilter($rule), ['payload' => '']),
                'voice_signals' => $this->erase(null, 'voice_signals', $this->dueFilter($rule), ['payload' => '']),
                'sign_in_sessions' => $this->sessionsInDatabase()
                    ? $this->erase(config('session.connection'), $this->sessionTable(), $this->dueFilter($rule), ['payload' => '', 'ip_address' => null, 'user_agent' => null])
                    : 0,
                'password_resets' => $this->erase(null, $this->resetTable(), $this->dueFilter($rule), ['token' => ''], 'email'),
                'identity_vault' => $this->vault->isAvailable() ? $this->vault->purgeExpired() : throw new \RuntimeException('identity_vault_not_connected'),
                'health_samples' => $this->erase(null, 'health_samples', $this->dueFilter($rule), []),
                'voice_recordings' => app(VoiceRecordingService::class)->purgeExpired(),
            };
        } catch (Throwable $e) {
            $this->remember($rule, 0, $by, $e->getMessage() === 'identity_vault_not_connected' ? 'not_connected' : 'failed');

            throw $e;
        }

        $this->remember($rule, $removed, $by);
        if ($audit && $by === null && $removed > 0 && ! in_array($rule, self::QUIET, true)) {
            $this->audit->record(null, 'data_retention_automatic', 'data_retention', 'Automatic cleanup removed '.$this->count($rule, $removed).'.');
        }

        return $removed;
    }

    /**
     * Run every rule now for an Administrator. One rule failing does not stop the others.
     *
     * @return array{removed: array<string, int>, failed: list<string>}
     */
    public function runAll(User $by): array
    {
        $removed = [];
        $failed = [];
        foreach (array_keys($this->definitions()) as $rule) {
            try {
                $removed[$rule] = $this->run($rule, $by, false);
            } catch (Throwable $e) {
                report($e);
                $failed[] = $rule;
            }
        }

        $done = collect($removed)->filter()->map(fn (int $n, string $rule) => $this->count($rule, $n));
        $description = 'Ran data cleanup now: '.($done->isEmpty() ? 'nothing was due' : $done->implode(', ').' removed').'.';
        if ($failed) {
            $description .= ' Could not run: '.collect($failed)->map(fn ($rule) => $this->definitions()[$rule]['label'])->implode(', ').'.';
        }
        $this->audit->record($by, 'data_retention_run', 'data_retention', $description);

        return ['removed' => $removed, 'failed' => $failed];
    }

    /** @return array<string, object> data_retention_status rows by rule */
    public function status(): array
    {
        return DB::table('data_retention_status')
            ->leftJoin('users', 'users.id', '=', 'data_retention_status.last_user_id')
            ->get(['data_retention_status.*', 'users.name as last_user_name'])
            ->keyBy('rule')
            ->all();
    }

    public function count(string $rule, int $n): string
    {
        return number_format($n).' '.self::NOUNS[$rule][$n === 1 ? 0 : 1];
    }

    private function dueFilter(string $rule): Closure
    {
        return match ($rule) {
            'seeker_drafts', 'voice_signals' => fn ($q) => $q->where('expires_at', '<=', now()),
            'sign_in_sessions' => fn ($q) => $q->where('last_activity', '<', now()->subDays(self::MIN_DAYS)->getTimestamp()),
            'password_resets' => fn ($q) => $q->where('created_at', '<', now()->subMinutes($this->resetMinutes())),
            'identity_vault' => fn ($q) => $q->where('is_active', true)->where('data_expires_at', '<=', now()),
            'health_samples' => fn ($q) => $q->where('sampled_at', '<', now()->subDays(AvailabilityHistory::KEEP_DAYS)),
        };
    }

    /** Blank the given fields (if any), then delete, 500 rows at a time. */
    private function erase(?string $connection, string $table, Closure $due, array $blank, string $key = 'id'): int
    {
        $db = DB::connection($connection);
        $removed = 0;
        $db->table($table)->where($due)->select($key)->chunkById(500, function ($rows) use ($db, $table, $blank, $key, &$removed) {
            $keys = $rows->pluck($key)->all();
            $db->transaction(function () use ($db, $table, $blank, $key, $keys, &$removed) {
                if ($blank) {
                    $db->table($table)->whereIn($key, $keys)->update($blank);
                }
                $removed += $db->table($table)->whereIn($key, $keys)->delete();
            });
        }, $key);

        return $removed;
    }

    private function remember(string $rule, int $removed, ?User $by, ?string $failure = null): void
    {
        $now = now();
        DB::table('data_retention_status')->insertOrIgnore(['rule' => $rule, 'total_removed' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('data_retention_status')->where('rule', $rule)->update(array_filter([
            'last_run_at' => $now,
            'last_removed' => $removed,
            'last_trigger' => $by ? 'manual' : 'automatic',
            'last_user_id' => $by?->getKey(),
            'last_failure' => $failure,
            'last_removed_at' => $removed > 0 ? $now : false,
            'total_removed' => DB::raw('total_removed + '.$removed),
            'updated_at' => $now,
        ], fn ($value) => $value !== false));
    }

    private function sessionsInDatabase(): bool
    {
        return config('session.driver') === 'database';
    }

    private function sessionTable(): string
    {
        return (string) config('session.table', 'sessions');
    }

    private function resetTable(): string
    {
        return (string) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.table', 'password_reset_tokens');
    }

    private function resetMinutes(): int
    {
        return (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);
    }

    private function duration(int $minutes): string
    {
        return $minutes % 60 === 0
            ? ($minutes / 60).' '.Str::plural('hour', $minutes / 60)
            : $minutes.' '.Str::plural('minute', $minutes);
    }
}
