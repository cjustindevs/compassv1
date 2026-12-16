<?php

namespace App\Services;

use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Referral;
use App\Models\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes one Seeker's demo emergency case: the emergency sessions handled by the named Helper or coordinated by the
 * named Adviser, with their messages, emergency alerts, referrals and every record attached to them. The Seeker's
 * account and their other sessions stay. Audit logs are kept as the record of what happened.
 */
class DemoCaseRemoval
{
    /** Tables never cleared by the column sweep: removed explicitly last, or kept as the audit trail. */
    private const SKIP = ['counseling_sessions', 'referrals', 'emergency_alerts', 'queue_requests', 'audit_logs', 'migrations', 'help_seekers', 'helpers', 'advisers', 'users'];

    /** @return array{seeker: ?HelpSeeker, sessions: Collection<int, Session>} */
    public function find(string $alias, string $helperName, string $adviserName): array
    {
        $seeker = HelpSeeker::where('generated_alias', $alias)->first();
        if (! $seeker) {
            return ['seeker' => null, 'sessions' => collect()];
        }
        $sessions = Session::where('seeker_id', $seeker->id)
            ->where(fn ($q) => $q->where('risk_level', 'emergency')->orWhereHas('emergencyAlerts'))
            ->with(['helper', 'emergencyAlerts.adviser'])->orderBy('id')->get()
            ->filter(fn (Session $session) => $this->named($session->helper?->first_name, $session->helper?->last_name, $helperName)
                || $session->emergencyAlerts->contains(fn (EmergencyAlert $alert) => $this->named($alert->adviser?->first_name, $alert->adviser?->last_name, $adviserName)))
            ->values();

        return ['seeker' => $seeker, 'sessions' => $sessions];
    }

    /** Records that would be removed, per table. */
    public function preview(Collection $sessions): array
    {
        return $this->run($sessions, false);
    }

    /** Remove everything in one transaction; nothing is changed if any step fails. */
    public function apply(Collection $sessions): array
    {
        $counts = DB::transaction(fn () => $this->run($sessions, true));
        foreach (Helper::whereIn('id', $sessions->pluck('helper_id')->filter()->unique())->get() as $helper) {
            $helper->syncSessionCounters();
            app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper->fresh());
        }
        Cache::forget('moderator_dashboard_stats');

        return $counts;
    }

    private function run(Collection $sessions, bool $write): array
    {
        $sessionIds = $sessions->pluck('id')->all();
        $referralIds = Referral::whereIn('session_id', $sessionIds)->pluck('id')->all();
        $alertIds = EmergencyAlert::whereIn('session_id', $sessionIds)->pluck('id')->all();
        $queueIds = Session::whereIn('id', $sessionIds)->whereNotNull('queue_request_id')->pluck('queue_request_id')->unique()->all();
        // Only queue requests no other session still uses.
        $queueIds = array_values(array_filter($queueIds, fn ($id) => ! Session::where('queue_request_id', $id)->whereNotIn('id', $sessionIds)->exists()));

        $reportIds = Schema::hasTable('session_reports') ? DB::table('session_reports')->whereIn('session_id', $sessionIds)->pluck('id')->all() : [];

        $counts = [];
        $sweep = function (string $column, array $ids, array $keep = [], ?string $pointsAt = null) use (&$counts, $write) {
            if ($ids === []) {
                return;
            }
            foreach ($this->tablesWith($column, $pointsAt) as $table) {
                if (in_array($table, $keep, true)) {
                    // A Helper's competency history stays; it only loses the link to the removed report.
                    if ($write) {
                        DB::table($table)->whereIn($column, $ids)->update([$column => null]);
                    }

                    continue;
                }
                $query = DB::table($table)->whereIn($column, $ids);
                $n = $write ? $query->delete() : $query->count();
                if ($n > 0) {
                    $counts[$table] = ($counts[$table] ?? 0) + $n;
                }
            }
        };

        if ($write) {
            // Older schemas let a session point at an alert (restrict on delete); unlink first.
            if (Schema::hasColumn('counseling_sessions', 'emergency_alert_id')) {
                Session::whereIn('emergency_alert_id', $alertIds)->update(['emergency_alert_id' => null]);
            }
            // An emergency on another session keeps its record and only loses the link to a removed referral.
            EmergencyAlert::whereIn('referral_id', $referralIds)->whereNotIn('id', $alertIds)->update(['referral_id' => null]);
            EmergencyAlert::whereIn('id', $alertIds)->update(['referral_id' => null]
                + (Schema::hasColumn('emergency_alerts', 'screening_id') ? ['screening_id' => null] : []));
        }
        $sweep('report_id', $reportIds, ['helper_competency_history'], 'session_reports');
        $sweep('emergency_alert_id', $alertIds);
        $sweep('referral_id', $referralIds);
        $sweep('continuation_id', $sessionIds);
        $sweep('session_id', $sessionIds);
        $sweep('queue_request_id', $queueIds);

        foreach (['emergency_alerts' => [EmergencyAlert::class, $alertIds], 'referrals' => [Referral::class, $referralIds],
            'counseling_sessions' => [Session::class, $sessionIds], 'queue_requests' => [\App\Models\QueueRequest::class, $queueIds]] as $table => [$model, $ids]) {
            if ($ids !== []) {
                $counts[$table] = $write ? $model::whereIn('id', $ids)->delete() : count($ids);
            }
        }
        if ($write && $sessionIds !== []) {
            SupportAudit::record('demo_case_removed', $sessions->first()->seeker, ['session_ids' => $sessionIds, 'removed' => $counts]);
        }

        return $counts;
    }

    /**
     * Every table of the main database with this integer column, except the ones removed explicitly or kept. With
     * $pointsAt, only tables whose foreign key on that column points at that table (a generic name such as report_id).
     */
    private function tablesWith(string $column, ?string $pointsAt = null): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->reject(fn (string $table) => in_array($table, self::SKIP, true))
            ->filter(fn (string $table) => Schema::hasColumn($table, $column) && str_contains(strtolower(Schema::getColumnType($table, $column)), 'int'))
            ->filter(fn (string $table) => $pointsAt === null || collect(Schema::getForeignKeys($table))
                ->contains(fn (array $key) => $key['columns'] === [$column] && $key['foreign_table'] === $pointsAt))
            ->values()->all();
    }

    private function named(?string $first, ?string $last, string $name): bool
    {
        return $name !== '' && strcasecmp(trim($first.' '.$last), trim($name)) === 0;
    }
}
