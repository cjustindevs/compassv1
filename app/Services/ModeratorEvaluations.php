<?php

namespace App\Services;

use App\Models\HelperCompetencyHistory;
use App\Models\Moderator;
use App\Models\ModeratorPairing;
use App\Models\Session;
use App\Models\SessionReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Panel, Dec 23: the paired Moderator evaluates the session (P-DAF rubric) right after it, by the end of their duty.
 * If they have not by then, the Helper's Adviser evaluates it. One evaluation per report.
 */
class ModeratorEvaluations
{
    public function pairedModerator(SessionReport $report): ?Moderator
    {
        $helper = $report->session?->helper;

        return $helper ? app(ModeratorPairings::class)->currentFor($helper)?->moderator : null;
    }

    public function sessionEnd(SessionReport $report): Carbon
    {
        return ($report->session?->end_time ?? $report->created_at ?? now())->copy();
    }

    /** The end of the paired Moderator's duty on the day the session ended; null when the Helper has no Moderator. */
    public function dueAt(SessionReport $report): ?Carbon
    {
        $moderator = $this->pairedModerator($report);

        return $moderator ? app(ModeratorDuties::class)->dutyEndFor($moderator, $this->sessionEnd($report)) : null;
    }

    public function evaluated(SessionReport $report): bool
    {
        return HelperCompetencyHistory::where('report_id', $report->id)->exists();
    }

    public function evaluable(SessionReport $report): bool
    {
        return in_array($report->session?->session_status, [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED], true)
            && (trim((string) $report->session_summary) !== '' || trim((string) $report->personal_reflection) !== '');
    }

    public function canEvaluate(SessionReport $report, Moderator $moderator): bool
    {
        $due = $this->dueAt($report);

        return $due && $this->pairedModerator($report)?->id === $moderator->id && now()->lte($due)
            && $this->evaluable($report) && ! $this->evaluated($report);
    }

    /** Why the Adviser should wait, or null when the Adviser may evaluate now. */
    public function waitingFor(SessionReport $report): ?string
    {
        if ($this->evaluated($report)) {
            return null;
        }
        $moderator = $this->pairedModerator($report);
        $due = $moderator ? $this->dueAt($report) : null;
        if (! $due || now()->gt($due)) {
            return null;
        }

        return $moderator->full_name.' (Moderator) evaluates this session until '.$due->copy()->timezone('Asia/Manila')->format('M d, g:i A').' PHT. If they have not by then, you can evaluate it.';
    }

    /** Reports waiting for this Moderator's evaluation, earliest due first. */
    public function pendingFor(Moderator $moderator): Collection
    {
        $helperIds = ModeratorPairing::current()->where('moderator_id', $moderator->id)->pluck('helper_id');

        return SessionReport::with('session.helper', 'session.seeker')->where('adviser_reviewed', false)
            ->whereHas('session', fn ($q) => $q->whereIn('helper_id', $helperIds)->whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED]))
            ->latest('id')->limit(100)->get()
            ->filter(fn (SessionReport $report) => $this->canEvaluate($report, $moderator))
            ->sortBy(fn (SessionReport $report) => $this->dueAt($report)?->timestamp)->values();
    }
}
