<?php

namespace App\Services;

use App\Models\ConcernCategory;
use App\Models\Helper;
use App\Models\Session;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The Performance Analytics page (COMPASS paper 4.4 and Table 16): one organized view of the official
 * indicators, for Advisers (their supervised Helpers), Moderators and Administrators (the whole program).
 * Every figure comes from SessionPerformance, so it matches the dashboards and Reports.
 */
class PerformanceAnalytics
{
    public const ROLES = ['adviser', 'moderator', 'admin'];

    private const MONTHS = 6;

    private const MIN_RECORDS = 3;

    /**
     * key => [label, unit, better ('up', 'down' or null when neither direction is good or bad), formula].
     * Formulas follow Table 16 of the paper.
     */
    public const INDICATORS = [
        'total' => ['Total sessions', '', null, 'Support requests submitted in the period.'],
        'completed' => ['Completed sessions', '', 'up', 'Count of started sessions completed in the period.'],
        'cancelled' => ['Cancelled sessions', '', 'down', 'Count of sessions cancelled or abandoned in the period.'],
        'completion_rate' => ['Session completion rate', '%', 'up', 'Completed sessions ÷ sessions that started × 100.'],
        'response_minutes' => ['Average response time', ' min', 'down', 'Total time from session start to the Helper\'s first reply or connected call ÷ sessions that received a response.'],
        'waiting_minutes' => ['Average waiting time', ' min', 'down', 'Total time from queue entry to session start ÷ sessions started.'],
        'duration_minutes' => ['Average session duration', ' min', null, 'Total duration of completed sessions ÷ completed sessions.'],
        'workload' => ['Average Helper workload', '', null, 'Completed sessions ÷ Helpers who served in the period.'],
        'average_duty_hours' => ['Average duty hours', ' hr', null, 'Total attended duty hours ÷ Helpers with recorded duty hours.'],
        'documentation_rate' => ['Documentation completion rate', '%', 'up', 'Sessions with a submitted summary and reflection ÷ sessions requiring documentation × 100.'],
        'competency' => ['Average competency score', ' / 5', 'up', 'Total finalized competency scores ÷ finalized competency evaluations.'],
        'satisfaction' => ['Average satisfaction rating', ' / 5', 'up', 'Total Help Seeker satisfaction scores ÷ valid post-session evaluations.'],
        'referral_rate' => ['Referral rate', '%', null, 'Completed sessions with a referral recommendation ÷ completed sessions × 100.'],
        'referral_approval_rate' => ['Referral approval rate', '%', null, 'Referrals approved by an Adviser ÷ referrals reviewed by an Adviser × 100.'],
        'emergency_rate' => ['Emergency escalation rate', '%', null, 'Sessions classified or updated as Emergency Risk ÷ support requests × 100.'],
    ];

    public function __construct(private SessionPerformance $performance) {}

