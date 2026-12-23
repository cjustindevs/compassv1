<?php

namespace App\Http\Controllers\Helper;

use App\Events\CaseDeclined;
use App\Http\Controllers\Controller;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Services\HelperMatchingService;
use App\Services\HelperWorkflowMaintenance;
use App\Services\SeekerWorkflowService;
use App\Services\SupportAudit;
use App\Traits\BroadcastsSafely;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HelperCaseController extends Controller
{
    /** Why a Helper declines a case. "Other" asks the Helper to describe it. */
    public const DECLINE_REASONS = ['fatigue' => 'Fatigue', 'illness' => 'Illness', 'personal_emergency' => 'Personal emergency',
        'academic_conflict' => 'Academic conflict', 'conflict_of_interest' => 'Conflict of interest', 'unavailable' => 'Unavailable', 'other' => 'Other'];

    use BroadcastsSafely;

    /**
     * List all sessions assigned to the logged-in helper (from the database).
     */
    public function index(Request $request)
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;
        // QA Nov 24: search, status and mode filters with pagination (the list used to stop at 50 rows).
        $filters = $request->validate([
            'q' => 'nullable|string|max:80', 'status' => 'nullable|in:awaiting,active,completed,closed',
            'mode' => 'nullable|in:chat,voice', 'page' => 'nullable|integer|min:1',
        ]);
        $owned = fn () => Session::where('helper_id', $helper->id);
        $query = $owned()->with(['seeker:id,id,user_account_id,generated_alias,age,gender', 'seeker.user:id,id,preferred_language', 'concern:id,concern_name', 'evaluation']);
        if ($q = trim($filters['q'] ?? '')) {
            $query->where(function ($query) use ($q) {
                if (preg_match('/^(?:R-|#)?0*(\d+)$/i', $q, $match)) {
                    $query->whereKey((int) $match[1]);
                } else {
                    $query->whereHas('seeker', fn ($seeker) => $seeker->where('generated_alias', 'like', '%'.$q.'%'));
                }
            });
        }
        match ($filters['status'] ?? null) {
            'awaiting' => $query->where('session_status', 'helper_assigned'),
            'active' => $query->where('session_status', 'active'),
            'completed' => $query->whereIn('session_status', ['completed', 'evaluated']),
            'closed' => $query->whereIn('session_status', ['cancelled', 'no_show']),
            default => null,
        };
        if ($mode = $filters['mode'] ?? null) {
            $mode === 'voice' ? $query->where('session_type', 'voice') : $query->where('session_type', '!=', 'voice');
        }
        // An emergency waiting for an answer is listed first.
        $sessions = $query->orderByRaw("CASE WHEN session_status = 'helper_assigned' AND helper_accepted_at IS NULL AND risk_level = 'emergency' THEN 0 ELSE 1 END")
            ->orderByDesc('created_date')->orderByDesc('id')->paginate(10)->withQueryString();

        $earlier = app(\App\Services\SeekerHistoryService::class)->earlierCounts($sessions->getCollection()->pluck('seeker_id')->all(), $helper->id);
        $cases = $sessions->through(function (Session $session) use ($earlier, $helper) {
            $expired = $session->session_status === 'helper_assigned' && $session->pre_session_brief_expires_at?->isPast();
            // Finished sessions other than this one.
            $self = in_array($session->session_status, ['completed', 'evaluated'], true) ? 1 : 0;

            return [
                'id' => $session->id,
                'reference' => $session->reference_number,
                'alias' => $session->seeker->generated_alias ?? 'Unknown',
                'earlier' => max(0, ($earlier[$session->seeker_id]['total'] ?? 0) - $self),
                'earlier_with_you' => max(0, ($earlier[$session->seeker_id]['with_you'] ?? 0) - $self),
                'status' => $session->session_status,
                'status_label' => $expired ? 'Recommendation expired' : ($session->session_status === 'helper_assigned' ? ($session->helper_accepted_at ? 'Ready to start' : 'Awaiting acceptance') : $session->status_label),
                'accepted' => (bool) $session->helper_accepted_at,
                'risk' => 'Assigned support',
                'risk_class' => 'assigned',
                'mode' => $session->mode_label,
                'language' => $session->seeker?->user?->preferred_language ?: 'English',
                'concern' => $session->concern_label ?? 'No concern specified',
                'age' => $session->seeker?->age,
                'gender' => $session->seeker?->genderLabel(),
                'created' => $session->created_at?->timezone('Asia/Manila')->format('M d, Y h:i A'),
                'waiting' => $session->created_at?->diffForHumans(),
                'scheduled_start' => $session->scheduled_start,
                'rating' => $session->evaluation && ($rating = \App\Services\AdviserAnalytics::rating((float) $session->evaluation->overall_score)) !== null
                    ? \App\Support\ScoreFormat::number($rating).' / 5' : null,
                'active' => $session->session_status === 'active',
                'expired' => $expired,
                'pending' => $session->session_status === 'helper_assigned' && ! $expired,
                'emergency' => $session->session_status === 'helper_assigned' && ! $session->helper_accepted_at && ! $expired && \App\Services\PairedOffers::isEmergency($session),
                'completed' => in_array($session->session_status, ['completed', 'evaluated', 'cancelled', 'no_show']),
            ];
        });

        // Counts cover every owned case, not just the visible page.
        $stats = [
            'pending' => $owned()->where('session_status', 'helper_assigned')
                ->where(fn ($q) => $q->whereNull('pre_session_brief_expires_at')->orWhere('pre_session_brief_expires_at', '>', now()))->count(),
            'active' => $owned()->where('session_status', 'active')->count(),
            'completed' => $owned()->whereIn('session_status', ['completed', 'evaluated', 'cancelled', 'no_show'])->count(),
        ];

        // An emergency and another request waiting together: the Helper chooses one.
        $choosing = app(\App\Services\PairedOffers::class)->waiting($helper)
            ->reject(fn (Session $offer) => $offer->pre_session_brief_expires_at?->isPast())->count() > 1;

        return view('helper.cases', compact('cases', 'stats', 'filters', 'choosing'));
    }

    /**
     * Show a single assigned case with its conversation and documentation.
     */
    public function show(int $id)
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;

        $session = Session::with([
            'seeker',
            'seeker.user',
            'concern',

            'report',
            'evaluation',
            'callLog',
        ])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        $session->setRelation('messages', $session->helper_accepted_at && $session->isActive() ? $session->messages()->orderBy('sent_datetime')->limit(50)->get() : collect());

        return view('helper.cases-show', compact('session'));
    }

    /**
     * Accept a pending helper_assigned case — mark it active.
     */
    public function accept(Request $request, int $id)
    {
        \App\Support\HelperCaseActionLog::record('accept', $request, $id);
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker', 'helper'])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);
        if (! $session->helper_accepted_at && ! $session->pre_session_brief_expires_at?->isPast() && ! $request->session()->has(\App\Services\SeekerHistoryService::seenKey($session->id))) {
            return redirect()->route('helper.session.pre-assessment', $session->id)
                ->with('info', 'Read the Seeker\'s session history in the brief before you accept.');
        }

        try {
            $session = app(SeekerWorkflowService::class)->accept(Auth::user(), $session);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() === 409 && $session->pre_session_brief_expires_at?->isPast()) {
                app(HelperWorkflowMaintenance::class)->releaseRecommendation($session, 'expired');
            }

            return redirect()->route('helper.cases')->with('error', $e->getMessage());
        }

        return redirect()->route('helper.session.pre-assessment', $session->id)->with('success', 'Request accepted. Review the brief, then start the session.');
    }

    /**
     * Decline a pending case — release it back to the queue and try to
     * match another available helper right away.
     */
    public function decline(Request $request, int $id)
    {
        \App\Support\HelperCaseActionLog::record('decline', $request, $id);
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;
        abort_unless(Auth::user()->role === 'helper' && Auth::user()->is_active && $helper, 403);
        $data = $request->validate(['reason' => ['required', \Illuminate\Validation\Rule::in(array_keys(self::DECLINE_REASONS))],
            'reason_other' => 'nullable|required_if:reason,other|string|max:200'], ['reason_other.required_if' => 'Describe the reason for declining.']);
        try {
            $session = DB::transaction(function () use ($helper, $id, $data) {
                Helper::whereKey($helper->id)->lockForUpdate()->firstOrFail();
                $session = Session::where('helper_id', $helper->id)->lockForUpdate()->findOrFail($id);
                abort_unless($session->session_status === 'helper_assigned', 409, 'This case can no longer be declined.');
                abort_if($session->pre_session_brief_expires_at?->isPast(), 409, 'This recommendation expired. Await a new match.');
                $session->update(['helper_id' => null, 'session_status' => 'waiting', 'match_status' => 'declined', 'helper_accepted_at' => null, 'scheduled_start' => null, 'pre_session_brief_expires_at' => null]);
                $session->queue?->update(['request_status' => 'waiting', 'assigned_helper_id' => null, 'matched_date' => null, 'helper_declined_at' => now()]);
                $helper->syncSessionCounters();
                if (! $helper->activeSessions()->exists()) {
                    app(\App\Services\HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper);
                }
                SupportAudit::record('helper_declined', $session, ['reason' => $data['reason'], 'helper_id' => $helper->id]
                    + ($data['reason'] === 'other' ? ['reason_detail' => trim($data['reason_other'])] : []));
                if ($session->risk_level === 'emergency') {
                    foreach (\App\Models\User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $recipient) {
                        Notification::create(['user_account_id'=>$recipient, 'title'=>'Emergency support needs another Helper',
                            'message'=>'A Helper declined an emergency support offer. Coordinate another connection; Adviser review remains open.',
                            'notification_type'=>'emergency', 'link'=>'/moderator/emergency']);
                    }
                }
                if ($data['reason'] === 'conflict_of_interest') {
                    DB::table('helper_conflicts')->updateOrInsert(['helper_id' => $helper->id, 'seeker_id' => $session->seeker_id], ['reported_by' => Auth::id(), 'created_at' => now()]);
                }
                if ($session->seeker) {
                    Notification::create(['user_account_id' => $session->seeker->user_account_id,
                        'title' => 'Helper Unavailable', 'message' => 'Your helper declined. Your request is waiting for another eligible helper.',
                        'notification_type' => 'session', 'type_icon' => 'fa-triangle-exclamation', 'link' => '/request/matching']);
                }

                return $session;
            }, 3);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $current = Session::find($id);
            if ($current?->pre_session_brief_expires_at?->isPast()) {
                app(HelperWorkflowMaintenance::class)->releaseRecommendation($current, 'expired');

                return redirect()->route('helper.cases')->with('error', 'This recommendation expired. Await a new match.');
            }

            return redirect()->route('helper.cases')->with('error', $e->getMessage());
        }
        if ($session->seeker?->user_account_id) {
            $this->broadcastSafely(new CaseDeclined($session, $session->seeker->user_account_id));
        }
        if ($session->queue) {
            app(HelperMatchingService::class)->processQueueRequest($session->queue->fresh(), $helper->id);
        }

        return redirect()->route('helper.cases')->with('success', 'Case declined and returned to the queue.');
    }
}
