<?php

namespace App\Services;

use App\Models\Session;
use App\Models\User;

class AdminDashboardAnalytics
{
    // Legacy cases retain their recorded creation date; never use updated_at.
    public const SUBMISSION_DATE = 'COALESCE(submitted_at, created_date, created_at)';

    public function data(AnalyticsPeriod $period): array
    {
        // Each total is compared with the previous period of the same length (COMPASS paper).
        $previous = PeriodComparison::previous($period);
        $compare = function ($query, string $expression) use ($period, $previous) {
            $series = $period->series(clone $query, $expression);
            $before = $previous->constrain(clone $query, $expression)->count();

            return $series + ['previous' => $before, 'change' => PeriodComparison::change((float) $series['total'], (float) $before)];
        };
        $registrations = $compare(User::query(), 'created_at');
        $valid = Session::where('is_test_record', false)->whereNull('duplicate_of_id');
        $requests = $compare(clone $valid, self::SUBMISSION_DATE);
        $completed = $compare((clone $valid)->whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED])->whereNotNull('start_time')->whereColumn('end_time','>=','start_time'), 'end_time');
        $roles = User::query()->selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role');

        return $period->dates() + [
            'registrations' => $registrations, 'requests' => $requests, 'completed' => $completed,
            'roles' => ['labels' => $roles->keys()->map(fn ($role) => User::ROLE_LABELS[$role] ?? ucfirst($role))->all(), 'values' => $roles->values()->map(fn ($v) => (int) $v)->all()],
            'missing_completion_dates' => Session::whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED])->whereNull('end_time')->count(),
        ];
    }
}