    public function report(Request $request): array
    {
        $user = $request->user();
        abort_unless($user?->is_active && in_array($user->role, self::ROLES, true), 403);
        $filters = $request->validate([
            'helper_id' => 'nullable|integer',
            'concern_id' => 'nullable|integer|exists:concern_categories,id',
            'risk' => 'nullable|in:low,moderate,high,emergency',
        ]);
        $period = AnalyticsPeriod::fromRequest($request);

        $allHelpers = $this->helpers($user);
        if (! empty($filters['helper_id'])) {
            abort_unless($allHelpers->contains('id', (int) $filters['helper_id']), 403);
        }
        $helpers = empty($filters['helper_id']) ? $allHelpers : $allHelpers->where('id', (int) $filters['helper_id'])->values();
        $rows = $this->sessions($user, $filters);

        // Paper, "View Performance Analytics": when data is unavailable, show the latest available records.
        $latest = $rows->map(fn ($s) => $this->activityAt($s))->filter(fn ($at) => $at && $at->lte(now()))->max();
        $fallback = false;
        // "Last 30 days" is the default view; any other period was picked on purpose and is shown as it is.
        $chosen = $request->filled('from') || $request->input('period', 'monthly') !== 'monthly';
        $empty = ! $rows->contains(fn ($s) => $this->within($this->activityAt($s), $period));
        if ($empty && ! $chosen && $latest) {
            $end = CarbonImmutable::instance($latest)->timezone(AnalyticsPeriod::TIMEZONE)->startOfDay()->addDay();
            $period = new AnalyticsPeriod($end->subDays(30), $end);
            $fallback = true;
        }

        $narrowed = ! empty($filters['concern_id']) || ! empty($filters['risk']);
        $reportIds = $narrowed ? $rows->pluck('report.id')->filter()->values() : null;
        $helperIds = $helpers->pluck('id');
        $measure = fn (AnalyticsPeriod $p) => $this->measure($rows, $helperIds, $p, $reportIds);

        $previousPeriod = PeriodComparison::previous($period);
        $first = $rows->map(fn ($s) => $s->submitted_at ?? $s->created_date ?? $s->created_at)->filter()->min();
        $current = $measure($period);
        $previous = $measure($previousPeriod);
        $cumulative = $measure(PeriodComparison::cumulative($period, $first ? CarbonImmutable::instance($first) : null));

        $indicators = [];
        foreach (self::INDICATORS as $key => [$label, $unit, $better, $formula]) {
            $change = PeriodComparison::change($this->number($current['metrics'][$key]), $this->number($previous['metrics'][$key]));
            $indicators[$key] = [
                'label' => $label,
                'value' => $this->display($current['metrics'][$key], $unit),
                'previous' => $this->display($previous['metrics'][$key], $unit),
                'cumulative' => $this->display($cumulative['metrics'][$key], $unit),
                'change' => $change,
                'tone' => $this->tone($change, $better),
                'compare' => $change === null ? $this->compareNote($this->number($current['metrics'][$key]), $this->number($previous['metrics'][$key])) : null,
                'records' => $current['samples'][$key] ?? null,
                'previous_records' => $previous['samples'][$key] ?? null,
                'formula' => $formula,
            ];
        }

        $months = $this->months($period, $measure);

        return [
            'filters' => $filters,
            'dates' => $period->dates(),
            'period' => $this->range($period),
            'previousPeriod' => $this->range($previousPeriod),
            'fallback' => $fallback,
            'empty' => $empty && ! $fallback,
            'hasRecords' => (bool) $latest,
            'indicators' => $indicators,
            'highlights' => $this->highlights($indicators),
            'charts' => $this->charts($rows, $helpers, $period, $current, $months),
            'helperOptions' => $allHelpers,
            'concernOptions' => ConcernCategory::orderBy('concern_name')->get(['id', 'concern_name']),
            'scope' => $user->role === 'adviser' ? 'Your supervised Helpers' : 'All Helpers in the program',
        ];
    }

    private function helpers(User $user): Collection
    {
        return Helper::query()
            ->when($user->role === 'adviser', fn ($q) => $q->where('adviser_id', app(AdviserScope::class)->actor($user)->id))
            ->orderBy('first_name')->orderBy('last_name')->get();
    }

    private function sessions(User $user, array $filters): Collection
    {
        $query = $user->role === 'adviser'
            ? app(AdviserAnalytics::class)->sessions([], app(AdviserScope::class)->actor($user)->id, false)
            : Session::where('is_test_record', false)->whereNull('duplicate_of_id');

        return $query->when($filters['helper_id'] ?? null, fn ($q, $id) => $q->where('helper_id', $id))
            ->when($filters['concern_id'] ?? null, fn ($q, $id) => $q->where('concern_id', $id))
            ->when($filters['risk'] ?? null, fn ($q, $risk) => $q->where('risk_level', $risk))
            ->with(['queue', 'helper', 'referrals', 'report', 'concern'])->orderBy('id')->get();
    }

