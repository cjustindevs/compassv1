<?php

namespace App\Services;

use App\Models\PsychologyProfessional;
use App\Models\Referral;

/**
 * One list of every Seeker a Professional works with, split into New
 * (waiting for an answer), Active (in their care) and Completed.
 */
class ProfessionalSeekerList
{
    public function for(PsychologyProfessional $professional): array
    {
        $with = [
            'session.seeker:id,generated_alias',
            'helper:id,first_name,last_name',
            'adviser:id,first_name,last_name',
            'professionalNotes',
            'appointments',
        ];

        $open = Referral::with($with)
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', array_merge([Referral::STATUS_PENDING_PROFESSIONAL], Referral::ACTIVE_STATUSES))
            ->urgentFirst()
            ->orderByDesc('updated_at')
            ->get();

        $past = Referral::with($with)
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', array_merge(Referral::COMPLETED_STATUSES, [Referral::STATUS_DECLINED]))
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        $referrals = $open->concat($past)->each(function (Referral $referral) {
            $referral->setAttribute('next_appointment', $this->nextAppointment($referral));
            $referral->setAttribute('next_follow_up', $this->nextFollowUp($referral));
        });

        $pending = $referrals->where('status', Referral::STATUS_PENDING_PROFESSIONAL)->values();
        $accepted = $referrals->where('status', Referral::STATUS_ACCEPTED)->values();
        $inProgress = $referrals->where('status', Referral::STATUS_IN_PROGRESS)->values();
        $active = $referrals->whereIn('status', Referral::ACTIVE_STATUSES)->values();
        $completed = $referrals->whereIn('status', Referral::COMPLETED_STATUSES)->values();
        $declined = $referrals->where('status', Referral::STATUS_DECLINED)->values();

        // Withdrawn by the Seeker: only the ID and dates, never the case details.
        $withdrawn = Referral::where('professional_id', $professional->id)->withdrawn()
            ->select(['id', 'status', 'referral_date', 'created_at', 'withdrawn_at', 'withdrawal_reviewed_at'])
            ->orderByDesc('withdrawn_at')->limit(100)->get();

        return [
            'withdrawalReviews' => $withdrawn->where('status', Referral::STATUS_WITHDRAWAL_REVIEW)->values(),
            'withdrawn' => $withdrawn->where('status', Referral::STATUS_WITHDRAWN)->values(),
            'referrals' => $referrals,
            'pending' => $pending,
            'accepted' => $accepted,
            'inProgress' => $inProgress,
            'active' => $active,
            'cases' => $active,
            'completed' => $completed,
            'declined' => $declined,
        ];
    }

    private function nextAppointment(Referral $referral)
    {
        return $referral->appointments
            ->where('status', 'scheduled')
            ->filter(fn ($appointment) => $appointment->ends_at && $appointment->ends_at->isFuture())
            ->sortBy('starts_at')
            ->first();
    }

    private function nextFollowUp(Referral $referral): ?string
    {
        return $referral->professionalNotes
            ->whereNotNull('follow_up_date')
            ->filter(fn ($note) => (string) $note->getRawOriginal('follow_up_date') >= now('Asia/Manila')->toDateString())
            ->map(fn ($note) => substr((string) $note->getRawOriginal('follow_up_date'), 0, 10))
            ->sort()
            ->first();
    }
}
