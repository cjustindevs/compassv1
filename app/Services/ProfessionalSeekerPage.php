<?php

namespace App\Services;

use App\Models\EmergencyAlert;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\SessionReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Everything the Professional's single Seeker page shows: the referral, its notes,
 * one connected history across this Professional's referrals for the same Seeker,
 * and, only when the Seeker chose to share them, summaries of earlier peer chats.
 */
class ProfessionalSeekerPage
{
    public const TABS = ['overview', 'notes', 'history', 'safety'];

    public function data(Referral $referral, PsychologyProfessional $professional): array
    {
        $referral->loadMissing(['session.seeker', 'session.helper', 'session.concern', 'helper', 'adviser', 'professional', 'professionalNotes', 'appointments']);

        $notes = ProfessionalNote::where('referral_id', $referral->id)->orderByDesc('created_at')->get();
        $nextFollowUp = $notes->whereNotNull('follow_up_date')
            ->map(fn ($note) => substr((string) $note->getRawOriginal('follow_up_date'), 0, 10))
            ->filter(fn ($date) => $date >= now('Asia/Manila')->toDateString())
            ->sort()->first();

        return [
            'referral' => $referral,
            'sessionReports' => SessionReport::where('session_id', $referral->session_id)->orderByDesc('created_at')->get(),
            'notes' => $notes,
            'nextFollowUp' => $nextFollowUp,
            'history' => $this->history($referral, $professional->id),
            'earlierSummaries' => $this->earlierSummaries($referral),
            'linkedEmergency' => EmergencyAlert::where('referral_id', $referral->id)->latest('id')->first(),
            'isActive' => in_array($referral->status, Referral::ACTIVE_STATUSES, true),
        ];
    }

    /**
     * Referrals for the same Seeker assigned to this Professional, and a merged timeline of their
     * key events and notes (newest first). Uses the same authorization scope as the page itself.
     *
     * @return array{referrals: \Illuminate\Support\Collection, events: \Illuminate\Support\Collection}
     */
    private function history(Referral $current, int $professionalId): array
    {
        $seekerId = $current->session?->seeker_id;
        $referrals = $seekerId === null ? collect([$current]) : Referral::with(['session.concern'])
            ->professionalAuthorized()->where('professional_id', $professionalId)
            ->whereIn('status', array_merge(Referral::ACTIVE_STATUSES, Referral::COMPLETED_STATUSES))
            ->whereHas('session', fn ($q) => $q->where('seeker_id', $seekerId))
            ->orderBy('referral_date')->orderBy('id')->get();
        if (! $referrals->contains('id', $current->id)) {
            $referrals->push($current);
        }
        $label = function (int $referralId) use ($referrals) {
            $index = $referrals->search(fn ($r) => $r->id === $referralId);

            return 'Referral #'.$referralId.($index > 0 ? ' (follow-up '.$index.')' : '');
        };
        $events = collect();
        foreach ($referrals as $referral) {
            $tag = $label($referral->id);
            if ($referral->referral_date) $events->push(['at' => $referral->referral_date, 'referral' => $tag, 'title' => 'Referral received', 'detail' => $referral->session?->concern?->concern_name]);
            if ($referral->accepted_at) $events->push(['at' => $referral->accepted_at, 'referral' => $tag, 'title' => 'Accepted', 'detail' => null]);
            if ($referral->completed_at) $events->push(['at' => $referral->completed_at, 'referral' => $tag, 'title' => 'Completed', 'detail' => null]);
            if ($referral->closed_date && $referral->status === Referral::STATUS_CLOSED) $events->push(['at' => $referral->closed_date, 'referral' => $tag, 'title' => 'Closed', 'detail' => null]);
        }
        foreach (ProfessionalNote::whereIn('referral_id', $referrals->pluck('id'))->get() as $note) {
            $events->push(['at' => $note->created_at, 'referral' => $label($note->referral_id), 'title' => $note->intervention_type_label.' note',
                'detail' => Str::limit((string) $note->notes, 180).($note->follow_up_date ? ' · Follow-up '.Carbon::parse($note->follow_up_date)->format('M d, Y') : '')]);
        }

        return ['referrals' => $referrals, 'events' => $events->filter(fn ($e) => $e['at'])->sortByDesc('at')->values()];
    }

    /** Summaries from the Seeker's earlier peer chats, shown only when the Seeker chose to share them. */
    private function earlierSummaries(Referral $referral)
    {
        if (! $referral->seeker_history_shared_at || ! $referral->session?->seeker_id) {
            return null;
        }

        return SessionReport::whereHas('session', fn ($q) => $q->where('seeker_id', $referral->session->seeker_id))
            ->where('session_id', '!=', $referral->session_id)
            ->where('created_at', '<=', $referral->created_at)
            ->whereRaw("TRIM(COALESCE(session_summary, '')) <> ''")
            ->with('session.concern')
            ->latest('created_at')->limit(10)->get();
    }
}