    private function measure(Collection $rows, Collection $helperIds, AnalyticsPeriod $period, ?Collection $reportIds): array
    {
        $summary = $this->performance->summarize($rows, $helperIds, $period, $reportIds);
        $attended = $this->performance->attendedHoursByHelper($helperIds, $period);
        $summary['metrics']['average_duty_hours'] = $attended->isEmpty() ? null : round($attended->sum() / $attended->count(), 2);
        $summary['samples']['average_duty_hours'] = $attended->count();
        // A count is its own number of records.
        foreach (['total', 'completed', 'cancelled'] as $key) {
            $summary['samples'][$key] = $summary['metrics'][$key];
        }
        $summary['attended'] = $attended;

        return $summary;
    }

    /** The six calendar months ending with the selected period, each measured with the same formulas. */
    private function months(AnalyticsPeriod $period, \Closure $measure): array
    {
        $last = $period->end->subSecond()->timezone(AnalyticsPeriod::TIMEZONE)->startOfMonth();
        $months = [];
        for ($i = self::MONTHS - 1; $i >= 0; $i--) {
            $start = $last->subMonths($i);
            // The running month is not complete yet, so it must not read as a drop.
            $label = $start->addMonth()->isFuture() ? $start->format('M').' so far' : $start->format('M Y');
            $months[$label] = $measure(new AnalyticsPeriod($start, $start->addMonth()))['metrics'];
        }

        return $months;
    }

    private function charts(Collection $rows, Collection $helpers, AnalyticsPeriod $period, array $current, array $months): array
    {
        $labels = array_keys($months);
        $series = fn (string $key) => array_column($months, $key);
        $active = $rows->filter(fn ($s) => $this->within($this->activityAt($s), $period));
        $submitted = $rows->filter(fn ($s) => $this->within($s->submitted_at ?? $s->created_date ?? $s->created_at, $period));
        $completed = $active->filter(fn ($s) => in_array($s->session_status, ['completed', 'evaluated'], true) && $s->start_time && $s->end_time && $this->within($s->end_time, $period));

        $names = $helpers->mapWithKeys(fn ($h) => [$h->id => $h->full_name ?: 'Helper #'.$h->id]);
        $workload = $names->map(fn ($name, $id) => $completed->where('helper_id', $id)->count())->sortDesc()->take(12);
        $scheduled = $this->performance->scheduledHoursByHelper($helpers->pluck('id'), $period);
        $duty = $scheduled->keys()->merge($current['attended']->keys())->unique()
            ->mapWithKeys(fn ($id) => [$id => [round($scheduled[$id] ?? 0, 2), round($current['attended'][$id] ?? 0, 2)]])
            ->sortByDesc(fn ($pair) => $pair[0])->take(12);
        $concerns = $submitted->groupBy(fn ($s) => $s->concern?->concern_name ?: ($s->concern_category ?: 'Unrecorded'))->map->count()->sortDesc();
        $skills = collect(CompetencyRubric::CRITERIA)->map(fn ($c) => ['label' => $c[0], 'value' => $current['evaluations']->avg($c[2])])
            ->filter(fn ($row) => $row['value'] !== null)->sortBy('value')->values();
        $risks = collect(['low', 'moderate', 'high', 'emergency'])->mapWithKeys(fn ($risk) => [ucfirst($risk) => $active->where('risk_level', $risk)->count()]);
        $referrals = $rows->flatMap->referrals->unique('id')->filter(fn ($r) => $this->within($r->created_at, $period))
            ->countBy(fn ($r) => ucfirst(str_replace('_', ' ', $r->status)))->sortDesc();

        return [
            'monthly' => ['type' => 'column', 'labels' => $labels, 'datasets' => [
                ['label' => 'Requests', 'data' => $series('total')], ['label' => 'Completed', 'data' => $series('completed')], ['label' => 'Cancelled', 'data' => $series('cancelled')]]],
            'speed' => ['type' => 'line', 'unit' => ' min', 'labels' => $labels, 'datasets' => [
                ['label' => 'Waiting time', 'data' => $series('waiting_minutes')], ['label' => 'Response time', 'data' => $series('response_minutes')]]],
            'concerns' => $this->bars($concerns->take(8)->all() + ($concerns->count() > 8 ? ['All other concerns' => $concerns->slice(8)->sum()] : []), 'Requests'),
            'workload' => $this->bars($workload->mapWithKeys(fn ($count, $id) => [$names[$id] => $count])->all(), 'Completed sessions'),
            'duty' => ['type' => 'bar', 'unit' => ' hr', 'labels' => $duty->keys()->map(fn ($id) => $names[$id])->all(), 'datasets' => [
                ['label' => 'Scheduled', 'data' => $duty->pluck(0)->values()->all()], ['label' => 'Attended', 'data' => $duty->pluck(1)->values()->all()]]],
            'quality' => ['type' => 'line', 'scale' => [1, 5], 'labels' => $labels, 'datasets' => [
                ['label' => 'Competency score', 'data' => $series('competency')], ['label' => 'Satisfaction rating', 'data' => $series('satisfaction')]]],
            'skills' => ['type' => 'bar', 'scale' => [0, 5], 'labels' => $skills->pluck('label')->all(), 'datasets' => [
                ['label' => 'Average score', 'data' => $skills->pluck('value')->map(fn ($v) => round($v, 2))->all()]]],
            'risks' => ['type' => 'column', 'labels' => $risks->keys()->all(), 'datasets' => [['label' => 'Sessions', 'data' => $risks->values()->all()]]],
            'referrals' => $this->bars($referrals->all(), 'Referrals'),
        ];
    }

