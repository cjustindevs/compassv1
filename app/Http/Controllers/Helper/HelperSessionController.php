<?php

namespace App\Http\Controllers\Helper;

use App\Events\EmergencyTriggered;
use App\Events\ModeratorAlert;
use App\Events\ReferralRecommended;
use App\Events\SessionEnded;
use App\Http\Controllers\Controller;
use App\Models\Helper;
use App\Models\IncidentReport;
use App\Models\Notification;
use App\Models\Referral;
use App\Models\ScreeningResponse;
use App\Models\Session;
use App\Models\User;
use App\Services\EmergencyEscalationService;
use App\Services\HelperDocumentationService;
use App\Services\HelperMatchingService;
use App\Services\HelperReadinessService;
use App\Services\ReferralForm;
use App\Services\ReferralManagementService;
use App\Services\SeekerHistoryService;
use App\Services\SeekerWorkflowService;
use App\Services\HelperWorkflowMaintenance;
use App\Services\SessionDurationService;
use App\Traits\BroadcastsSafely;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Support\DocumentationGuide;

class HelperSessionController extends Controller
{
    use BroadcastsSafely;

    public function __construct(
        protected HelperChatController $chat,
    ) {}

    public function preSessionAssessment(int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker', 'concern', 'screeningResponses'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        if ($session->session_status !== Session::STATUS_HELPER_ASSIGNED) {
            return redirect()->route('helper.dashboard')
                ->with('error', 'This session is no longer pending.');
        }

        $screeningSummary = $this->getScreeningSummary($session);
        $history = app(SeekerHistoryService::class)->forBrief($session, $helper);
        // The Helper has now seen the Seeker's history; accepting checks for this.
        session()->put(SeekerHistoryService::seenKey($session->id), now()->timestamp);
        // Only an unaccepted recommendation expires; once accepted, the Helper can start any time.
        $timeRemaining = ! $session->helper_accepted_at && $session->pre_session_brief_expires_at
            ? (int) max(0, now()->diffInSeconds($session->pre_session_brief_expires_at, false))
            : null;

        // An emergency and another request waiting together: accepting this one returns the other to the queue.
        $otherWaiting = ! $session->helper_accepted_at && $session->session_status === Session::STATUS_HELPER_ASSIGNED
            ? app(\App\Services\PairedOffers::class)->waiting($session->helper)->first(fn (Session $offer) => $offer->id !== $session->id && ! $offer->pre_session_brief_expires_at?->isPast())
            : null;

