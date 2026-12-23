<?php

namespace App\Services;

use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Professional's Today page: what needs an answer, and the agenda for today
 * and the next seven days (appointments and follow-ups due), in Philippine Time.
 */
class ProfessionalToday
{
    public const DAYS_AHEAD = 7;

    public function for(PsychologyProfessional $professional): array
    {
        $open = Referral::with(['session.seeker:id,generated_alias', 'completionReviews' => fn ($q) => $q->latest('id')])
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', array_merge([Referral::STATUS_PENDING_PROFESSIONAL], Referral::ACTIVE_STATUSES))
            ->urgentFirst()->orderBy('professional_notified_at')->orderBy('id')
            ->get();

        $new = $open->where('status', Referral::STATUS_PENDING_PROFESSIONAL)->values();
        $active = $open->whereIn('status', Referral::ACTIVE_STATUSES)->values();
        $reopened = $active->filter(fn (Referral $r) => $r->completionReviews->first()?->review_status === 'follow_up_requested')->values();

        return [
            'newReferrals' => $new,
            'reopened' => $reopened,
            'agenda' => $this->agenda($professional, $active),
        ];
    }

    /** @return Collection<string, array{label: string, items: Collection}> keyed by Y-m-d */
    private function agenda(PsychologyProfessional $professional, Collection $active): Collection
    {
        $tz = 'Asia/Manila';
        $start = now($tz)->startOfDay();
        $end = now($tz)->addDays(self::DAYS_AHEAD)->endOfDay();
        $byId = $active->keyBy('id');
        $items = collect();

        ReferralAppointment::where('professional_id', $professional->id)->where('status', 'scheduled')
            ->whereIn('referral_id', $byId->keys())
            ->where('ends_at', '>=', $start->copy()->utc())->where('starts_at', '<=', $end->copy()->utc())
            ->orderBy('starts_at')->get()
            ->each(function (ReferralAppointment $appointment) use ($byId, $items, $tz) {
                $referral = $byId[$appointment->referral_id];
                $local = $appointment->starts_at->copy()->timezone($tz);
                $items->push([
                    'date' => $local->toDateString(), 'sort' => $local->format('H:i'), 'time' => $local->format('g:i A'),
                    'kind' => 'Appointment', 'detail' => ['in_person' => 'In person', 'video' => 'Video call', 'phone' => 'Phone call'][$appointment->meeting_format] ?? null,
                    'alias' => $referral->session?->seeker?->generated_alias ?? 'Anonymous',
                    'url' => route('professional.cases.show', $referral->case_reference),
                    'past' => $appointment->ends_at->isPast(),
                ]);
            });

        ProfessionalNote::whereIn('referral_id', $byId->keys())->whereNotNull('follow_up_date')
            ->whereBetween('follow_up_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->each(function (ProfessionalNote $note) use ($byId, $items) {
                $referral = $byId[$note->referral_id];
                $items->push([
                    'date' => substr((string) $note->getRawOriginal('follow_up_date'), 0, 10), 'sort' => '99:99', 'time' => 'Any time',
                    'kind' => 'Follow-up due', 'detail' => $note->follow_up_plan ? \Illuminate\Support\Str::limit($note->follow_up_plan, 80) : null,
                    'alias' => $referral->session?->seeker?->generated_alias ?? 'Anonymous',
                    'url' => route('professional.cases.show', [$referral->case_reference, 'tab' => 'notes']),
                    'past' => false,
                ]);
            });

        $today = $start->toDateString();
        $tomorrow = $start->copy()->addDay()->toDateString();

        return $items->sortBy(fn ($item) => $item['date'].' '.$item['sort'])->groupBy('date')
            ->map(fn ($dayItems, $date) => [
                'label' => $date === $today ? 'Today' : ($date === $tomorrow ? 'Tomorrow' : Carbon::parse($date, $tz)->format('l, M j')),
                'items' => $dayItems->values(),
            ]);
    }
}