    /** Categories are not statuses, so every bar uses the one brand green. */
    private function bars(array $values, string $label): array
    {
        return ['type' => 'bar', 'labels' => array_map('strval', array_keys($values)), 'datasets' => [
            ['label' => $label, 'data' => array_values($values), 'colors' => array_fill(0, count($values), '#087341')]]];
    }

    /** The biggest changes, in plain words; only indicators measured on enough records in both periods. */
    private function highlights(array $indicators): array
    {
        return collect($indicators)
            ->filter(fn ($i) => $i['change'] && ($i['records'] ?? self::MIN_RECORDS) >= self::MIN_RECORDS && ($i['previous_records'] ?? self::MIN_RECORDS) >= self::MIN_RECORDS)
            ->sortByDesc(fn ($i) => abs($i['change']))->take(5)
            ->map(fn ($i) => ['label' => $i['label'], 'direction' => $i['change'] > 0 ? 'rose' : 'fell', 'percent' => number_format(abs($i['change']), 1).'%',
                'from' => $i['previous'], 'to' => $i['value'], 'tone' => $i['tone']])->values()->all();
    }

    private function tone(?float $change, ?string $better): string
    {
        if (! $change || ! $better) {
            return $change === null ? 'na' : 'flat';
        }

        return ($change > 0) === ($better === 'up') ? 'up' : 'down';
    }

    /** Why there is no percentage change, in plain words (QA: not "Not Applicable, was 0"). */
    private function compareNote(?float $current, ?float $previous): string
    {
        return match (true) {
            $current === null => 'No records in this period',
            $previous === null => 'No earlier records to compare',
            $current == 0 && $previous == 0 => 'None in either period',
            default => 'None in the previous period',
        };
    }

    private function display(int|float|null $value, string $unit): string
    {
        return $value === null ? '—' : SessionPerformance::number((float) $value, $unit);
    }

    private function number(int|float|null $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    private function activityAt(Session $session): ?\DateTimeInterface
    {
        return $session->end_time ?? $session->start_time ?? $session->submitted_at ?? $session->created_date ?? $session->created_at;
    }

    private function within(?\DateTimeInterface $at, AnalyticsPeriod $period): bool
    {
        return $at && $at >= $period->start && $at < $period->end && $at <= now();
    }

    private function range(AnalyticsPeriod $period): string
    {
        $from = $period->start->timezone(AnalyticsPeriod::TIMEZONE);
        $to = $period->end->subSecond()->timezone(AnalyticsPeriod::TIMEZONE);

        return $from->isSameDay($to) ? $to->format('M j, Y') : $from->format($from->year === $to->year ? 'M j' : 'M j, Y').' to '.$to->format('M j, Y');
    }
}