        return view('helper.pre-session-assessment', compact('session', 'screeningSummary', 'history', 'timeRemaining', 'otherWaiting'));
    }

    /** The brief's one button: accept the recommendation (if not yet) and start the session. */
    public function acceptAndStart(int $id)
    {
        \App\Support\HelperCaseActionLog::record('accept_and_start', request(), $id);
        $user = Auth::user();
        $session = Session::with(['seeker', 'helper'])->where('helper_id', $user->helper?->id)->findOrFail($id);
        if ($session->isActive()) {
            return redirect()->route('helper.session.chat', $session->id);
        }
        if ($session->session_status !== Session::STATUS_HELPER_ASSIGNED) {
            return redirect()->route('helper.cases')->with('error', 'This request is no longer waiting for you.');
        }

        if (! $session->helper_accepted_at && ! $session->pre_session_brief_expires_at?->isPast() && ! session()->has(SeekerHistoryService::seenKey($session->id))) {
            return redirect()->route('helper.session.pre-assessment', $session->id)
                ->with('info', 'Read the Seeker\'s session history in the brief before you accept.');
        }
        $workflow = app(SeekerWorkflowService::class);
        try {
            if (! $session->helper_accepted_at) {
                $session = $workflow->accept($user, $session, false);
            }
            $session = $workflow->start($user, $session->fresh());
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 409 && $session->pre_session_brief_expires_at?->isPast() && ! $session->fresh()->helper_accepted_at) {
                app(HelperWorkflowMaintenance::class)->releaseRecommendation($session, 'expired');

                return redirect()->route('helper.cases')->with('error', $e->getMessage());
            }

            return redirect()->route('helper.session.pre-assessment', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('helper.session.chat', $session->id)
            ->with('success', 'Session started. You can now communicate with the help seeker.');
    }

    public function startSessionFromPreAssessment(int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::where('helper_id', $helper->id)->findOrFail($id);

        if ($session->session_status !== Session::STATUS_HELPER_ASSIGNED) {
            return redirect()->route('helper.dashboard')
                ->with('error', 'This session is no longer pending.');
        }

        try {
            $session = app(SeekerWorkflowService::class)->start(Auth::user(), $session);
        } catch (HttpException $e) {
            return redirect()->route('helper.session.pre-assessment', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('helper.session.chat', $session->id)
            ->with('success', 'Session started. You can now communicate with the help seeker.');
    }

    public function getScreeningSummary(Session $session): array
    {
        // Never borrow a newer screening from another request by this Seeker.
        $records = $session->screeningResponses->sortBy('id');
        $responses = [];
        foreach ($records as $record) $responses = array_replace($responses, $record->responses ?? []);
        $summary = $this->createScreeningSummary($responses);
        return [
            'concern_category' => $session->concern_label ?? $responses['concern_category'] ?? 'Not specified',
            'description' => $responses['concern_description'] ?? $responses['description'] ?? null,
            'custom_concern' => $responses['custom_concern'] ?? null,
            'summary' => $records->isEmpty() ? 'No request-linked screening summary available.' : $summary['text'],
            'indicators' => $summary['indicators'],
            'is_emergency' => $session->risk_level === 'emergency',
        ];
    }

    private function createScreeningSummary(array $responses): array
    {
        $indicators = [];
        $summaryParts = [];

        foreach ([
            'severe_distress' => 'reports severe emotional distress',
            'recurring_distress' => 'experiencing recurring emotional distress',
            'difficulty_coping' => 'reports difficulty coping',
        ] as $key => $text) {
            if (in_array($responses[$key] ?? null, [true, 1, '1', 'yes'], true)) {
                $indicators[] = $key;
                $summaryParts[] = $text;
            }
        }

        $safetyIndicators = [];
        foreach ([
            'current_suicide_plan' => 'reports current suicidal thoughts with plan',
            'suicidal_thoughts' => 'reports suicidal thoughts',
            'recent_self_harm' => 'has recent self-harm history',
        ] as $key => $text) {
            if (in_array($responses[$key] ?? null, [true, 1, '1', 'yes'], true)) {
                $indicators[] = $key;
                $safetyIndicators[] = $text;
            }
        }

        $functionalImpacts = [];
        foreach ([
            'sleep_affected' => 'sleep affected',
            'concentration_affected' => 'concentration affected',
            'attendance_affected' => 'attendance affected',
            'relationships_affected' => 'relationships affected',
        ] as $key => $text) {
            if (in_array($responses[$key] ?? null, [true, 1, '1', 'yes'], true)) {
                $functionalImpacts[] = $text;
            }
        }

        $text = '';
        if ($safetyIndicators !== []) {
            $text .= 'Safety concern: '.implode('; ', $safetyIndicators).'. ';
        }
        if ($summaryParts !== []) {
            $text .= 'The seeker '.implode('; ', $summaryParts).'. ';
        }
        if ($functionalImpacts !== []) {
            $text .= 'Affected areas: '.implode(', ', $functionalImpacts).'. ';
        }

        return [
            'text' => $text !== '' ? $text : 'Seeker completed screening. Review the recorded concern and screening responses before starting support.',
            'indicators' => $indicators,
            'safety_indicators' => $safetyIndicators,
            'functional_impacts' => $functionalImpacts,
        ];
    }

    /**
     * Route: helper.session.chat → delegate to the chat controller.
     */
    public function chat(string $id)
    {
        abort_unless(Auth::user()?->role === 'helper' && Auth::user()?->is_active, 403);
        if (ctype_digit($id) && strlen($id) < 20) {
            $session = Session::where('helper_id', Auth::user()->helper?->id)->findOrFail($id);

            return redirect()->route('helper.session.chat', bin2hex(Crypt::encryptString((string) $session->id)));
        }
        try {
            $decoded = Crypt::decryptString(hex2bin($id));
            abort_unless(ctype_digit($decoded), 404);
        } catch (\Throwable $e) {
            abort(404);
        }
        Session::where('helper_id', Auth::user()->helper?->id)->findOrFail((int) $decoded);

        return $this->chat->show((int) $decoded);
    }

    /**
     * Route: helper.session.chat.send → delegate to the chat controller.
     */
    public function sendMessage(Request $request, int $id)
    {
        return $this->chat->send($request, $id);
    }

    /** Open the existing support room with live voice controls. */
    public function voice(int $id)
    {
        abort_unless(config('voice.enabled'), 503, 'Voice is unavailable. Please use text chat.');

        return $this->chat((string) $id);
    }

    /** Retired placeholder endpoints never start or complete a support session. */
    public function startVoice(Request $request, int $id)
    {
        abort_unless(config('voice.enabled'), 503, 'Voice is unavailable.');
        abort(410, 'Use the voice controls in your session room.');
    }

    public function endVoice(Request $request, int $id)
    {
        abort_unless(config('voice.enabled'), 503, 'Voice is unavailable.');
        abort(410, 'Use Leave call in your session room. End session remains a separate action.');
    }

    /**
     * Show the session documentation (notes) page.
     */
    public function notes(int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker', 'concern', 'report'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        $report = $session->report;

        $skills = collect(HelperReadinessService::SKILLS)
            ->mapWithKeys(fn (string $skill) => [$skill => ucwords(str_replace('_', ' ', $skill))])
            ->all();

        return view('helper.notes', compact('session', 'report', 'skills'));
    }

    /**
     * Store the session report (documentation) in the database.
     */
    public function storeNotes(Request $request, int $id)
    {
        $validated = $request->validate([
            'help_seeker_condition' => 'nullable|string|max:500',
            'session_summary' => 'required|string|max:2000',
            'observations' => DocumentationGuide::rules('observations'),
            'actions_taken' => 'required|string|max:2000',
            'risk_level_assessed' => 'nullable|in:low,moderate,high,emergency',
            'session_result' => 'required|in:stable,needs_follow_up,needs_referral',
            'follow_up_plan' => ['nullable', 'string', 'max:2000', Rule::requiredIf(in_array($request->input('session_result'), ['needs_follow_up', 'needs_referral'], true))],
            'personal_reflection' => DocumentationGuide::rules('personal_reflection', false),
            'skills_applied' => 'nullable|array',
            'skills_applied.*' => ['string', 'max:50', Rule::in(HelperReadinessService::SKILLS)],
            'correction_reason' => 'nullable|string|max:1000',
        ], DocumentationGuide::messages());

        $session = Session::where('helper_id', Auth::user()->helper->id)->findOrFail($id);

        $hasReflection = filled($validated['personal_reflection'] ?? null) || ! empty($validated['skills_applied'] ?? []);
        app(HelperDocumentationService::class)->save(Auth::user(), $session, $validated, $hasReflection ? 'both' : 'summary');

        if ($session->fresh()->documentation_status === 'submitted') return redirect()->route('helper.cases')->with('completion_notice',[
            'title'=>'Documentation submitted.', 'message'=>'Your summary and reflection have been saved.',
            'url'=>route('helper.cases'), 'label'=>'Back to assigned cases',
        ]);

        return back()->with('success', 'Session notes saved successfully.');
    }

    /**
     * Store the helper's personal reflection and applied skills. The reflection
     * is private between the helper and their adviser.
     */
    public function storeReflection(Request $request, int $id)
    {
        $validated = $request->validate([
            'personal_reflection' => DocumentationGuide::rules('personal_reflection'),
            'skills_applied' => 'required|array|min:1',
            'skills_applied.*' => ['string', 'max:50', Rule::in(HelperReadinessService::SKILLS)],
            'correction_reason' => 'nullable|string|max:1000',
        ], DocumentationGuide::messages());

        $session = Session::where('helper_id', Auth::user()->helper->id)->findOrFail($id);

        app(HelperDocumentationService::class)->save(Auth::user(), $session, $validated, 'reflection');

        if ($session->fresh()->documentation_status === 'submitted') return redirect()->route('helper.cases')->with('completion_notice',[
            'title'=>'Documentation submitted.', 'message'=>'Your summary and reflection have been saved.',
            'url'=>route('helper.cases'), 'label'=>'Back to assigned cases',
        ]);

        return back()->with('success', 'Personal reflection saved.');
    }

    /**
     * Flag a session as an emergency: escalate to moderators/advisers
     * and record an incident report.
     */
    public function flagEmergency(Request $request, int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker', 'seeker.user'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'description' => 'required|string|max:1000',
            'immediate_action' => 'nullable|string|max:500',
        ]);

        app(SessionDurationService::class)->expire($session);
        abort_unless($session->canReportEmergency(), 409, 'A participant message or connected voice call is required before reporting an emergency.');

        [$incident, $alert, $created] = DB::transaction(function () use ($session, $validated) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->canReportEmergency(), 409, 'A live conversation is required to report an emergency.');
            $incident = IncidentReport::where('session_id', $session->id)
                ->where('incident_category', 'emergency_flag')
                ->whereIn('status', ['open', 'under_review', 'escalated'])
                ->lockForUpdate()->first();
            if ($incident) {
                if (! $incident->emergency_alert_id && ! $session->emergencyAlerts()->whereNotIn('status', ['resolved', 'closed'])->exists()) {
                    $alert = app(EmergencyEscalationService::class)->escalateEmergency($session, $session->seeker, [
                        'reason' => $incident->description, 'preserve_classification' => true, 'chat_incident_id' => $incident->id, 'type' => 'helper_chat_report']);
                    $incident->forceFill(['emergency_alert_id' => $alert->id])->save();

                    return [$incident, $alert, true];
                }

                return [$incident, null, false];
            }
            $incident = IncidentReport::create([
                'session_id' => $session->id,
                'user_account_id' => $session->seeker?->user_account_id,
                'incident_category' => 'emergency_flag',
                'description' => $validated['description'],
                'immediate_action' => $validated['immediate_action'] ?? null,
                'risk_level' => 'emergency',
                'status' => 'open',
            ]);
            $alert = app(EmergencyEscalationService::class)->escalateEmergency($session, $session->seeker, [
                'reason' => $validated['description'], 'preserve_classification' => true,
                'chat_incident_id' => $incident->id, 'type' => 'helper_chat_report',
            ]);
            $incident->forceFill(['emergency_alert_id' => $alert->id])->save();

            return [$incident, $alert, true];
        });

        if (! $created) {
            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'This emergency is already reported. The original report is retained.']);
            }

            return back()->with('success', 'This emergency has already been reported. Your original report is preserved.');
        }

        // Only the assigned active Adviser receives this event. The escalation
        // service has already persisted the staff notifications.
        if ($adviserUser = $alert->adviser?->user) {
            if ($adviserUser->is_active && $adviserUser->role === 'adviser') {
                $this->broadcastSafely(new EmergencyTriggered($session, $incident, $adviserUser->id));
            }
        }

        // Real-time minimal alert for moderators (no clinical/identity data).
        foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $moderatorUserId) {
            $this->broadcastSafely(new ModeratorAlert(
                $moderatorUserId,
                'emergency',
                'Emergency flagged',
                'An emergency requires authorized review.',
                '/moderator/emergency',
                [
                    'session_id' => $session->id,
                    'alert_id' => $incident->id,
                    'risk_level' => 'emergency',
                    'occurred_at' => now()->toIso8601String(),
                ]
            ));
        }

        if ($session->seeker?->user_account_id) {
            Notification::create([
                'user_account_id' => $session->seeker->user_account_id,
                'title' => 'Your Helper asked staff for extra support',
                'message' => 'Staff are reviewing it now. Emergency resources stay available while you wait.',
                'notification_type' => 'emergency',
                'type_icon' => 'fa-life-ring',
                'link' => '/session/chat',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Emergency recorded. Staff notifications have been saved.']);
        }

        return back()->with('success', 'Emergency recorded. Staff notifications have been saved.');
    }

    /**
     * Submit a Helper recommendation for Adviser review. The legacy route
     * name is retained; Seeker consent is requested only after approval.
     */
    public function requestReferralConsent(Request $request, int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        abort_unless($session->canRecommendReferral(), 409, 'Exchange messages or connect a voice call before recommending a referral.');

        // referral-v5 (Dec 15): one "Notes for the Adviser" box replaces the separate summary,
        // observations and actions boxes; "Was the referral explained?" is gone because the
        // Seeker now sees the reason in their own pop-up. referral-v4 stays accepted for open pages.
        $legacy = $request->input('form_version') === 'referral-v4';
        $validated = $request->validate([
            'summary' => 'required|string|max:500',
            'form_version' => 'nullable|in:referral-v4,'.ReferralForm::VERSION,
            'indicators' => 'required_with:form_version|array|min:1|max:9',
            'indicators.*' => ['string', Rule::in(ReferralForm::INDICATORS)],
            'indicator_other' => [Rule::requiredIf(in_array('Other', (array) $request->input('indicators'), true)), 'nullable', 'string', 'max:300'],
            'adviser_notes' => [$legacy ? 'prohibited' : 'required_with:form_version', 'nullable', 'string', 'max:4000'],
            'session_summary' => [$legacy ? 'required_with:form_version' : 'prohibited', 'nullable', 'string', 'max:2000'],
            'observations' => [$legacy ? 'required_with:form_version' : 'prohibited', 'nullable', 'string', 'max:2000'],
            'actions_taken' => [$legacy ? 'required_with:form_version' : 'prohibited', 'nullable', 'string', 'max:2000'],
            'receiving_office' => [$legacy ? 'required_with:form_version' : 'nullable', 'nullable', 'string', 'max:200'],
            'referral_explained' => [$legacy ? 'required_with:form_version' : 'prohibited', 'nullable', 'in:yes,no,emergency'],
            'recommended_urgency' => 'required_with:form_version|in:routine,priority,urgent,emergency',
            'helper_remarks' => 'nullable|string|max:1000',
        ], ['indicator_other.required' => 'Describe the other reason.', 'adviser_notes.required_with' => 'Write your notes for the Adviser.']);

        // One urgency scale (Dec 23): a page still offering "Emergency" sends Urgent.
        if (($validated['recommended_urgency'] ?? null) === 'emergency') {
            $validated['recommended_urgency'] = 'urgent';
        }
        $form = isset($validated['form_version']) ? array_filter(Arr::except($validated, ['summary']), fn ($v) => $v !== null && $v !== '') : null;
        $referral = app(ReferralManagementService::class)->requestConsent($session, ['summary' => $validated['summary'], 'recommendation_form' => $form]);

        if (! $request->expectsJson()) {
            return back()->with('success', 'Recommendation submitted. Your adviser will review it before seeker consent is requested.');
        }

        return response()->json(['success' => true, 'referral_id' => $referral->id, 'status' => $referral->status]);
    }

    /**
     * Submit the full referral once the seeker has accepted referral consent.
     */
    public function recommendReferral(Request $request, int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'referral_id' => 'required|exists:referrals,id',
            'referral_reason' => 'required|string|max:1000',
            'priority_level' => 'required|in:low,moderate,high,emergency',
        ]);

        abort_unless($session->canRecommendReferral(), 409, 'Exchange messages or connect a voice call before recommending a referral.');

        $referral = Referral::where('id', $validated['referral_id'])
            ->where('session_id', $session->id)
            ->where('helper_id', $helper->id)
            ->firstOrFail();

        $referral = app(ReferralManagementService::class)->submitAfterConsent($referral, [
            'referral_reason' => $validated['referral_reason'],
            'priority_level' => $validated['priority_level'],
        ]);

        if ($referral->adviser?->user_account_id) {
            $this->broadcastSafely(new ReferralRecommended($referral, $referral->adviser->user_account_id));
        }

        if ($session->seeker?->user_account_id) {
            Notification::create([
                'user_account_id' => $session->seeker->user_account_id,
                'title' => 'Your Helper suggested professional support',
                'message' => 'An Adviser will review it first. You\'ll be asked before anything about you is shared.',
                'notification_type' => 'referral',
                'type_icon' => 'fa-clipboard-list',
                'link' => '/seeker/referrals',
            ]);
        }

        return back()->with('success', 'Referral recommended. An adviser will review it shortly. Referral #'.$referral->id.' recorded.');
    }

    public function clarifyReferral(Request $request, int $id)
    {
        $data = $request->validate([
            'response' => 'required|string|min:10|max:2000',
            'referral_reason' => 'nullable|string|max:1000',
        ]);
        app(ReferralManagementService::class)->clarify(Referral::findOrFail($id), $data['response'], true, $data['referral_reason'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Your clarification was sent to the Adviser.']);
        }

        return back()->with('success', 'Your clarification was sent to the Adviser.');
    }

    public function referralStatus(int $id)
    {
        $helper = Auth::user()->helper;

        $referral = Referral::with(['session.seeker', 'adviser', 'professional'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);
        if ($referral->isWithdrawn()) {
            return view('helper.referral-withdrawn', compact('referral'));
        }

        return view('helper.referral-status', compact('referral'));
    }

    /**
     * Notify every user with one of the given roles.
     */
    private function notifyStaff(array $roles, string $title, string $message, string $type, string $link): void
    {
        $recipients = User::whereIn('role', $roles)->pluck('id');

        foreach ($recipients as $userId) {
            Notification::create([
                'user_account_id' => $userId,
                'title' => $title,
                'message' => $message,
                'notification_type' => $type,
                'type_icon' => $type === 'emergency' ? 'fa-triangle-exclamation' : 'fa-clipboard-list',
                'link' => $link,
            ]);
        }
    }

    /**
     * End the session: mark completed, compute duration, free the helper, notify the seeker.
     */
    public function end(Request $request, int $id)
    {
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        app(SessionDurationService::class)->expire($session);

        // A Seeker in an emergency is never left alone before an Adviser has taken responsibility.
        if ($session->isActive() && $session->awaitingEmergencyAcknowledgement()) {
            $message = 'Stay with the Seeker until a COMPASS Adviser acknowledges the emergency. You can end the session after that.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 409);
            }

            return redirect()->route('helper.session.chat', $session->id)->with('error', $message);
        }
        $openEmergencyAlerts = $session->isActive() && $session->hasOpenEmergencyCase()
            ? \App\Models\EmergencyAlert::where('session_id', $session->id)->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)->whereNull('archived_at')->with('adviser.user')->get()
            : collect();

        if (! $session->isCompleted()) {
            if (! app(SessionDurationService::class)->complete($session)) {
                return redirect()->route('helper.session.notes', $id);
            }

            // The Adviser handling the emergency is told the chat has ended.
            foreach ($openEmergencyAlerts as $alert) {
                $adviserUser = $alert->adviser?->user;
                if ($adviserUser?->is_active && $adviserUser->role === 'adviser') {
                    Notification::create([
                        'user_account_id' => $adviserUser->id,
                        'title' => 'Emergency session: the Helper ended the chat',
                        'message' => 'The Helper ended session '.($session->reference_number ?? '#'.$session->id).'. The emergency case stays open until you resolve it.',
                        'notification_type' => 'emergency',
                        'type_icon' => 'fa-life-ring',
                        'link' => '/adviser/emergencies/'.$alert->id,
                    ]);
                }
            }

            // Tell the seeker (and anyone watching the room) the session has ended.
            $this->broadcastSafely(new SessionEnded($session, 'helper'));

            // Let every moderator know in real time so their live session stats refresh.
            foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $moderatorUserId) {
                $this->broadcastSafely(new ModeratorAlert($moderatorUserId, 'session', 'Session ended', 'Session #'.$session->id.' has been completed.', '/moderator/sessions'));
            }

            if ($session->seeker) {
                Notification::create([
                    'user_account_id' => $session->seeker->user_account_id,
                    'title' => 'Session completed',
                    'message' => 'Your session has been completed. Please share your feedback to help us improve.',
                    'notification_type' => 'evaluation',
                    'type_icon' => 'fa-pen-to-square',
                    'link' => '/session/evaluation',
                ]);
            }
        }

        return redirect()
            ->route('helper.session.notes', ['id' => $session->id])
            ->with('success', 'Session completed. Please complete your documentation.');
    }
}
