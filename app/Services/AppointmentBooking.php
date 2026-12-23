<?php

namespace App\Services;

use App\Models\AppointmentRequest;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Client, Dec 23: the Seeker books only from the Professional's schedule, and the Professional approves each booking.
 * Open times come from the Professional's weekly hours (Profile), in one-hour blocks for the next 14 days,
 * without times already booked or asked for. One waiting request per referral; the first request for a time wins.
 */
class AppointmentBooking
{
    public const SLOT_MINUTES = 60;
    public const DAYS_AHEAD = 14;
    public const MIN_NOTICE_HOURS = 12;

    public function canBook(Referral $referral): bool
    {
        $seeker = $referral->session?->seeker;

        return $referral->professional_id && $referral->help_seeker_consent && in_array($referral->status, [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS], true)
            && ! $referral->hasPendingCompletion() && $seeker && app(ConsentService::class)->valid($seeker, 'referral', $referral->id)
            && $referral->professional?->user?->is_active;
    }

    /** Open one-hour times, in Philippine Time. */
    public function openSlots(Referral $referral): Collection
    {
        $professional = $referral->professional;
        $hours = $professional?->weekly_availability ?? [];
        if (! $professional || ! $hours) {
            return collect();
        }
        $from = now()->addHours(self::MIN_NOTICE_HOURS);
        $until = now('Asia/Manila')->startOfDay()->addDays(self::DAYS_AHEAD + 1);
        $booked = ReferralAppointment::where('professional_id', $professional->id)->where('status', 'scheduled')
            ->where('ends_at', '>', $from)->where('starts_at', '<', $until)->get(['starts_at', 'ends_at']);
        $asked = AppointmentRequest::where('professional_id', $professional->id)->whereNotNull('active_slot_key')->pluck('active_slot_key')->flip();
        $keys = array_keys(PsychologyProfessional::DAYS);
        $slots = collect();
        for ($day = now('Asia/Manila')->startOfDay(); $day->lt($until); $day = $day->copy()->addDay()) {
            $window = $hours[$keys[($day->dayOfWeekIso - 1)]] ?? null;
            if (empty($window['start']) || empty($window['end'])) {
                continue;
            }
            $end = $day->copy()->setTimeFromTimeString($window['end']);
            for ($start = $day->copy()->setTimeFromTimeString($window['start']); $start->copy()->addMinutes(self::SLOT_MINUTES)->lte($end); $start = $start->copy()->addMinutes(self::SLOT_MINUTES)) {
                $stop = $start->copy()->addMinutes(self::SLOT_MINUTES);
                if ($start->lt($from) || $asked->has(AppointmentRequest::slotKey($professional->id, $start))
                    || $booked->contains(fn ($b) => $b->starts_at->lt($stop) && $b->ends_at->gt($start))) {
                    continue;
                }
                $slots->push(['starts_at' => $start->copy(), 'ends_at' => $stop]);
            }
        }

        return $slots;
    }

    public function pendingFor(Referral $referral): ?AppointmentRequest
    {
        return AppointmentRequest::where('active_referral_id', $referral->id)->first();
    }

    public function request(Referral $referral, User $seeker, string $startsAt, ?string $note): AppointmentRequest
    {
        abort_unless($seeker->role === 'seeker' && $seeker->is_active && $seeker->helpSeeker?->id === $referral->session?->seeker_id, 403);
        try {
            $request = DB::transaction(function () use ($referral, $startsAt, $note) {
                $referral = Referral::with('professional.user', 'session.seeker')->lockForUpdate()->findOrFail($referral->id);
                if (! $this->canBook($referral)) {
                    throw ValidationException::withMessages(['starts_at' => 'Booking is not open for this referral now.']);
                }
                if ($pending = $this->pendingFor($referral)) {
                    throw ValidationException::withMessages(['starts_at' => 'You already asked for '.$this->when($pending).'. Wait for the Professional\'s answer, or cancel that request first.']);
                }
                $start = Carbon::createFromFormat('Y-m-d H:i', $startsAt, 'Asia/Manila');
                $slot = $this->openSlots($referral)->first(fn ($s) => $s['starts_at']->equalTo($start));
                if (! $slot) {
                    throw ValidationException::withMessages(['starts_at' => 'That time is no longer open. Choose another time.']);
                }

                return AppointmentRequest::create(['referral_id' => $referral->id, 'professional_id' => $referral->professional_id,
                    'starts_at' => $slot['starts_at']->copy()->utc(), 'ends_at' => $slot['ends_at']->copy()->utc(), 'status' => AppointmentRequest::PENDING,
                    'seeker_note' => $note ? mb_substr(trim($note), 0, 300) : null,
                    'active_referral_id' => $referral->id, 'active_slot_key' => AppointmentRequest::slotKey($referral->professional_id, $slot['starts_at'])]);
            }, 3);
        } catch (QueryException $e) {
            // Two requests at once: the unique keys keep the first.
            throw ValidationException::withMessages(['starts_at' => $this->pendingFor($referral)
                ? 'You already asked for a time. Wait for the Professional\'s answer.' : 'Someone just asked for that time. Choose another time.']);
        }
        SupportAudit::record('appointment_requested', $request, ['referral_id' => $referral->id]);
        if ($professionalUser = $referral->professional?->user_account_id) {
            Notification::create(['user_account_id' => $professionalUser, 'notification_type' => 'referral', 'title' => 'Appointment request',
                'message' => 'The Seeker asked for '.$this->when($request).'. Approve or decline it on the referral.', 'link' => '/professional/referral/'.$referral->id.'#booking-'.$referral->id]);
        }

        return $request;
    }

