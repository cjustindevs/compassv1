<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Events\ModeratorAlert;
use App\Events\SessionEnded;
use App\Models\HelpSeekerEvaluation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\User;
use App\Services\ChatTranscriptionService;
use App\Traits\BroadcastsSafely;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SessionController extends Controller
{
    use BroadcastsSafely;

    public function __construct(protected ChatTranscriptionService $transcriptionService) {}

    /**
     * Show the live chat session (messages come from the database)
     */
    public function chat(Request $request)
    {
        $session = $this->requestedSession($request);

        if (!$session) {
            return redirect()->route('request.screening')
                ->with('error', 'No active session found.');
        }



        if (in_array($session->session_status, [Session::STATUS_CANCELLED, Session::STATUS_NO_SHOW], true)) {
            return redirect()->route('seeker.requests.show', $session);
        }

        if ($session->isCompleted()) {
            return redirect()->route('session.evaluation', ['session_id' => $session->id])
                ->with('info', 'This session has already ended.');
        }

        if (!$session->helper || !$session->isActive() || !$session->helper_accepted_at) {
            return redirect()->route('request.matching')
                ->with('error', 'Your session is still waiting for a helper.');
        }

        $messages = Message::where('session_id', $session->id)
            ->orderBy('sent_datetime', 'asc')
            ->get();

        $helperName = $session->helper->public_alias ?: 'Peer Helper';
        $seekerName = $session->seeker->generated_alias ?? Auth::user()->name ?? 'Seeker';

        $report = $session->report;

        return view($session->session_type === 'voice' ? 'session.voice' : 'session.chat', compact('session', 'messages', 'helperName', 'seekerName', 'report'));
    }

    /**
     * Record the seeker's condition check-in at session start. The value the
     * seeker selects is stored as the session report's seeker condition, so it
     * reflects the seeker's own answer rather than the helper's words.
     */
    public function checkIn(Request $request)
    {
        Gate::authorize('seeker-workflow');

        $options = [
            'coping_well' => 'Coping well',
            'mild_distress' => 'Mild distress',
            'moderate_distress' => 'Moderate distress',
            'severe_distress' => 'Severe distress',
            'prefer_not_to_say' => 'Prefer not to say',
        ];

        $validated = $request->validate([
            'condition' => ['required', Rule::in(array_keys($options))],
        ]);

        $session = $this->requestedSession($request);
        if (! $session || ! $session->isActive()) {
            return response()->json(['error' => 'Only an active session can record a check-in.'], 409);
        }

        $report = SessionReport::firstOrNew(['session_id' => $session->id]);
        $report->help_seeker_condition = $options[$validated['condition']];
        $report->save();

        \App\Services\SupportAudit::record('seeker_checkin_recorded', $session, ['condition' => $validated['condition']]);

        return response()->json(['saved' => true, 'condition' => $report->help_seeker_condition]);
    }

    /**
     * Persist a chat message sent by the seeker
     */
    public function sendMessage(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $session = $this->requestedSession($request);

        if (!$session) {
            return response()->json(['error' => 'No active session found.'], 404);
        }

        app(\App\Services\SessionDurationService::class)->expire($session);

        if ($session->isCompleted()) {
            return response()->json(['error' => 'This session has already ended.'], 409);
        }

        if (! $session->isActive() || !$session->helper_accepted_at) {
            return response()->json(['error' => 'Please wait for the helper to start the session.'], 409);
        }

        $message = Message::create([
            'session_id' => $session->id,
            'sender_id' => Auth::id(),
            'sender' => 'seeker',
            'message_text' => $request->message,
            'transcript' => $request->message,
            'is_transcript' => true,
            'transcript_generated_at' => now(),
            'sent_datetime' => now(),
        ]);

        $this->broadcastSafely(new MessageSent($message));

        return response()->json([
            'id' => $message->id,
            'message' => $message->message_text,
            'sender' => 'seeker',
            'sender_role' => 'seeker',
            'sender_name' => $message->senderName(),
            'time' => $message->time_formatted,
        ]);
    }

    /**
     * Show the live voice session
     */
    public function voice(Request $request) {
        abort_unless(config('voice.enabled'),503,'Voice is unavailable. Please use text chat.');
        return $this->chat($request);
    }

    /**
     * End an active session: persist duration/status and free the helper
     */
    public function endSession(Request $request)
    {
        $session = $this->requestedSession($request);

        if (!$session) {
            return redirect()->route('request.screening')
                ->with('error', 'No active session found.');
        }

        app(\App\Services\SessionDurationService::class)->expire($session);
        if (in_array($session->session_status, [Session::STATUS_CANCELLED, Session::STATUS_NO_SHOW], true)) return redirect()->route('seeker.requests.show', $session);
        if ($session->isCompleted()) {
            return redirect()->route('session.evaluation', ['session_id'=>$session->id]);
        }

        abort_unless($session->isActive() && $session->helper_accepted_at,409,'Only an accepted active session can be completed.');
        $now = now();
        $durationMinutes = $session->start_time
            ? max(1, (int) $session->start_time->diffInMinutes($now))
            : 0;

        if (!app(\App\Services\SessionDurationService::class)->complete($session)) return redirect()->route('session.evaluation', ['session_id'=>$session->id]);
        // Tell the helper (and anyone watching the room) the session has ended.
        $this->broadcastSafely(new SessionEnded($session, 'seeker'));

        // Let every moderator know in real time so their live session stats refresh.
        foreach (User::where('role', 'moderator')->pluck('id') as $moderatorUserId) {
            $this->broadcastSafely(new ModeratorAlert($moderatorUserId, 'session', 'Session ended', 'Session #' . $session->id . ' has been completed.', '/moderator/sessions'));
        }

        // Free the helper for future matches and notify them
        if ($session->helper_id) {
            $helper = $session->helper;
            if ($helper && ! $helper->activeSessions()->exists()) {
                app(\App\Services\HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper);
            }
            if ($helper && $helper->user_account_id) {
                Notification::create([
                    'user_account_id' => $helper->user_account_id,
                    'title' => 'Session completed',
                    'message' => 'The seeker has ended the session. Please complete your session notes.',
                    'notification_type' => 'session',
                    'type_icon' => 'fa-pen-to-square',
                    'link' => '/helper/session/' . $session->id . '/notes',
                ]);
            }
        }

        session([
            'session_id' => $session->id,
            'session_duration_minutes' => $durationMinutes,
            'session_ended_at' => $now,
        ]);

        return redirect()->route('session.evaluation', ['session_id'=>$session->id]);
    }

    /**
     * Show post-session evaluation.
     *
     * Resolves the session from the PHP session first, then falls back to the
     * latest completed session that still has no evaluation (e.g. the helper
     * ended the session and the seeker opened the notification link).
     * If the session was already evaluated, send the seeker to the thank-you page.
     */
    public function evaluation(Request $request)
    {
        \Illuminate\Support\Facades\Gate::authorize('seeker-workflow');
        $session = $request->filled('session_id') ? Session::where('seeker_id',$request->user()->helpSeeker->id)->findOrFail($request->integer('session_id')) : $this->activeSession();

        if (!$session) {
            $session = Session::with(['helper', 'seeker'])
                ->where('seeker_id', Auth::user()->helpSeeker?->id)
                ->whereIn('session_status', ['completed', 'evaluated'])
                ->whereDoesntHave('evaluation')
                ->orderByDesc('end_time')
                ->first();
        }

        if (!$session) {
            return redirect()->route('request.screening')
                ->with('error', 'No session found to evaluate.');
        }

        if (! in_array($session->session_status, [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED])) {
            return redirect()->route('session.chat');
        }

        if ($session->evaluation) {
            return redirect()->route('seeker.requests.show',$session)->with('info','Your feedback has already been submitted.');
        }

        session(['session_id' => $session->id]);

        $sessionId = $session->id;
        $reference = $session->reference_number;
        $helperName = $session->helper->public_alias ?? 'Peer Helper';
        $language = $session->preferred_language === 'English/Tagalog' ? 'Both (English and Tagalog)' : ($session->preferred_language ?? 'Not recorded');
        $duration = $session->duration
            ? $session->duration . 'm'
            : ($session->start_time && $session->end_time
                ? $session->start_time->copy()->timezone('Asia/Manila')->format('h:i A') . ' - ' . $session->end_time->copy()->timezone('Asia/Manila')->format('h:i A')
                : '—');

        return view('session.evaluation', compact(
            'sessionId',
            'reference',
            'helperName',
            'duration',
            'language'
        ));
    }

    /**
     * Process post-session evaluation and persist it
     */
    public function processEvaluation(Request $request)
    {
        \Illuminate\Support\Facades\Gate::authorize('seeker-workflow');
        $fields = array_keys(\App\Services\EvaluationInstrument::OPTIONS);
        $rules = \App\Services\EvaluationInstrument::rules();
        $validated = $request->validate($rules + ['session_id' => 'required|integer', 'comments' => 'nullable|string|max:'.\App\Services\EvaluationInstrument::COMMENTS_MAX_LENGTH]);
        $session = Session::where('seeker_id', Auth::user()->helpSeeker?->id)->findOrFail($validated['session_id']);
        abort_unless(in_array($session->session_status, [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED]), 409, 'End the session before submitting feedback.');

        $created = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $session, $validated, $fields) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($session->session_status, [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED]), 409, 'End the session before submitting feedback.');
            if ($session->evaluation()->exists()) {
                abort_if($request->expectsJson(), 409, 'Feedback has already been submitted.');
                return false;
            }
            $answers = array_intersect_key($validated, array_flip($fields));
            $scores = \App\Services\EvaluationInstrument::scores($answers);
            HelpSeekerEvaluation::create($scores + [
                'answers'=>$answers,'instrument_version'=>\App\Services\EvaluationInstrument::VERSION,'submitted_at'=>now(),
                'session_id' => $session->id,
                'overall_score' => \App\Services\EvaluationInstrument::overall($answers),
                'comments' => $validated['comments'] ?? null,
            ]);
            \App\Services\SupportAudit::record('evaluation_submitted',$session);
            $session->update(['session_status' => Session::STATUS_EVALUATED, 'seeker_evaluation_submitted' => true]);
            return true;
        });
        if (!$created) return redirect()->route('seeker.requests.show',$session)->with('info','Your feedback has already been submitted.');
        session(['evaluation_completed' => true]);
        session()->forget(['screening_data', 'preferences_data', 'risk_level', 'helper_id', 'session_id', 'voice_consent']);
        return redirect()->route('seeker.dashboard')->with('completion_notice',[
            'title'=>'Thank you!', 'message'=>'Your feedback has been submitted.',
            'url'=>route('seeker.dashboard'), 'label'=>'Go to dashboard', 'secondary'=>route('seeker.requests'),
        ]);
    }

    /**
     * Show the thank-you page after a completed evaluation.
     */
    public function thankYou()
    {
        return view('session.thank-you');
    }

    /**
     * Show real session history from the database
     */
    public function history(Request $request)
    {
        \Illuminate\Support\Facades\Gate::authorize('seeker-workflow');
        // QA Nov 24: Session History has filters (reference, mode, status, PHT dates) and pagination.
        $filters = $request->validate([
            'q' => 'nullable|string|max:80', 'mode' => 'nullable|in:chat,voice',
            'status' => 'nullable|in:completed,active,cancelled,no_show',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'page' => 'nullable|integer|min:1',
        ]);
        $statusLabels = ['completed' => 'Completed', 'evaluated' => 'Evaluated', 'cancelled' => 'Cancelled', 'active' => 'Active', 'scheduled' => 'Scheduled',
            'no_show' => 'No Show', 'screening_completed' => 'Screening Done', 'preferences_set' => 'Pending Helper', 'waiting' => 'In Queue', 'helper_assigned' => 'Helper Assigned'];
        $seekerId = Auth::user()->helpSeeker?->id ?? 0;
        $query = Session::with(['helper', 'evaluation', 'concern'])->where('seeker_id', $seekerId);
        if ($q = trim($filters['q'] ?? '')) {
            $query->where(function ($query) use ($q) {
                if (preg_match('/^(?:R-|#)?0*(\d+)$/i', $q, $match)) {
                    $query->whereKey((int) $match[1]);
                } else {
                    $query->whereHas('helper', fn ($helper) => $helper->where('public_alias', 'like', '%'.$q.'%'));
                }
            });
        }
        if ($mode = $filters['mode'] ?? null) {
            $mode === 'voice' ? $query->where('session_type', 'voice') : $query->where('session_type', '!=', 'voice');
        }
        match ($filters['status'] ?? null) {
            'completed' => $query->whereIn('session_status', ['completed', 'evaluated']),
            null => null,
            default => $query->where('session_status', $filters['status']),
        };
        foreach (['from', 'to'] as $bound) {
            if (! empty($filters[$bound])) {
                $day = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $filters[$bound], 'Asia/Manila');
                $query->where('created_date', $bound === 'from' ? '>=' : '<=', ($bound === 'from' ? $day->startOfDay() : $day->endOfDay())->utc());
            }
        }

        $sessions = $query->orderByDesc('created_date')->orderByDesc('id')->paginate(10)->withQueryString()
            ->through(function (Session $session) use ($statusLabels) {
                $rating = $session->evaluation ? \App\Services\AdviserAnalytics::rating((float) $session->evaluation->overall_score) : null;

                return [
                    'id' => $session->reference_number,
                    'date' => $session->created_date?->copy()->timezone('Asia/Manila')->format('M d, Y'),
                    'helper' => $session->helper->public_alias ?? '—',
                    'mode' => $session->session_type === 'voice' ? 'Voice' : 'Chat',
                    'duration' => $session->duration ? $session->duration.'m' : '—',
                    'rating' => $rating === null ? 'Not rated' : \App\Support\ScoreFormat::number($rating).' / 5',
                    'status' => $statusLabels[$session->session_status] ?? ucfirst(str_replace('_', ' ', $session->session_status)),
                ];
            });

        return view('session.history', compact('sessions', 'filters'));
    }

    /**
     * Load the ongoing session for the current seeker.
     *
     * Prefer the current open request over a saved history/evaluation pointer.
     * A completed pointer is used only when there is no ongoing request.
     * Never returns a session that belongs to another seeker.
     */
    private function requestedSession(Request $request): ?Session
    {
        Gate::authorize('seeker-workflow');
        return $request->filled('session_id')
            ? Session::where('seeker_id', $request->user()->helpSeeker?->id)->findOrFail($request->integer('session_id'))
            : $this->activeSession();
    }

    private function activeSession(): ?Session
    {
        \Illuminate\Support\Facades\Gate::authorize('seeker-workflow');
        // A saved evaluation/history pointer must never take over a live request.
        $current = app(\App\Services\SeekerWorkflowService::class)->current(Auth::user());
        if ($current) {
            session(['session_id' => $current->id]);
            return $current->loadMissing(['helper', 'seeker']);
        }
        $sessionId = session('session_id');
        $session = $sessionId ? Session::with(['helper', 'seeker'])->find($sessionId) : null;

        if ($session && $session->seeker_id === Auth::user()->helpSeeker?->id && $session->completion_reason !== 'connection_handoff') {
            return $session;
        }

        $active = Session::with(['helper', 'seeker'])
            ->where('seeker_id', Auth::user()->helpSeeker?->id)
            ->where('session_status', Session::STATUS_ACTIVE)
            ->orderByDesc('start_time')->orderByDesc('id')
            ->first();
        if ($active) session(['session_id' => $active->id]);
        return $active;
    }

    // Score mapping helpers
    private function mapHelpfulness($value)
    {
        $map = [
            'very_helpful' => 5,
            'helpful' => 4,
            'neutral' => 3,
            'not_helpful' => 1
        ];
        return $map[$value] ?? 3;
    }

    private function mapComfort($value)
    {
        $map = [
            'very_comfortable' => 5,
            'comfortable' => 4,
            'slightly_comfortable' => 2,
            'not_comfortable' => 1
        ];
        return $map[$value] ?? 3;
    }

    private function mapFeeling($value)
    {
        $map = [
            'better' => 5,
            'slightly_better' => 4,
            'same' => 3,
            'worse' => 1
        ];
        return $map[$value] ?? 3;
    }
}
