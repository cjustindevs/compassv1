<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Referral;
use App\Models\SessionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfessionalReferralController extends Controller
{
    public function schedule(Request $request, Referral $referral)
    {
        $data = $request->validate(['meeting_format'=>'nullable|in:in_person,video,phone','starts_at'=>'required|date_format:Y-m-d\\TH:i','ends_at'=>'required|date_format:Y-m-d\\TH:i','meeting_details'=>'required|string|max:2000']);
        try {
            app(\App\Services\ReferralAppointmentService::class)->schedule($referral, $data);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            // A referral that changed state (consent withdrawn, completion pending, appointment started)
            // returns the Professional to the form with the reason. API callers keep the status code.
            if ($request->expectsJson() || $e->getStatusCode() !== 409) {
                throw $e;
            }

            return back()->withInput()->withErrors(['appointment' => $e->getMessage() ?: 'This appointment can no longer be changed. Refresh the page.']);
        }
        return back()->with('success','Appointment saved. The seeker has been notified.');
    }

    public function index()
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        $referrals = Referral::with(['session.seeker:id,id,generated_alias', 'helper:id,id,first_name,last_name', 'adviser:id,id,first_name,last_name'])
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        // Group by pipeline stage
        $pending = $referrals->where('status', Referral::STATUS_PENDING_PROFESSIONAL);
        $accepted = $referrals->where('status', Referral::STATUS_ACCEPTED);
        $inProgress = $referrals->where('status', Referral::STATUS_IN_PROGRESS);
        $completed = $referrals->whereIn('status', Referral::COMPLETED_STATUSES);
        $declined = $referrals->where('status', Referral::STATUS_DECLINED);

        return view('professional.referrals', compact(
            'referrals',
            'pending',
            'accepted',
            'inProgress',
            'completed',
            'declined'
        ));
    }

    public function show($id)
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        $referral = Referral::with([
            'session',
            'session.seeker',
            'session.helper',
            'session.concern',
            'helper',
            'adviser',
            'professional',
            'professionalNotes',
        ])
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->findOrFail($id);

        // Session documentation from the helper flow
        $sessionReports = SessionReport::where('session_id', $referral->session_id)
            ->orderByDesc('created_at')
            ->get();

        return view('professional.referral-detail', compact('referral', 'sessionReports'));
    }

    public function accept(Request $request, $id)
    {
        $professional = Auth::user()->psychologyProfessional;

        $referral = Referral::professionalAuthorized()->where('professional_id', $professional->id)
            ->where('status', Referral::STATUS_PENDING_PROFESSIONAL)
            ->findOrFail($id);

        app(\App\Services\ReferralManagementService::class)->acceptReferral($referral, $professional, $request->only(['starts_at','ends_at','meeting_format','meeting_details']));

        $alias = $referral->session?->seeker?->generated_alias ?? 'Anonymous';

        // Notify the adviser
        if ($referral->adviser?->user_account_id) {
            Notification::create([
                'user_account_id' => $referral->adviser->user_account_id,
                'title' => 'Referral Accepted',
                'message' => 'A professional accepted the referral for ' . $alias . ', set the first appointment and started the case.',
                'notification_type' => 'referral',
                'type_icon' => 'fa-circle-check',
                'link' => '/adviser/referral/' . $referral->id,
            ]);
        }

        // Notify the helper who made the referral
        if ($referral->helper?->user_account_id) {
            Notification::create([
                'user_account_id' => $referral->helper->user_account_id,
                'title' => 'Referral Accepted',
                'message' => 'A psychology professional accepted your referral for ' . $alias . '.',
                'notification_type' => 'referral',
                'type_icon' => 'fa-circle-check',
                'link' => '/helper/cases',
            ]);
        }

        return redirect()->route('professional.cases.show', $referral->fresh()->case_reference)
            ->with('success', 'Referral accepted. The case is open and the Seeker was told about the appointment.');
    }

    public function decline(Request $request, $id)
    {
        $validated = $request->validate([
            'decline_reason' => 'required|string|max:500',
        ]);

        $professional = Auth::user()->psychologyProfessional;

        $referral = Referral::professionalAuthorized()->where('professional_id', $professional->id)
            ->where('status', Referral::STATUS_PENDING_PROFESSIONAL)
            ->findOrFail($id);

        app(\App\Services\ReferralManagementService::class)->declineProfessional($referral, $validated['decline_reason']);

        return redirect()->route('professional.referrals')
            ->with('info', 'Referral declined. The adviser has been notified.');
    }

    public function startCase($id)
    {
        $professional = Auth::user()->psychologyProfessional;

        $referral = Referral::professionalAuthorized()->where('professional_id', $professional->id)
            ->where('status', Referral::STATUS_ACCEPTED)
            ->findOrFail($id);

        app(\App\Services\ReferralManagementService::class)->updateReferralOutcome($referral, ['status'=>Referral::STATUS_IN_PROGRESS]);

        // Notify the adviser that work has begun
        if ($referral->adviser?->user_account_id) {
            Notification::create([
                'user_account_id' => $referral->adviser->user_account_id,
                'title' => 'Case Started',
                'message' => 'Professional intervention has started for ' . ($referral->session?->seeker?->generated_alias ?? 'Anonymous') . '.',
                'notification_type' => 'referral',
                'type_icon' => '▶️',
                'link' => '/adviser/referral/' . $referral->id,
            ]);
        }

        return redirect()->route('professional.cases')
            ->with('success', 'Case started successfully.');
    }
}
