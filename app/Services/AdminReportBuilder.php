<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Administrator report catalog: summary tables (counts, averages, rates) for CSV export and printing.
 * Reports hold no names, contact details, chat contents or incident narratives; test records are left out.
 */
class AdminReportBuilder
{
    public const REPORTS = ['monthly-session', 'referral-outcomes', 'helper-competency-growth', 'performance-benchmarks', 'users-activity', 'emergency-incident-log'];

    private const TZ = 'Asia/Manila';

    /** @return array{title: string, period: string, columns: array<int, string>, rows: array<int, array<int, string|int|float>>, note: string} */
    public function build(string $id): array
    {
        abort_unless(in_array($id, self::REPORTS, true), 404);

        return match ($id) {
            'monthly-session' => $this->monthlySessions(),
            'referral-outcomes' => $this->referralOutcomes(),
            'helper-competency-growth' => $this->competencyGrowth(),
            'performance-benchmarks' => $this->performance(),
            'users-activity' => $this->users(),
            'emergency-incident-log' => $this->incidents(),
        };
    }

    /** The last 12 calendar months (oldest first), as Y-m keys with labels. */
    private function months(): Collection
    {
        $start = CarbonImmutable::now(self::TZ)->startOfMonth()->subMonths(11);

        return collect(range(0, 11))->mapWithKeys(fn ($i) => [$start->addMonths($i)->format('Y-m') => $start->addMonths($i)->format('M Y')]);
    }

    private function periodLabel(): string
    {
        $months = $this->months();

        return $months->first().' to '.$months->last().' (Philippine time)';
    }

    private function monthOf($value): ?string
    {
        return $value ? CarbonImmutable::parse($value)->setTimezone(self::TZ)->format('Y-m') : null;
    }

    private function since(): string
    {
        return CarbonImmutable::now(self::TZ)->startOfMonth()->subMonths(11)->utc()->toDateTimeString();
    }

    private function avg(Collection $values, int $decimals = 1): string
    {
        $values = $values->filter(fn ($v) => $v !== null && $v !== '');

        return $values->isEmpty() ? '—' : (string) round($values->avg(), $decimals);
    }

    private function sessions(): Collection
    {
        $query = DB::table('counseling_sessions')->where('created_at', '>=', $this->since());
        if (Schema::hasColumn('counseling_sessions', 'is_test_record')) {
            $query->where(fn ($q) => $q->where('is_test_record', false)->orWhereNull('is_test_record'));
        }

        return $query->get(['id', 'helper_id', 'session_type', 'session_status', 'risk_level', 'escalation_required', 'no_show', 'duration',
            'start_time', 'end_time', 'created_date', 'created_at', 'submitted_at', 'helper_accepted_at']);
    }

    private function monthlySessions(): array
    {
        $sessions = $this->sessions()->groupBy(fn ($s) => $this->monthOf($s->created_date ?? $s->created_at));
        $ratings = DB::table('help_seeker_evaluations')->join('counseling_sessions', 'counseling_sessions.id', '=', 'help_seeker_evaluations.session_id')
            ->where('help_seeker_evaluations.created_at', '>=', $this->since())
            ->get(['help_seeker_evaluations.overall_score', 'help_seeker_evaluations.created_at'])
            ->groupBy(fn ($r) => $this->monthOf($r->created_at));
        $rows = $this->months()->map(function ($label, $key) use ($sessions, $ratings) {
            $list = $sessions->get($key, collect());
            $minutes = $list->map(fn ($s) => $s->duration ?: ($s->start_time && $s->end_time ? CarbonImmutable::parse($s->start_time)->diffInMinutes(CarbonImmutable::parse($s->end_time)) : null));

            return [$label, $list->count(),
                $list->whereIn('session_status', ['completed', 'evaluated'])->count(),
                $list->filter(fn ($s) => $s->session_status === 'cancelled' || $s->no_show)->count(),
                $list->where('session_type', 'chat')->count(), $list->where('session_type', 'voice')->count(),
                // Stored on the 1-10 experience scale; shown on 1-5 like the dashboards: 1 + (score - 1) x 4/9.
                $this->avg($minutes), $this->avg($ratings->get($key, collect())->pluck('overall_score')->filter(fn ($v) => $v !== null)->map(fn ($v) => 1 + ((float) $v - 1) * 4 / 9), 2)];
        })->values()->all();

        return ['title' => 'Monthly session report', 'period' => $this->periodLabel(),
            'columns' => ['Month', 'Sessions', 'Completed', 'Cancelled or no-show', 'Chat', 'Voice', 'Average length (min)', 'Average Seeker rating (1-5)'],
            'rows' => $rows, 'note' => 'Counts by the month a session was requested. Ratings are Seeker evaluations submitted that month.'];
    }

    private function referralOutcomes(): array
    {
        $referrals = DB::table('referrals')->where('created_at', '>=', $this->since())
            ->get(['status', 'referral_date', 'created_at', 'accepted_at'])->groupBy(fn ($r) => $this->monthOf($r->referral_date ?? $r->created_at));
        $rows = $this->months()->map(function ($label, $key) use ($referrals) {
            $list = $referrals->get($key, collect());
            $days = $list->filter(fn ($r) => $r->accepted_at)->map(fn ($r) => CarbonImmutable::parse($r->referral_date ?? $r->created_at)->diffInHours(CarbonImmutable::parse($r->accepted_at)) / 24);

            return [$label, $list->count(), $list->filter(fn ($r) => $r->accepted_at)->count(), $list->where('status', 'completed')->count(),
                $list->where('status', 'declined')->count(), $list->where('status', 'closed')->count(), $this->avg($days)];
        })->values()->all();

        return ['title' => 'Referral outcomes', 'period' => $this->periodLabel(),
            'columns' => ['Month', 'Referrals', 'Accepted', 'Completed', 'Declined', 'Closed', 'Average days to acceptance'],
            'rows' => $rows, 'note' => 'By the month the referral was made.'];
    }

