<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\AdviserFeedback;
use App\Models\Helper;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\VoiceRecording;
use App\Services\AdviserRecordingAccess;
use App\Services\AdviserEvaluationService;
use App\Services\AdviserScope;
use App\Services\AdviserTranscriptAccess;
use App\Services\SupportAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdviserEvaluationController extends Controller
{
    /**
     * Show all pending evaluations
     */
    public function index(Request $request)
    {
        $request->validate(['history' => 'nullable|in:current,archived']);
        $adviser = Auth::user()?->adviser;
        abort_unless($adviser, 403, 'No Adviser profile is linked to this account.');

        $helperIds = Helper::where('adviser_id', $adviser->id)->pluck('id');

        // The evaluation action only accepts concluded sessions, so the queue
        // must not offer reports that would only fail with a 409.
        $evaluable = [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED];

        // Evaluation also requires submitted documentation as evidence, so
        // reports without it must not be offered either.
        $documented = fn ($query) => $query->whereRaw("TRIM(COALESCE(session_reports.session_summary, '')) <> '' OR TRIM(COALESCE(session_reports.personal_reflection, '')) <> ''");

        // Get all session reports that haven't been reviewed
        $pendingReports = SessionReport::with(['session', 'session.seeker', 'session.helper', 'session.concern'])
            ->pendingEvaluationForAdviser((int) $adviser->id)
            ->latest('created_at')->latest('id')
            ->paginate(15, ['*'], 'pending_page')->withQueryString();

        // Get completed evaluations for reference
        $completedReports = SessionReport::with(['session', 'session.seeker', 'session.helper'])
            ->where('adviser_reviewed', true)
            ->whereHas('session', fn ($query) => $query->whereIn('helper_id', $helperIds)
                ->when($request->input('history') === 'archived', fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at')))
            ->orderBy('updated_at', 'desc')
            ->paginate(15, ['*'], 'completed_page')->withQueryString();

        // Reports held back because the session has not concluded yet. Surfaced
        // so an empty queue reads as "nothing due" instead of "broken".
        $heldReports = SessionReport::where('adviser_reviewed', false)
            ->whereHas('session', fn ($query) => $query->whereIn('helper_id', $helperIds)->whereNotIn('session_status', $evaluable))
            ->count();

        // Concluded sessions whose Helper submitted no documentation. These can
        // never be evaluated, so they are counted rather than listed.
        $undocumentedReports = SessionReport::where('adviser_reviewed', false)
            ->whereNot($documented)
            ->whereHas('session', fn ($query) => $query->whereIn('helper_id', $helperIds)->whereIn('session_status', $evaluable))
            ->count();

        // Get statistics
        $totalPending = $pendingReports->total();
        $highRiskPending = SessionReport::pendingEvaluationForAdviser((int) $adviser->id)
            ->whereHas('session', fn ($query) => $query->whereIn('risk_level', ['high', 'emergency']))
            ->count();

        // Get adviser feedback count
        $feedbackCount = AdviserFeedback::where('adviser_id', $adviser->id)->count();

        return view('adviser.evaluations', compact(
            'pendingReports',
            'completedReports',
            'totalPending',
            'highRiskPending',
            'heldReports',
            'undocumentedReports',
            'feedbackCount'
        ));
    }

    /**
     * Show the evaluation form for a specific session report
     */
    public function show($id)
    {
        $report = SessionReport::with(['session', 'session.seeker', 'session.helper', 'session.concern'])
            ->findOrFail($id);

        $this->authorizeReport($report);
        if ($wait = app(\App\Services\ModeratorEvaluations::class)->waitingFor($report)) {
            return redirect()->route('adviser.evaluations')->with('info', $wait);
        }

        // Check if already evaluated
        $existingFeedback = AdviserFeedback::where('report_id', $report->id)
            ->latest('id')->first();

        $messages = collect();
        if (app(AdviserTranscriptAccess::class)->allowed($report->session)) {
            $messages = $report->session->messages()->orderBy('sent_datetime')->orderBy('id')->limit(500)->get();
            SupportAudit::record('authorized_conversation_viewed', $report, ['purpose' => 'competency_assessment']);
        }
        SupportAudit::record('session_documentation_viewed', $report);

        // Review chat and call from this page: each opens after one logged reason (competency assessment).
        $chat = app(AdviserTranscriptAccess::class);
        $calls = app(AdviserRecordingAccess::class);
        $review = ['chat_eligible' => $chat->eligible($report->session), 'chat_open' => $chat->allowed($report->session),
            'call_eligible' => $calls->eligible($report->session), 'call_open' => $calls->allowed($report->session)];
        $recordings = $review['call_open']
            ? VoiceRecording::where('session_id', $report->session->id)->available()->orderBy('started_at')->orderBy('segment')->get()
            : collect();

        return view('adviser.evaluate', compact('report', 'existingFeedback', 'messages', 'review', 'recordings'));
    }

    /** One reason opens both the chat and the call recordings of this session for ten minutes. */
    public function reviewAccess(Request $request, $id)
    {
        $report = SessionReport::with(['session', 'session.helper'])->findOrFail($id);
        $this->authorizeReport($report);
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => trim($request->input('reason'))]);
        }
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'open' => ['required', 'in:chat,call'],
        ], [
            'reason.required' => 'Explain your reason for access in at least 10 characters.',
            'reason.min' => 'Explain your reason for access in at least 10 characters.',
            'reason.max' => 'Keep your access reason within 500 characters.',
        ]);
        $session = $report->session;
        $chat = app(AdviserTranscriptAccess::class);
        $calls = app(AdviserRecordingAccess::class);
        $granted = false;
        if ($chat->eligible($session)) {
            $chat->grant($session, 'competency_assessment', $data['reason']);
            $granted = true;
        }
        if ($calls->eligible($session)) {
            $calls->grant($session, 'competency_assessment', $data['reason']);
            $granted = true;
        }
        if (! $granted) {
            return redirect()->route('adviser.evaluate', $report->id)->with('error', 'This session has no chat or call recording you can review.');
        }

        return redirect()->route('adviser.evaluate', $report->id)->with('review_open', $data['open']);
    }

    /**
     * Process the competency evaluation
     */
    public function store(Request $request, $id)
    {
        $report = SessionReport::findOrFail($id);
        $adviser = Auth::user()->adviser;

        $this->authorizeReport($report);

        $validated = $request->validate([
            'active_listening' => 'required|integer|min:1|max:5',
            'empathy' => 'required|integer|min:1|max:5',
            'respect_professionalism' => 'required|integer|min:1|max:5',
            'ethical_practices' => 'required|integer|min:1|max:5',
            'referral_accuracy' => 'required|integer|min:1|max:5',
            'strengths' => 'nullable|string|max:1000',
            'improvement_areas' => 'nullable|string|max:1000',
            'recommendations' => 'nullable|string|max:1000',
            'recommended_action' => 'required|string|max:255',
            'recommended_action_other' => 'nullable|required_if:recommended_action,other|string|max:200',
            'correction_reason' => 'nullable|string|min:10|max:1000',
            'follow_up_date' => ['nullable', 'date', new \App\Rules\NotPastDate(AdviserFeedback::where('report_id', $report->id)->latest('id')->value('follow_up_date'))],
        ], ['recommended_action_other.required_if' => 'Describe the recommended action.']);
        // "Other" is saved with the Adviser's own words.
        if ($validated['recommended_action'] === 'other') {
            $validated['recommended_action'] = 'Other: '.trim($validated['recommended_action_other']);
        }
        unset($validated['recommended_action_other']);

        if ($report->reviewClosed()) {
            return redirect()->route('adviser.evaluate', $report->id)->with('info', \App\Services\ReviewClosing::CLOSED_MESSAGE);
        }
        // The paired Moderator still has time: say so instead of an error screen.
        if ($wait = app(\App\Services\ModeratorEvaluations::class)->waitingFor($report)) {
            return redirect()->route('adviser.evaluations')->with('info', $wait);
        }
        $service = app(AdviserEvaluationService::class);
        $service->save($report, $validated);

        if ($service->lastSaveWasUnchanged) {
            return redirect()->route('adviser.evaluations')
                ->with('info', 'This session was already evaluated, so no changes were saved.');
        }

        return redirect()->route('adviser.evaluations')
            ->with('success', 'Competency evaluation submitted successfully!');
    }

    /** Panel, Dec 23: the Adviser closes the review with a final remark and a closing comment. */
    public function closeReview(Request $request, $id)
    {
        $report = SessionReport::findOrFail($id);
        $this->authorizeReport($report);
        $data = $request->validate(['review_result' => 'required|in:'.implode(',', array_keys(SessionReport::REVIEW_RESULTS)),
            'review_closing_comment' => 'required|string|min:'.\App\Services\ReviewClosing::COMMENT_MIN.'|max:'.\App\Services\ReviewClosing::COMMENT_MAX],
            ['review_result.required' => 'Choose Satisfactory or Needs improvement.', 'review_closing_comment.required' => 'Write a closing comment for the Helper.',
                'review_closing_comment.min' => 'Write at least '.\App\Services\ReviewClosing::COMMENT_MIN.' characters so the Helper knows why.']);
        $closed = app(\App\Services\ReviewClosing::class)->close($report, $request->user(), $data['review_result'], $data['review_closing_comment']);

        return redirect()->route('adviser.evaluate', $closed->id)->with('success', 'Review closed: '.$closed->reviewResultLabel().'. The Helper was told.');
    }

    private function authorizeReport(SessionReport $report): void
    {
        abort_unless(Auth::user()?->role === 'adviser' && Auth::user()?->is_active, 403);
        $adviserId = app(AdviserScope::class)->actor()->id;
        $helperId = $report->session?->helper_id;

        abort_unless(
            $helperId && Helper::where('id', $helperId)->where('adviser_id', $adviserId)->exists(),
            403,
            'You are not authorized to review this session report.'
        );
    }
}
