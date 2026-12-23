<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ProfessionalNote;
use App\Models\Referral;
use App\Services\ProfessionalSeekerPage;
use App\Services\ReferralManagementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ProfessionalCaseController extends Controller
{
    private function caseId($reference): int
    {
        if (ctype_digit((string) $reference) && strlen((string) $reference) < 20) {
            return (int) $reference;
        }
        try {
            $value = Crypt::decryptString(hex2bin($reference));
            abort_unless(ctype_digit($value), 404);

            return (int) $value;
        } catch (\Throwable $e) {
            abort(404);
        }
    }

    public function index()
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        return view('professional.my-seekers', app(\App\Services\ProfessionalSeekerList::class)->for($professional) + [
            'tab' => 'active',
        ]);
    }

    public function show($id)
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        $case = Referral::with([
            'session',
            'session.seeker',
            'session.helper',
            'session.concern',
            'helper',
            'adviser',
            'professionalNotes',
        ])
            ->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', array_merge(Referral::ACTIVE_STATUSES, Referral::COMPLETED_STATUSES))
            ->findOrFail($this->caseId($id));

        if (ctype_digit((string) $id) && strlen((string) $id) < 20) {
            return redirect()->route('professional.cases.show', $case->case_reference);
        }

        return view('professional.seeker', app(ProfessionalSeekerPage::class)->data($case, $professional) + [
            'tab' => in_array(request('tab'), ProfessionalSeekerPage::TABS, true) ? request('tab') : 'overview',
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:'.Referral::STATUS_IN_PROGRESS.','.Referral::STATUS_COMPLETED.','.Referral::STATUS_CLOSED,
            'outcome' => 'nullable|string|min:10|max:2000', 'follow_up_required' => 'nullable|boolean', 'follow_up_notes' => 'nullable|string|max:2000',
        ]);

        $professional = Auth::user()->psychologyProfessional;

        $case = Referral::professionalAuthorized()->where('professional_id', $professional->id)
            ->findOrFail($this->caseId($id));

        app(ReferralManagementService::class)->updateReferralOutcome($case, $validated);

        $messages = [
            Referral::STATUS_IN_PROGRESS => 'Case marked as in progress.',
            Referral::STATUS_COMPLETED => 'Referral completed and closed. The Adviser was notified and can reopen it within 7 days.',
            Referral::STATUS_CLOSED => 'Referral completed and closed. The Adviser was notified and can reopen it within 7 days.',
        ];

        return redirect()->route('professional.cases.show', $case->case_reference)
            ->with('success', $messages[$validated['status']]);
    }

    public function addNotes(Request $request, $id)
    {
        $validated = $request->validate([
            'intervention_type' => ['required', 'string', \Illuminate\Validation\Rule::in(ProfessionalNote::NOTE_TYPES)],
            'intervention_other' => 'nullable|required_if:intervention_type,other|string|max:120',
            'notes' => 'required|string|max:5000',
            'follow_up_plan' => 'nullable|string|max:5000',
            // Dec 23: the follow-up date and the next appointment are one field (schedule_next).
            'schedule_next' => 'nullable|boolean',
            'shared_with_adviser' => 'nullable|boolean',
            'next_starts_at' => 'nullable|required_if_accepted:schedule_next|date_format:Y-m-d\\TH:i',
            'next_ends_at' => 'nullable|required_if_accepted:schedule_next|date_format:Y-m-d\\TH:i',
            'next_meeting_format' => 'nullable|in:in_person,video,phone',
            'next_meeting_details' => 'nullable|required_if_accepted:schedule_next|string|max:2000',
        ], [
            'intervention_other.required_if' => 'Name the type of intervention.',
            'next_starts_at.required_if_accepted' => 'Choose when the next appointment starts.',
            'next_ends_at.required_if_accepted' => 'Choose when the next appointment ends.',
            'next_meeting_details.required_if_accepted' => 'Say where or how to join the next appointment.',
        ]);

        $professional = Auth::user()->psychologyProfessional;

        $case = Referral::professionalAuthorized()->where('professional_id', $professional->id)
            ->findOrFail($this->caseId($id));

        // The next appointment is saved first: if its time is not valid, nothing is saved and the
        // form comes back with the reason. Both steps refuse a referral that is no longer active.
        $scheduled = false;
        if ($request->boolean('schedule_next')) {
            try {
                app(\App\Services\ReferralAppointmentService::class)->schedule($case, [
                    'starts_at' => $validated['next_starts_at'], 'ends_at' => $validated['next_ends_at'],
                    'meeting_format' => $validated['next_meeting_format'] ?? null, 'meeting_details' => $validated['next_meeting_details'],
                ]);
            } catch (\Illuminate\Validation\ValidationException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(collect($e->errors())
                    ->mapWithKeys(fn ($messages, $field) => ['next_'.$field => $messages])->all());
            }
            $scheduled = true;
        }

        DB::transaction(function () use ($case, $professional, $validated) {
            // Serialize notes against completion submission and confirmation.
            $case = Referral::lockForUpdate()->findOrFail($case->id);
            abort_unless($case->professional_id === $professional->id && $case->approved_at && $case->help_seeker_consent, 409);
            // A concluded case must not accrue new clinical notes, which would
            // rewrite the record of work that already ended.
            abort_unless(
                in_array($case->status, [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS], true),
                409,
                'Notes can only be added while the case is active.'
            );

            abort_if($case->hasPendingCompletion(), 409, 'Awaiting Adviser completion review. Follow-up notes can be added after the Adviser requests follow-up.');

            ProfessionalNote::create([
                'referral_id' => $case->id,
                'professional_id' => $professional->id,
                'session_id' => $case->session_id,
                'intervention_type' => $validated['intervention_type'],
                'intervention_other' => $validated['intervention_type'] === 'other' ? trim((string) $validated['intervention_other']) : null,
                'notes' => $validated['notes'],
                'follow_up_plan' => $validated['follow_up_plan'] ?? null,
                'shared_with_adviser' => (bool) ($validated['shared_with_adviser'] ?? false),
            ]);

            // Opening a case for the first time moves it to in_progress
            if ($case->status === Referral::STATUS_ACCEPTED) {
                app(ReferralManagementService::class)->updateReferralOutcome($case, ['status' => Referral::STATUS_IN_PROGRESS]);
            }

        }, 3);

        return redirect()->route('professional.cases.show', [$case->case_reference, 'tab' => 'notes'])
            ->with('success', $scheduled ? 'Note saved and the next appointment set. The Seeker was told the new time.' : 'Note saved.');
    }

    /**
     * Raise a safety concern about the Seeker. Urgent opens an emergency case for the
     * emergency responders straight away; a concern tells the Adviser and is kept as a note.
     */
    public function raiseConcern(Request $request, $id)
    {
        $data = $request->validate([
            'level' => 'required|in:urgent,concern',
            'details' => 'required|string|min:10|max:2000',
        ], ['details.min' => 'Describe the concern in at least 10 characters.']);
        $professional = Auth::user()->psychologyProfessional;
        $case = Referral::with(['session.seeker', 'adviser'])->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', array_merge([Referral::STATUS_PENDING_PROFESSIONAL], Referral::ACTIVE_STATUSES))
            ->findOrFail($this->caseId($id));
        abort_unless($case->session && $case->session->seeker, 409, 'This referral has no Seeker record to report on.');

        ProfessionalNote::create([
            'referral_id' => $case->id, 'professional_id' => $professional->id, 'session_id' => $case->session_id,
            'intervention_type' => 'safety_concern',
            'notes' => ($data['level'] === 'urgent' ? 'Urgent safety concern: ' : 'Safety concern: ').trim($data['details']),
        ]);

        if ($data['level'] === 'urgent') {
            $alert = app(\App\Services\EmergencyEscalationService::class)->escalateEmergency($case->session, $case->session->seeker, [
                'reason' => 'Raised by the Professional on referral #'.$case->id.': '.trim($data['details']),
                'rule_code' => 'professional_reported', 'preserve_classification' => true, 'fresh_report' => true, 'referral_id' => $case->id,
            ]);
            \App\Services\SupportAudit::record('professional_safety_concern', $case, ['level' => 'urgent', 'emergency_alert_id' => $alert->id]);

            return redirect()->route('professional.cases.show', [$case->case_reference, 'tab' => 'safety'])
                ->with('success', 'Emergency case #'.$alert->id.' opened. The emergency responders and the Adviser were alerted. If the Seeker is in immediate danger, call 911 now.');
        }

        $toAdviser = $this->notifyCaseOwner($case, 'Safety concern from the Professional',
            'Referral #'.$case->id.': '.\Illuminate\Support\Str::limit(trim($data['details']), 200));
        \App\Services\SupportAudit::record('professional_safety_concern', $case, ['level' => 'concern']);

        return redirect()->route('professional.cases.show', [$case->case_reference, 'tab' => 'safety'])
            ->with('success', $toAdviser ? 'Concern sent to the Adviser and saved in the notes.'
                : 'This referral has no active Adviser, so the concern went to the Moderators. It is saved in the notes.');
    }

    /** Ask the Adviser to hand the Seeker to another Professional. The Adviser chooses who. */
    public function requestHandoff(Request $request, $id)
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:1000'], ['reason.min' => 'Give the reason in at least 10 characters.']);
        $professional = Auth::user()->psychologyProfessional;
        $case = Referral::with('adviser')->professionalAuthorized()->where('professional_id', $professional->id)
            ->whereIn('status', Referral::ACTIVE_STATUSES)
            ->findOrFail($this->caseId($id));

        $recent = ProfessionalNote::where('referral_id', $case->id)->where('intervention_type', 'handoff_request')
            ->where('created_at', '>=', now()->subDay())->exists();
        if ($recent) {
            return redirect()->route('professional.cases.show', [$case->case_reference, 'tab' => 'safety'])
                ->with('info', 'You already asked the Adviser for a hand-off today. They will contact you.');
        }

        ProfessionalNote::create([
            'referral_id' => $case->id, 'professional_id' => $professional->id, 'session_id' => $case->session_id,
            'intervention_type' => 'handoff_request', 'notes' => trim($data['reason']),
        ]);
        $toAdviser = $this->notifyCaseOwner($case, 'Hand-off requested',
            'Referral #'.$case->id.': the Professional asks to hand this Seeker to another Professional. Reason: '.\Illuminate\Support\Str::limit(trim($data['reason']), 200));
        \App\Services\SupportAudit::record('professional_handoff_requested', $case);

        return redirect()->route('professional.cases.show', [$case->case_reference, 'tab' => 'safety'])
            ->with('success', ($toAdviser ? 'Hand-off request sent to the Adviser.'
                : 'This referral has no active Adviser, so the hand-off request went to the Moderators to assign one.')
                .' You stay responsible until another Professional accepts.');
    }

    /**
     * Tell the referral's Adviser when that account is active. Otherwise tell the active Moderators and
     * Administrators, linked to the assignment queue they can open. Returns true when the Adviser was told.
     */
    private function notifyCaseOwner(Referral $case, string $title, string $message): bool
    {
        $adviser = $case->adviser?->user;
        $toAdviser = $adviser && $adviser->is_active && $adviser->role === 'adviser';
        $recipients = $toAdviser ? [$adviser->id]
            : \App\Models\User::where('is_active', true)->whereIn('role', ['moderator', 'admin'])->pluck('id')->all();
        foreach ($recipients as $recipient) {
            \App\Models\Notification::create([
                'user_account_id' => $recipient, 'title' => $title,
                'message' => $toAdviser ? $message : $message.' This referral has no active Adviser; assign one.',
                'notification_type' => 'referral', 'link' => $toAdviser ? '/adviser/referral/'.$case->id : '/moderator/referrals/unassigned',
            ]);
        }

        return $toAdviser;
    }
}