    public function cancel(AppointmentRequest $request, User $seeker): void
    {
        abort_unless($seeker->helpSeeker?->id === $request->referral?->session?->seeker_id, 403);
        $done = AppointmentRequest::whereKey($request->id)->where('status', AppointmentRequest::PENDING)
            ->update(['status' => AppointmentRequest::CANCELLED, 'active_referral_id' => null, 'active_slot_key' => null, 'updated_at' => now()]);
        if (! $done) {
            throw ValidationException::withMessages(['starts_at' => 'This request was already answered. Refresh the page.']);
        }
        SupportAudit::record('appointment_request_cancelled', $request);
    }

    public function approve(AppointmentRequest $request, User $professional, string $format, string $details): AppointmentRequest
    {
        return DB::transaction(function () use ($request, $professional, $format, $details) {
            $request = AppointmentRequest::with('referral')->lockForUpdate()->findOrFail($request->id);
            abort_unless($professional->psychologyProfessional?->id === $request->professional_id, 403);
            $this->assertPending($request);
            // The slot keys are released first so the appointment check sees this time as free.
            $request->update(['active_referral_id' => null, 'active_slot_key' => null]);
            $appointment = app(ReferralAppointmentService::class)->schedule($request->referral, [
                'starts_at' => $request->starts_at->copy()->timezone('Asia/Manila')->format('Y-m-d H:i'),
                'ends_at' => $request->ends_at->copy()->timezone('Asia/Manila')->format('Y-m-d H:i'),
                'meeting_format' => $format, 'meeting_details' => $details]);
            $request->update(['status' => AppointmentRequest::APPROVED, 'decided_by' => $professional->id, 'decided_at' => now(), 'appointment_id' => $appointment->id]);
            SupportAudit::record('appointment_request_approved', $request, ['appointment_id' => $appointment->id]);
            Notification::create(['user_account_id' => $request->referral->session->seeker->user_account_id, 'notification_type' => 'referral', 'title' => 'Appointment approved',
                'message' => 'Your Professional approved '.$this->when($request).'.', 'link' => '/seeker/referrals?appointment='.$appointment->id]);

            return $request;
        }, 3);
    }

    public function decline(AppointmentRequest $request, User $professional, string $reason): AppointmentRequest
    {
        return DB::transaction(function () use ($request, $professional, $reason) {
            $request = AppointmentRequest::with('referral.session.seeker')->lockForUpdate()->findOrFail($request->id);
            abort_unless($professional->psychologyProfessional?->id === $request->professional_id, 403);
            $this->assertPending($request);
            $request->update(['status' => AppointmentRequest::DECLINED, 'decided_by' => $professional->id, 'decided_at' => now(), 'decline_reason' => mb_substr(trim($reason), 0, 300),
                'active_referral_id' => null, 'active_slot_key' => null]);
            SupportAudit::record('appointment_request_declined', $request);
            Notification::create(['user_account_id' => $request->referral->session->seeker->user_account_id, 'notification_type' => 'referral', 'title' => 'Choose another time',
                'message' => 'Your Professional could not take '.$this->when($request).'. Choose another time on your referral.', 'link' => '/seeker/referrals']);

            return $request;
        }, 3);
    }

    /** Requests whose time has passed without an answer are cancelled, and the Seeker can choose again. */
    public function expire(): int
    {
        return AppointmentRequest::where('status', AppointmentRequest::PENDING)->where('starts_at', '<=', now())
            ->update(['status' => AppointmentRequest::CANCELLED, 'decline_reason' => 'The time passed before it was answered.', 'active_referral_id' => null, 'active_slot_key' => null, 'updated_at' => now()]);
    }

    public function when(AppointmentRequest $request): string
    {
        return $request->starts_at->copy()->timezone('Asia/Manila')->format('D, M j, g:i A').' PHT';
    }

    private function assertPending(AppointmentRequest $request): void
    {
        if ($request->status !== AppointmentRequest::PENDING) {
            throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($request->label()).'.']);
        }
    }
}
