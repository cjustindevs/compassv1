<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferralAppointmentService
{
    public function respond(ReferralAppointment $appointment, string $decision): void
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'seeker' && Auth::user()->helpSeeker?->id === $appointment->referral->session->seeker_id, 403);
        DB::transaction(function () use ($appointment, $decision) {
            // Match completion review's lock order to avoid calendar/review deadlocks.
            $referral = Referral::lockForUpdate()->findOrFail($appointment->referral_id);
            $appointment = ReferralAppointment::lockForUpdate()->findOrFail($appointment->id);
            if ($decision !== 'reschedule_requested' || $appointment->status !== 'scheduled' || ! $appointment->starts_at->isFuture() || ! $referral->help_seeker_consent || ! in_array($referral->status, ['accepted', 'in_progress'], true) || ! app(ConsentService::class)->valid($referral->session->seeker, 'referral', $referral->id)) {
                throw ValidationException::withMessages(['decision' => 'This appointment is no longer available for a response. Refresh the referral details.']);
            }
            if ($appointment->seeker_response === $decision) {
                return;
            }
            $appointment->update(['seeker_response' => $decision, 'responded_at' => now()]);
            SupportAudit::record('appointment_seeker_response', $appointment, ['decision' => $decision]);
            foreach (array_unique(array_filter([$referral->professional?->user_account_id, $referral->adviser?->user_account_id])) as $recipient) {
                Notification::create(['user_account_id' => $recipient, 'title' => 'New schedule requested', 'message' => 'The seeker asked for another appointment time. Open the referral to set a new one.', 'notification_type' => 'referral', 'link' => $recipient === $referral->professional?->user_account_id ? '/professional/referral/'.$referral->id : '/adviser/referral/'.$referral->id]);
            }
        });
    }

    public function sendReminders(): void
    {
        ReferralAppointment::where('status', 'scheduled')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addHour()])->eachById(function ($row) {
            DB::transaction(function () use ($row) {
                $appointment = ReferralAppointment::lockForUpdate()->findOrFail($row->id);
                $referral = $appointment->referral;
                if ($appointment->reminded_at || $appointment->status !== 'scheduled' || ! $appointment->starts_at->isFuture() || ! $referral->help_seeker_consent || ! in_array($referral->status, ['accepted', 'in_progress'], true) || ! app(ConsentService::class)->valid($referral->session->seeker, 'referral', $referral->id)) {
                    return;
                }
                // No reminder for an appointment whose Professional was deactivated: their Adviser is rearranging it.
                if (! PsychologyProfessional::whereKey($appointment->professional_id)->whereHas('user', fn ($query) => $query->where('is_active', true))->exists()) {
                    return;
                }
                Notification::create(['user_account_id' => $referral->session->seeker->user_account_id, 'title' => 'Appointment reminder', 'message' => 'Your appointment starts within an hour. Open the appointment details.', 'notification_type' => 'referral', 'link' => '/seeker/referrals?appointment='.$appointment->id]);
                $appointment->update(['reminded_at' => now()]);
            });
        });
    }

    public function schedule(Referral $referral, array $data): ReferralAppointment
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'professional', 403);
        $professionalId = Auth::user()->psychologyProfessional?->id;
        abort_unless($professionalId && $referral->professional_id === $professionalId, 403);

        return DB::transaction(function () use ($referral, $data, $professionalId) {
            // Serialize all calendar changes for this professional, including different referrals.
            PsychologyProfessional::whereKey($professionalId)->lockForUpdate()->firstOrFail();
            $referral = Referral::whereKey($referral->id)->lockForUpdate()->firstOrFail();
            abort_unless($referral->professional_id === $professionalId && $referral->approved_at && $referral->help_seeker_consent && in_array($referral->status, ['accepted', 'in_progress'], true), 409, 'This referral can no longer be scheduled. Refresh the page to see its current status.');
            abort_unless(app(ConsentService::class)->valid($referral->session->seeker, 'referral', $referral->id), 409, 'Current referral consent is required.');
            abort_if($referral->hasPendingCompletion(), 409, 'Awaiting Adviser completion review. Request follow-up before changing the appointment.');
            $start = Carbon::parse($data['starts_at'], 'Asia/Manila')->utc();
            $end = Carbon::parse($data['ends_at'], 'Asia/Manila')->utc();
            // Time problems go back to the form as field errors, not a bare error page.
            if (! $start->isFuture()) {
                throw ValidationException::withMessages(['starts_at' => 'Choose a start time that has not passed yet.']);
            }
            if (! $end->greaterThan($start)) {
                throw ValidationException::withMessages(['ends_at' => 'Choose an end time after the start time.']);
            }
            $current = ReferralAppointment::where('referral_id', $referral->id)->where('status', 'scheduled')->lockForUpdate()->first();
            // An appointment whose time is over took place: record it as completed so the next one can be set.
            if ($current && $current->ends_at->isPast()) {
                $current->update(['status' => 'completed']);
                SupportAudit::record('appointment_completion_disposition', $current, ['disposition' => 'completed', 'by' => 'next_appointment_set']);
                $current = null;
            }
            abort_if($current && $current->starts_at->isPast(), 409, 'This appointment is happening now. Set the next time after it ends.');
            if (ReferralAppointment::where('professional_id', $professionalId)->where('status', 'scheduled')
                ->where('referral_id', '!=', $referral->id)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'This time overlaps another of your appointments. Choose a different time.']);
            }
            if ($current) {
                $current->update(['status' => 'rescheduled']);
            }
            $appointment = ReferralAppointment::create(['referral_id' => $referral->id, 'professional_id' => $professionalId, 'created_by' => Auth::id(),
                'starts_at' => $start, 'ends_at' => $end, 'meeting_format' => $data['meeting_format'] ?? null, 'meeting_details' => $data['meeting_details'], 'replaces_id' => $current?->id]);
            SupportAudit::record('referral_appointment_scheduled', $appointment, ['referral_id' => $referral->id, 'replaces_id' => $current?->id]);
            // The helper raised the referral and coordinates with the seeker, so
            // they must be told when a professional books or moves a session.
            $seekerId = $referral->session->seeker->user_account_id;
            $helperId = $referral->session->helper?->user_account_id;
            $links = [
                $seekerId => '/seeker/referrals?appointment='.$appointment->id,
                $helperId => '/helper/chat/'.$referral->session_id,
                $referral->adviser?->user_account_id => '/adviser/referral/'.$referral->id,
                Auth::id() => '/professional/referral/'.$referral->id,
            ];
            foreach ($links as $recipient => $link) {
                if (! $recipient) {
                    continue;
                }
                Notification::create(['user_account_id' => $recipient, 'title' => 'Referral appointment updated', 'message' => 'Open the referral to review the appointment details.', 'notification_type' => 'referral', 'type_icon' => 'fa-calendar', 'link' => $link]);
            }

            return $appointment;
        }, 3);
    }
}