    private function competencyGrowth(): array
    {
        $fields = ['overall_score', 'active_listening_score', 'empathy_score', 'respect_score', 'ethical_practices_score', 'referral_accuracy_score'];
        $evaluations = DB::table('helper_competency_history')->where('created_at', '>=', $this->since())
            ->get(array_merge(['evaluation_date', 'created_at'], $fields))->groupBy(fn ($e) => $this->monthOf($e->evaluation_date ?? $e->created_at));
        $rows = $this->months()->map(function ($label, $key) use ($evaluations, $fields) {
            $list = $evaluations->get($key, collect());

            // Older records stored scores out of 100; they are shown on the same 1-5 scale.
            return array_merge([$label, $list->count()], array_map(fn ($f) => $this->avg($list->pluck($f)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v > 5 ? (float) $v / 20 : (float) $v), 2), $fields));
        })->values()->all();

        return ['title' => 'Helper competency growth', 'period' => $this->periodLabel(),
            'columns' => ['Month', 'Evaluations', 'Average overall', 'Active listening', 'Empathy', 'Respect', 'Ethical practice', 'Referral accuracy'],
            'rows' => $rows, 'note' => 'Average Adviser evaluation scores across all Helpers (scale 1 to 5).'];
    }

    private function performance(): array
    {
        $sessions = $this->sessions()->groupBy(fn ($s) => $this->monthOf($s->created_date ?? $s->created_at));
        $rows = $this->months()->map(function ($label, $key) use ($sessions) {
            $list = $sessions->get($key, collect());
            $waits = $list->filter(fn ($s) => $s->submitted_at && $s->helper_accepted_at)
                ->map(fn ($s) => max(0, CarbonImmutable::parse($s->submitted_at)->diffInSeconds(CarbonImmutable::parse($s->helper_accepted_at), false)) / 60);
            $escalated = $list->filter(fn ($s) => $s->escalation_required || $s->risk_level === 'emergency')->count();
            $helpers = $list->pluck('helper_id')->filter()->unique()->count();

            return [$label, $list->count(), $this->avg($waits), $list->count() ? round(100 * $escalated / $list->count(), 1).'%' : '—',
                $helpers, $helpers ? round($list->count() / $helpers, 1) : '—'];
        })->values()->all();

        return ['title' => 'Performance benchmarks', 'period' => $this->periodLabel(),
            'columns' => ['Month', 'Sessions', 'Average wait until a Helper accepts (min)', 'Escalation rate', 'Active Helpers', 'Sessions per active Helper'],
            'rows' => $rows, 'note' => 'Wait is from request submission to Helper acceptance. Escalations are sessions marked for escalation or emergency risk.'];
    }

    private function users(): array
    {
        $users = DB::table('users')->get(['role', 'is_active', 'approval_status', 'created_at']);
        $recent = CarbonImmutable::now()->subDays(30);
        $labels = \App\Models\User::ROLE_LABELS;
        $rows = collect($labels)->map(function ($label, $role) use ($users, $recent) {
            $list = $users->where('role', $role);

            return [$label, $list->count(), $list->where('is_active', true)->count(), $list->where('is_active', false)->count(),
                $list->where('approval_status', 'pending')->count(), $list->filter(fn ($u) => $u->created_at && CarbonImmutable::parse($u->created_at)->gte($recent))->count()];
        })->values();
        $rows->push(['All roles', $users->count(), $users->where('is_active', true)->count(), $users->where('is_active', false)->count(),
            $users->where('approval_status', 'pending')->count(), $users->filter(fn ($u) => $u->created_at && CarbonImmutable::parse($u->created_at)->gte($recent))->count()]);

        return ['title' => 'Users & activity', 'period' => 'As of '.CarbonImmutable::now(self::TZ)->format('M j, Y g:i A').' (Philippine time)',
            'columns' => ['Role', 'Accounts', 'Active', 'Inactive', 'Waiting for approval', 'New in the last 30 days'],
            'rows' => $rows->all(), 'note' => 'Account counts only; no names or email addresses.'];
    }

    private function incidents(): array
    {
        $incidents = DB::table('incident_reports')->where('created_at', '>=', $this->since())->orderBy('created_at')
            ->get(['id', 'incident_category', 'risk_level', 'status', 'created_at', 'reported_at', 'resolved_at', 'closed_at']);
        $rows = $incidents->map(function ($i) {
            $reported = CarbonImmutable::parse($i->reported_at ?? $i->created_at);
            $ended = $i->resolved_at ?? $i->closed_at;

            return ['IR-'.str_pad((string) $i->id, 4, '0', STR_PAD_LEFT), $reported->setTimezone(self::TZ)->format('M j, Y g:i A'),
                ucwords(str_replace('_', ' ', (string) $i->incident_category)), ucfirst((string) $i->risk_level), ucwords(str_replace('_', ' ', (string) $i->status)),
                $ended ? round($reported->diffInMinutes(CarbonImmutable::parse($ended)) / 60, 1) : '—'];
        })->all();

        return ['title' => 'Emergency incident log', 'period' => $this->periodLabel(),
            'columns' => ['Reference', 'Reported', 'Category', 'Risk', 'Status', 'Hours to resolve'],
            'rows' => $rows, 'note' => 'Incident narratives and people involved are not included. Open an incident in COMPASS for details you are authorized to see.'];
    }
}
