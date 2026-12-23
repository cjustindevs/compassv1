<?php

namespace App\Http\Controllers;

use App\Models\AppointmentRequest;
use App\Models\Referral;
use App\Services\AdviserScope;
use App\Services\AppointmentBooking;
use App\Services\ReferralMessages;
use App\Services\SeekerNoAnswer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** After the referral (Dec 23): booking from the Professional's hours, Professional and Seeker messages, and no-answer follow-up. */
class ReferralFollowUpController extends Controller
{
    private function back(Request $request, Referral $referral, string $message, string $anchor): RedirectResponse
    {
        $url = match ($request->user()->role) {
            'professional' => route('professional.cases.show', $referral->case_reference),
            'adviser' => route('adviser.referral.show', $referral->case_reference),
            default => route('seeker.referrals'),
        };

        return redirect()->to($url.'#'.$anchor)->with('success', $message);
    }

    public function requestTime(Request $request, Referral $referral): RedirectResponse
    {
        $data = $request->validate(['starts_at' => 'required|date_format:Y-m-d H:i', 'seeker_note' => 'nullable|string|max:300'], ['starts_at.required' => 'Choose a time.']);
        $booking = app(AppointmentBooking::class);
        $made = $booking->request($referral, $request->user(), $data['starts_at'], $data['seeker_note'] ?? null);

        return $this->back($request, $referral, 'You asked for '.$booking->when($made).'. Your Professional will approve it or suggest another time.', 'booking-'.$referral->id);
    }

    public function cancelRequest(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        app(AppointmentBooking::class)->cancel($appointmentRequest, $request->user());

        return $this->back($request, $appointmentRequest->referral, 'Request cancelled. You can choose another time.', 'booking-'.$appointmentRequest->referral_id);
    }

    public function approve(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        abort_unless($request->user()?->role === 'professional' && $request->user()->is_active, 403);
        $data = $request->validate(['meeting_format' => 'required|in:in_person,video,phone', 'meeting_details' => 'required|string|max:2000'],
            ['meeting_details.required' => 'Say where or how to join.']);
        $approved = app(AppointmentBooking::class)->approve($appointmentRequest, $request->user(), $data['meeting_format'], $data['meeting_details']);

        return $this->back($request, $approved->referral, 'Appointment approved for '.app(AppointmentBooking::class)->when($approved).'. The Seeker was told.', 'booking-'.$approved->referral_id);
    }

    public function decline(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        abort_unless($request->user()?->role === 'professional' && $request->user()->is_active, 403);
        $data = $request->validate(['decline_reason' => 'required|string|min:5|max:300'], ['decline_reason.required' => 'Tell the Seeker why, so they can choose another time.']);
        $declined = app(AppointmentBooking::class)->decline($appointmentRequest, $request->user(), $data['decline_reason']);

        return $this->back($request, $declined->referral, 'Request declined. The Seeker was asked to choose another time.', 'booking-'.$declined->referral_id);
    }

    public function sendMessage(Request $request, Referral $referral): RedirectResponse
    {
        $data = $request->validate(['body' => 'required|string|max:2000'], ['body.required' => 'Write a message first.']);
        app(ReferralMessages::class)->send($referral, $request->user(), $data['body']);

        return $this->back($request, $referral, 'Message sent.', 'messages-'.$referral->id);
    }

    public function keepWaiting(Request $request, Referral $referral): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'adviser' && $user->is_active && $referral->adviser_id === app(AdviserScope::class)->actor($user)->id, 403);
        app(SeekerNoAnswer::class)->keepWaiting($referral, $user);

        return $this->back($request, $referral, 'You will keep waiting. The Seeker gets reminders again and you are told if they still do not answer.', 'progress-'.$referral->id);
    }
}
