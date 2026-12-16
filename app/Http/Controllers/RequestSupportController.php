<?php

namespace App\Http\Controllers;

use App\Models\ConcernCategory;
use App\Models\EmergencyResource;
use App\Models\SelfHelpResource;
use App\Models\Session;
use App\Models\User;
use App\Services\CompactScreening;
use App\Services\ConsentService;
use App\Services\HelperMatchingService;
use App\Services\HelperWorkflowMaintenance;
use App\Services\OperatingHoursService;
use App\Services\QueueManagementService;
use App\Services\ScreeningFollowUp;
use App\Services\ScreeningInstrument;
use App\Services\SeekerRequestPresentation;
use App\Services\SeekerWorkflowService;
use App\Services\VoiceConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class RequestSupportController extends Controller
{
    public function __construct(private SeekerWorkflowService $workflow) {}

    public function screening(Request $request)
    {
        Gate::authorize('seeker-workflow');
        $consents = app(ConsentService::class);
        // Required consent opens on this page; POST endpoints still enforce it.
        if ($session = $this->workflow->current($request->user())) {
            return $this->next($session);
        }
        if ($blocked = $this->noHelperAvailable()) {
            return $blocked;
        }
        $hotlines = EmergencyResource::published()->get();
        $selfHelp = SelfHelpResource::published()->orderByDesc('is_featured')->orderByDesc('views_count')->limit(4)->get();

        return view('request.screening', ['concerns' => ConcernCategory::active()->orderBy('concern_name')->get(), 'hotlines' => $hotlines, 'selfHelp' => $selfHelp,
            'draft' => SeekerRequestDraftController::load($request->user(), 'screening')]);
    }

    public function processScreening(Request $request)
    {
        Gate::authorize('seeker-workflow');
        if ($redirect = $this->requireConsentOrRedirect($request->user())) {
            return $redirect;
        }
        // Every Helper may have gone offline while the form was open; the draft is kept.
        if (! $this->workflow->current($request->user()) && ($blocked = $this->noHelperAvailable())) {
            return $blocked;
        }
        if ($request->has('immediate_intent') && ! $request->has('screening_form_version')) {
            $answers = $request->validate(ScreeningInstrument::rules());

            return $this->next($this->workflow->screen($request->user(), $answers));
        }
        // One-page request: several concerns plus chat/voice and language in a
        // single post. The first concern stays the main concern (concern_id).
        $onePage = $request->has('support_mode');
        $concernIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('concern_ids', [])))));
        if ($concernIds) {
            $request->merge(['concern_id' => $concernIds[0], 'concern_ids' => $concernIds]);
        }
        $preferences = $onePage ? $this->validatePreferences($request) : null;
        // Versioned single-question intake never accepts manufactured hidden answers.
        // Keep complete older clients compatible without reinterpreting their records.
        $single = $request->input('screening_form_version') === CompactScreening::SINGLE_VERSION;
        $request->validate(['safety_check' => $single ? 'required|in:yes,no,prefer_not_to_say' : 'prohibited',
            'screening_form_version' => ['sometimes', Rule::in([CompactScreening::FORM_VERSION, CompactScreening::SINGLE_VERSION])]]);
        $rules = $single ? array_fill_keys(CompactScreening::FIELDS, 'prohibited') + ['safety_check' => 'required|in:yes,no,prefer_not_to_say']
            : ($request->has('screening_form_version') ? CompactScreening::formRules() : CompactScreening::rules());
        $data = $request->validate($rules + ['screening_form_version' => 'sometimes|string', 'concern_id' => ['required', Rule::exists('concern_categories', 'id')->where('is_active', true)],
            'concern_ids' => 'sometimes|array|min:1|max:8', 'concern_ids.*' => ['integer', Rule::exists('concern_categories', 'id')->where('is_active', true)],
            'description' => $single && ! $onePage ? 'required|string|max:200' : 'nullable|string|max:'.($single ? 200 : 500), 'custom_concern' => ['nullable', 'string', 'max:255', Rule::requiredIf(function () use ($request) {
                return ConcernCategory::whereIn('id', $request->input('concern_ids') ?: [$request->input('concern_id')])->get()
                    ->contains(fn ($concern) => in_array(strtolower(trim($concern->concern_name)), ['other', 'others'], true));
            })]]);
        $answers = $single ? ['suicidal_thoughts' => $data['safety_check']] : array_intersect_key($data, array_flip(CompactScreening::FIELDS));
        $session = $this->workflow->screen($request->user(), $answers, $data);
        if ($preferences && $session->workflow_state === 'session_preferences_required' && $session->concern_id
            && (! $session->requires_adviser_review || $session->permitsParallelScreeningSupport()) && $session->risk_level !== 'emergency') {
            $session = $this->workflow->submit($request->user(), $preferences);
        }

        return $this->next($session);
    }

    /** Chat/voice and language rules shared by the one-page request and the preferences step. */
    private function validatePreferences(Request $request): array
    {
        $voiceReady = app(VoiceConfiguration::class)->ready();

        return $request->validate(['support_mode' => $voiceReady ? 'required|in:chat,voice' : 'required|in:chat',
            'preferred_language' => 'required|in:English,Tagalog,English/Tagalog',
            'voice_participation' => [Rule::excludeIf($request->input('support_mode') !== 'voice'), 'required', 'accepted'],
            // Voice calls are recorded (Privacy Notice, Appendix Q); without this agreement, text chat is the option.
            'voice_recording' => [Rule::excludeIf($request->input('support_mode') !== 'voice'), 'required', 'accepted'],
            // Optional: try the Helper from the Seeker's last session first.
            'same_helper' => 'nullable|boolean'],
            ['voice_recording.required' => 'Voice calls are recorded. Agree to the recording, or choose Text chat.',
             'voice_recording.accepted' => 'Voice calls are recorded. Agree to the recording, or choose Text chat.']);
    }

    public function concern(Request $request)
    {
        app(ConsentService::class)->requireGeneral($request->user());
        $session = $this->workflow->current($request->user());
        if (! $session || $session->workflow_state !== 'concern_required') {
            return $session ? $this->next($session) : redirect()->route('request.screening');
        }

        return view('request.concern', ['concerns' => ConcernCategory::active()->get(), 'session' => $session]);
    }

    public function processConcern(Request $request)
    {
        if ($redirect = $this->requireConsentOrRedirect($request->user())) {
            return $redirect;
        }
        $data = $request->validate(['concern_id' => ['required', Rule::exists('concern_categories', 'id')->where('is_active', true)], 'description' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => in_array(strtolower(trim(ConcernCategory::find($request->input('concern_id'))?->concern_name ?? '')), ['other', 'others'], true))]]);

        return $this->next($this->workflow->concern($request->user(), $data));
    }

    public function preferences(Request $request)
    {
        app(ConsentService::class)->requireGeneral($request->user());
        $session = $this->workflow->current($request->user());
        if (! $session || $session->workflow_state !== 'session_preferences_required') {
            return $session ? $this->next($session) : redirect()->route('request.screening');
        }

        return view('request.preferences', ['session' => $session,
            'draft' => SeekerRequestDraftController::load($request->user(), 'preferences', $session->id)]);
    }

    public function processPreferences(Request $request)
    {
        if ($redirect = $this->requireConsentOrRedirect($request->user())) {
            return $redirect;
        }
        if ($blocked = $this->noHelperAvailable()) {
            return $blocked;
        }
        return $this->next($this->workflow->submit($request->user(), $this->validatePreferences($request)));
    }

    /** Back to the dashboard with the "No Helpers are available" pop-up, or null when a Helper can take a session. */
    private function noHelperAvailable(): ?RedirectResponse
    {
        $reason = app(\App\Services\SeekerRequestAvailability::class)->blockedReason();

        return $reason === null ? null : redirect()->route('seeker.dashboard')->with('no_helpers_available', $reason);
    }

    public function matching(Request $request)
    {
        Gate::authorize('seeker-workflow');
        $session = $this->workflow->current($request->user());
        if (! $session) {
            return redirect()->route('request.screening');
        }
        $state = $session->workflow_state ?? match ($session->session_status) {
            Session::STATUS_ACTIVE => 'session_active',
            default => 'queued',
        };
        if (! in_array($state, ['session_ready', 'queued', 'matching', 'helper_pending_acceptance', 'session_active', 'adviser_review_required', 'emergency_escalated'])) {
            return $this->next($session);
        }

        // Automated matching: retry the queue every time the seeker opens this
        // page, so waiting requests get a helper without a running scheduler.
        if (in_array($state, ['queued', 'matching', 'emergency_escalated'])) {
            try {
                app(HelperMatchingService::class)->matchWaitingRequests();
                $session = $this->workflow->current($request->user());
            } catch (\Throwable $e) {
                Log::warning('matching auto-match retry failed', ['session_id' => $session->id, 'error' => $e->getMessage()]);
            }
        }
        if (! $session) {
            return redirect()->route('request.screening');
        }

        // Chat opens by itself: once the helper starts the session the waiting
        // page forwards straight to chat (or voice) instead of asking for a click.
        if ($session->isActive() && $session->helper_accepted_at && $session->helper_id) {
            return redirect()->route($session->session_type === 'voice' && ! $session->voice_consent_obtained ? 'request.voice-consent'
                : ($session->session_type === 'voice' ? 'session.voice' : 'session.chat'), ['session_id' => $session->id]);
        }

        // Review and matching are separate statuses in the same queue workspace.
        // A review flag must not select a different-looking waiting page.
        $session->load(['reviewAdviser:id,first_name,last_name', 'helper.adviser:id,first_name,last_name']);
        $staffAlert = $session->supportEmergencyAlert
            ?? $session->emergencyAlerts()->with('adviser:id,first_name,last_name')->latest('id')->first();
        $matchingAllowed = $session->permitsPeerMatching();

        $resources = SelfHelpResource::published()->orderByDesc('is_featured')->orderByDesc('views_count')->limit(3)->get()->map(fn ($r) => [
            'link' => route('selfhelp.show', $r->id), 'title' => $r->title, 'description' => $r->description,
            'icon' => ($r->icon ?: 'fa-book-open'), 'duration' => SeekerRequestPresentation::duration($r->duration),
        ]);

        $availableHelperCount = $matchingAllowed
            ? app(HelperMatchingService::class)->countEligibleHelpers($session->matchingRiskLevel()) : 0;
        $matchingReason = null;
        if (! app(ConsentService::class)->isFull($request->user()->helpSeeker)) {
            $matchingReason = 'Review the current consent documents in Privacy and consent to continue matching.';
        } elseif (! config('app.relax_duty_hours', false) && ! app(OperatingHoursService::class)->acceptsAssignments()) {
            $matchingReason = 'Matching is outside operating hours. '.app(OperatingHoursService::class)->message();
        } elseif ($availableHelperCount === 0) {
            $matchingReason = 'Waiting for a ready helper on duty with free session capacity for this request. Your place in the queue is saved.';
        }
        if ($session->queue?->request_status === 'waiting') {
            $session->queue->queue_position = app(QueueManagementService::class)->position($session->queue);
        }

        return view('request.matching', [
            'session' => $session,
            'resources' => $resources,
            'availableHelper' => $session->helper,
            'availableHelperCount' => $availableHelperCount,
            'matchingReason' => $matchingReason,
            'currentQueueRequest' => $session->queue,
            'staffAlert' => $staffAlert,
            'matchingAllowed' => $matchingAllowed,
        ]);
    }

    public function respondToFollowUp(Request $request, Session $session)
    {
        Gate::authorize('seeker-workflow');
        abort_unless($request->user()->is_active && $request->user()->helpSeeker
            && (int) $session->seeker_id === (int) $request->user()->helpSeeker->id, 403);
        app(ConsentService::class)->requireGeneral($request->user());
        $data = $request->validate(['screening_id' => 'required|integer|min:1', 'follow_up_answer' => 'required|in:yes,no,prefer_not_to_say']);
        $saved = app(ScreeningFollowUp::class)->respond($request->user(), $session, (int) $data['screening_id'], $data['follow_up_answer']);

        return redirect()->route('request.matching')->with('success', $saved ? 'Response saved. Matching continues while staff review.' : 'Your response was already saved.');
    }

    public function cancel(Request $request, Session $session)
    {
        abort(403, 'Submitted support requests cannot be cancelled. Contact your support team for assistance.');
    }

    public function history(Request $request)
    {
        Gate::authorize('seeker-workflow');
        $filters = $request->validate(['q' => 'nullable|string|max:80', 'status' => 'nullable|in:waiting,active,completed,feedback_pending,review,emergency,cancelled,no_show,expired',
            'from' => 'nullable|required_with:to|date_format:Y-m-d', 'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from', 'page' => 'nullable|integer|min:1']);
        $query = Session::with(['concern', 'evaluation'])->where('seeker_id', $request->user()->helpSeeker->id);
        if ($q = trim($filters['q'] ?? '')) {
            $query->where(function ($query) use ($q) {
                if (preg_match('/^(?:R-|#)?0*(\d+)$/i', $q, $match)) {
                    $query->whereKey((int) $match[1]);
                } else {
                    $query->whereHas('concern', fn ($concern) => $concern->where('concern_name', 'like', '%'.$q.'%'));
                }
            });
        }
        $status = $filters['status'] ?? null;
        if ($status === 'expired') {
            $query->whereNotNull('expired_at');
        } elseif ($status === 'feedback_pending') {
            $query->where('session_status', 'completed')->whereDoesntHave('evaluation');
        } elseif ($status === 'completed') {
            $query->whereIn('session_status', ['completed', 'evaluated']);
        } elseif ($status === 'waiting') {
            $query->whereIn('session_status', ['waiting', 'preferences_set', 'helper_assigned'])->whereNull('expired_at');
        } elseif ($status === 'review') {
            $query->where('workflow_state', 'adviser_review_required')->whereNotIn('session_status', ['completed', 'evaluated', 'cancelled', 'no_show']);
        } elseif ($status === 'emergency') {
            $query->where('workflow_state', 'emergency_escalated')->whereNotIn('session_status', ['completed', 'evaluated', 'cancelled', 'no_show']);
        } elseif ($status) {
            $query->where('session_status', $status)->whereNull('expired_at');
        }
        foreach (['from', 'to'] as $bound) {
            if (! empty($filters[$bound])) {
                $date = Carbon::createFromFormat('!Y-m-d', $filters[$bound], 'Asia/Manila');
                $date = $bound === 'from' ? $date->startOfDay() : $date->endOfDay();
                $query->whereRaw('COALESCE(submitted_at, created_date, created_at) '.($bound === 'from' ? '>=' : '<=').' ?', [$date->utc()]);
            }
        }

        return view('request.history', ['requests' => $query->latest('id')->paginate(15)->withQueryString(),
            'activeRequest' => $this->workflow->current($request->user())]);
    }

    public function show(Request $request, Session $session)
    {
        Gate::authorize('seeker-workflow');
        Gate::authorize('view', $session);
        $session->load(['concern', 'helper', 'evaluation', 'queue']);
        $queuePosition = $session->queue?->request_status === 'waiting' ? app(QueueManagementService::class)->position($session->queue) : null;
        $screening = $session->screeningResponses()->where('evidence_source', 'seeker_responses')->oldest('id')->first();
        $narrative = $session->screeningResponses()->where('evidence_source', 'concern_description')->oldest('id')->first();
        // Only public state labels and timestamps; no staff notes, actors, or identity data.
        $events = DB::table('request_status_events')->where('session_id', $session->id)
            ->whereIn('to_state', array_keys(SeekerRequestPresentation::STATES))->orderByDesc('id')->get(['to_state', 'occurred_at']);

        return view('request.details', ['session' => $session, 'events' => $events, 'queuePosition' => $queuePosition, 'screening' => $screening, 'narrative' => $narrative, 'activeRequest' => $this->workflow->current($request->user())]);
    }

    public function declineHelper(Request $request)
    {
        Gate::authorize('seeker-workflow');
        $session = $this->workflow->current($request->user());
        if (! $session) {
            return redirect()->route('request.screening');
        }
        // The Seeker's page can still show Decline after the Helper accepted or started; say so
        // instead of reporting a decline that did not happen.
        if ($session->isActive()) {
            return redirect()->route('request.matching')->with('info', 'Your Helper already started the session, so it can no longer be declined.');
        }
        if (! $session->isHelperAssigned()) {
            return redirect()->route('request.matching');
        }
        if (! $session->helper_accepted_at) {
            app(HelperWorkflowMaintenance::class)->releaseRecommendation($session, 'declined_by_seeker');
        }
        if ($session->fresh()->isHelperAssigned()) {
            return redirect()->route('request.matching')->with('info', 'Your Helper already accepted your request, so it can no longer be declined. Chat opens when they start the session.');
        }

        return redirect()->route('request.matching')->with('success', 'Helper declined. You stay in the queue and another available helper will be matched.');
    }

    public function voiceConsent()
    {
        abort_unless(app(VoiceConfiguration::class)->configured(), 503, 'Voice calls are unavailable. Please use chat.');

        return redirect()->route('session.voice');
    }

    public function processVoiceConsent()
    {
        abort_unless(config('voice.enabled'), 503, 'Voice is unavailable.');
        abort(410, 'Recording is unavailable. Live audio consent is collected in Session Preferences.');
    }

    public function declineVoiceConsent()
    {
        return redirect()->route('request.matching');
    }

    private function requireConsentOrRedirect(User $user): ?RedirectResponse
    {
        if ($user->helpSeeker && app(ConsentService::class)->isFull($user->helpSeeker)) {
            return null;
        }
        session(['open_consent' => true]);

        return redirect()->route('request.screening')->with('info', 'Please review and accept the current Terms and Conditions and Privacy Notice before requesting support.');
    }

    private function next(Session $session)
    {
        if ($session->workflow_state === 'session_active') return redirect()->route('session.chat', ['session_id'=>$session->id]);
        return redirect()->route(match ($session->workflow_state) {
            'concern_required' => 'request.concern','session_preferences_required' => 'request.preferences','session_active' => 'session.chat',default => 'request.matching',
        });
    }
}
