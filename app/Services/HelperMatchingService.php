<?php

namespace App\Services;

use App\Events\NewCaseAssigned;
use App\Events\NewHelperAssigned;
use App\Events\QueueUpdated;
use App\Models\AuditLog;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\User;
use App\Traits\BroadcastsSafely;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class HelperMatchingService
{
    use BroadcastsSafely;

    protected int $preSessionBriefMinutes = Helper::PRE_SESSION_BRIEF_MINUTES;

    /** The waiting line: lower comes first. Requests of any other level count as low. */
    public const PRIORITY_RANK = ['emergency' => 0, 'high' => 1, 'moderate' => 2, 'low' => 3];

    /** True while more urgent requests are already being matched first (or the whole line is matched in order). */
    private bool $inPriorityPass = false;

    public function findBestMatchForRisk(string $riskLevel, ?int $excludeHelperId = null): ?Helper
    {
        return $this->findBestMatch(null, $riskLevel, null, null, $excludeHelperId);
    }

    public function countEligibleHelpers(string $riskLevel): int
    {
        return $this->getEligibleHelpers($riskLevel)->count();
    }

    public function waitingMessage(Session $session): string
    {
        // Something the Seeker can fix comes first; then duty hours.
        if (! app(ConsentService::class)->valid($session->seeker, 'privacy_policy') || ! app(ConsentService::class)->valid($session->seeker, 'informed_consent')) {
            return 'Please review and accept the current Privacy Notice and Terms and Conditions in Privacy and consent so automatic matching can proceed. Your request is saved.';
        }
        if (! config('app.relax_duty_hours', false) && ! app(OperatingHoursService::class)->acceptsAssignments()) {
            return app(OperatingHoursService::class)->message().' Your request remains in the queue.';
        }
        if (! $session->permitsPeerMatching()) {
            return 'Your request needs Adviser review before a peer Helper can be assigned. Your request is saved.';
        }

        return 'Finding a ready, qualified Helper with duty capacity. Matching retries automatically.';
    }

    public function findBestMatch(?HelpSeeker $seeker, string $riskLevel, ?string $concernCategory, ?string $language, ?int $excludeHelperId = null, array $excludedHelperIds = []): ?Helper
    {
        $eligibleHelpers = $this->getEligibleHelpers($riskLevel, $excludeHelperId)->reject(fn ($helper) => in_array((int) $helper->id, $excludedHelperIds, true));

        if ($eligibleHelpers->isEmpty()) {
            Log::info('No eligible helpers found', ['risk_level' => $riskLevel]);

            return null;
        }

        if ($seeker) {
            $eligibleHelpers = $eligibleHelpers->reject(fn ($helper) => DB::table('helper_conflicts')->where('helper_id', $helper->id)->where('seeker_id', $seeker->id)->exists());
        }

        return $this->rankHelpers($eligibleHelpers, $riskLevel, $concernCategory, $language)->first();
    }

    /** Every Helper automatic matching could choose for this session, best match first. */
    public function rankedCandidates(Session $session, array $excludedHelperIds = []): Collection
    {
        $risk = $session->matchingRiskLevel();
        $helpers = $this->getEligibleHelpers($risk, $session->helper_id)
            ->reject(fn ($helper) => in_array((int) $helper->id, $excludedHelperIds, true))
            ->reject(fn ($helper) => DB::table('helper_conflicts')->where('helper_id', $helper->id)->where('seeker_id', $session->seeker_id)->exists());

        return $this->rankHelpers($helpers, $risk, $session->concern_category, $session->preferred_language)->values();
    }

    protected function getEligibleHelpers(string $riskLevel, ?int $excludeHelperId = null): Collection
    {
        $relaxed = (bool) config('app.relax_duty_hours', false);
        if (! $relaxed && ! app(OperatingHoursService::class)->acceptsAssignments()) {
            return collect();
        }
        $query = Helper::query()
            // Eligible helpers are selected by declared availability OR the
            // operational status, then narrowed authoritatively by
            // HelperEligibilityService via isAvailable() below.
            ->where(function ($query) {
                $query->whereIn('status', ['available', 'busy'])
                    ->orWhere('availability', 'available');
            })
            ->whereHas('user', fn ($q) => $q->where('is_active', true));
        // The final eligibility check uses the latest submitted readiness record.
        // Do not prefilter through a separate latest-of-many relation: legacy
        // timestamps can disagree with the canonical latest submission by ID.
        $query->with(['currentReadiness', 'schedule', 'helperSpecialties'])
            ->withCount('assignmentBlockers as live_active_sessions_count');

        if (Schema::hasColumn('helpers', 'is_under_review')) {
            $query->where(fn ($q) => $q->where('is_under_review', false)->orWhereNull('is_under_review'));
        }

        if ($excludeHelperId) {
            $query->where('id', '!=', $excludeHelperId);
        }

        return $query->get()->filter(fn (Helper $helper) => $helper->isAvailable() && $helper->canHandleRiskLevel($riskLevel));
    }

    protected function getRequiredCompetencyForRisk(string $riskLevel): int
    {
        return match ($riskLevel) {
            'emergency' => 4,
            'high' => 3,
            'moderate' => 2,
            default => 1,
        };
    }

    /**
     * Panel, Dec 23: among the Helpers who are free, the highest competency gets the Seeker (the average of all
     * their evaluations, or the current score before the first one). Specialty, language and workload only break ties.
     */
    protected function rankHelpers(Collection $helpers, string $riskLevel, ?string $concernCategory, ?string $language): Collection
    {
        $competency = app(CompetencySummary::class)->forHelpers($helpers->pluck('id'));

        return $helpers->map(function (Helper $helper) use ($riskLevel, $concernCategory, $language, $competency) {
            $matchingScore = $helper->calculateMatchingScore($riskLevel, $concernCategory, $language);
            $helper->ranking_competency = round((float) ($competency->get($helper->id)['average'] ?? $helper->competency_score), 2);
            $helper->ranking_specialty = $helper->getSpecialtyMatchScore($concernCategory ?? '');
            $helper->ranking_language = $helper->getLanguageMatchScore($language ?? '');

            $helper->current_shift_sessions = \App\Support\ProgramRules::sessionsPerDuty() - $helper->getRemainingCapacity();
            $helper->matching_score = $matchingScore;
            $helper->matching_details = [
                'competency_score' => ((float) $helper->competency_score / 5) * 100,
                'ranking_competency' => $helper->ranking_competency,
                'workload_score' => $helper->calculateWorkloadScore(),
                'specialty_score' => $helper->getSpecialtyMatchScore($concernCategory ?? ''),
                'language_score' => $helper->getLanguageMatchScore($language ?? ''),
                'availability_score' => $helper->getAvailabilityScore(),
                'experience_score' => $helper->getExperienceScore(),
                'total_score' => $matchingScore,
            ];

            return $helper;
        })->sortBy([['ranking_competency', 'desc'], ['ranking_specialty', 'desc'], ['ranking_language', 'desc'], ['current_shift_sessions', 'asc'], ['available_since', 'asc'], ['id', 'asc']])->values();
    }

    public function getMatchingDetails(Helper $helper): array
    {
        return $helper->matching_details ?? [
            'competency_score' => ((float) $helper->competency_score / 5) * 100,
            'workload_score' => $helper->calculateWorkloadScore(),
            'specialty_score' => 0,
            'language_score' => 0,
            'availability_score' => $helper->getAvailabilityScore(),
            'experience_score' => $helper->getExperienceScore(),
            'total_score' => 0,
        ];
    }

    public function matchWaitingRequests(): void
    {
        app(StaleQueueRequests::class)->expire();
        // Reconcile helpers whose declared availability is ahead of their
        // operational status (e.g. just verified or just came on shift) so a
        // seeker refresh can match without a running scheduler.
        $maintenance = app(HelperWorkflowMaintenance::class);
        $maintenance->releaseUnavailableRecommendations();
        $maintenance->reconcileAllReadyHelpers();

        // The whole line is matched in order, so each request need not match the more urgent ones first.
        $this->inPriorityPass = true;
        try {
            QueueRequest::where('request_status', 'waiting')
                ->orderByRaw("CASE priority_level WHEN 'emergency' THEN 0 WHEN 'high' THEN 1 WHEN 'moderate' THEN 2 ELSE 3 END")
                ->orderBy('request_date')->orderBy('id')->get()
                ->each(function (QueueRequest $queue) {
                    try {
                        $this->processQueueRequest($queue);
                    } catch (\Throwable $e) {
                        // A failed transaction for one request must not stop all
                        // other waiting Seekers from receiving an eligible Helper.
                        report($e);
                    }
                });
        } finally {
            $this->inPriorityPass = false;
        }
    }

    /** Waiting requests more urgent than this one, most urgent and oldest first. */
    protected function moreUrgentWaiting(QueueRequest $queue): Collection
    {
        $rank = self::PRIORITY_RANK[$queue->priority_level] ?? 3;
        $levels = array_keys(array_filter(self::PRIORITY_RANK, fn (int $other) => $other < $rank));
        if ($levels === []) {
            return collect();
        }

        return QueueRequest::where('request_status', 'waiting')->whereKeyNot($queue->id)->whereIn('priority_level', $levels)
            ->orderByRaw("CASE priority_level WHEN 'emergency' THEN 0 WHEN 'high' THEN 1 WHEN 'moderate' THEN 2 ELSE 3 END")
            ->orderBy('request_date')->orderBy('id')->get();
    }

    public function processQueueRequest(QueueRequest $queue, ?int $excludeHelperId = null): ?Session
    {
        if ($queue->request_status === 'waiting' && $queue->request_date->lte(now()->subHours(24))) {
            app(StaleQueueRequests::class)->expire();
            $queue->refresh();
        }
        if ($queue->request_status !== 'waiting' || (! config('app.relax_duty_hours', false) && ! app(OperatingHoursService::class)->acceptsAssignments())) {
            return null;
        }
        // Every way of matching one request follows the line: more urgent waiting requests are matched first,
        // so a free Helper goes to the most urgent request they may take. Ones that cannot be matched to a
        // peer Helper (for example waiting for an Adviser's review) hold nobody.
        if (! $this->inPriorityPass) {
            $this->inPriorityPass = true;
            try {
                foreach ($this->moreUrgentWaiting($queue) as $urgent) {
                    try {
                        $this->processQueueRequest($urgent, $excludeHelperId);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            } finally {
                $this->inPriorityPass = false;
            }
            $queue->refresh();
            if ($queue->request_status !== 'waiting') {
                return null;
            }
        }
        $session = $this->pendingSessionForQueue($queue);
        if (! $session || ! $session->submitted_at || ! $session->permitsPeerMatching() || ! $session->seeker?->user?->is_active) {
            return null;
        }
        $excluded = $this->declinedOffers($session);
        app(QueueAssignmentHistory::class)->processed($queue);
        $eligible = $this->getEligibleHelpers($session->matchingRiskLevel(), $excludeHelperId)
            ->reject(fn ($candidate) => in_array($candidate->id, $excluded, true))
            ->reject(fn ($candidate) => DB::table('helper_conflicts')->where('helper_id', $candidate->id)->where('seeker_id', $session->seeker_id)->exists());
        $ranked = $this->rankHelpers($eligible, $session->matchingRiskLevel(), $session->concern?->concern_name, $session->preferred_language ?? $queue->seeker?->user?->preferred_language);
        // The Seeker asked for their previous Helper: try them first when they are eligible right now.
        if ($session->preferred_helper_id) {
            $ranked = $ranked->sortBy(fn ($helper) => (int) $helper->id === (int) $session->preferred_helper_id ? 0 : 1)->values();
        }
        foreach ($ranked as $helper) {
            // Revalidate under lock. A candidate can become busy after ranking;
            // try the next eligible candidate instead of leaving the queue stuck.
            $result = $this->manualAssign($queue, $helper->id, false, false, 'automatic');
            if ($result instanceof Session) {
                return $result;
            }
            if ($queue->fresh()?->request_status !== 'waiting') {
                return null;
            }
        }

        return $this->pairWithWaitingOffer($queue, $session, $excluded, $excludeHelperId);
    }

    /**
     * No qualified Helper is free: when this request or an offer a Helper has not answered yet is an emergency, offer
     * this request to that Helper too, so they choose which one to take (the other goes back to the queue when they
     * accept). Never next to two offers, an accepted offer, a started session or a scheduled appointment.
     */
    protected function pairWithWaitingOffer(QueueRequest $queue, Session $session, array $declined, ?int $excludeHelperId): ?Session
    {
        if ($queue->scheduled_date) {
            return null;
        }
        $emergency = PairedOffers::isEmergency($session);
        $helpers = Session::where('session_status', Session::STATUS_HELPER_ASSIGNED)->whereNull('helper_accepted_at')->whereNotNull('helper_id')
            ->whereKeyNot($session->id)
            ->where(fn ($q) => $q->whereNull('pre_session_brief_expires_at')->orWhere('pre_session_brief_expires_at', '>', now()))
            ->whereHas('queue', fn ($q) => $q->whereNull('scheduled_date'))
            ->when($excludeHelperId, fn ($q) => $q->where('helper_id', '!=', $excludeHelperId))
            ->whereNotIn('helper_id', $declined)
            ->with(['queue', 'helper.user', 'helper.currentReadiness', 'helper.schedule', 'helper.helperSpecialties'])->orderBy('id')->get()
            ->filter(fn (Session $offer) => PairedOffers::isEmergency($offer) !== $emergency)
            ->map(fn (Session $offer) => $offer->helper)->filter()->unique('id')
            // Every rule (duty, readiness, capacity, competency, conflicts...) with the waiting offer allowed beside it.
            ->filter(fn (Helper $helper) => app(HelperEligibilityService::class)->allows($helper, $session))
            ->values();
        if ($helpers->isEmpty()) {
            return null;
        }
        $ranked = $this->rankHelpers($helpers, $session->matchingRiskLevel(), $session->concern?->concern_name, $session->preferred_language ?? $queue->seeker?->user?->preferred_language);
        foreach ($ranked as $helper) {
            $result = $this->manualAssign($queue, $helper->id, false, false, 'automatic');
            if ($result instanceof Session) {
                return $result;
            }
            if ($queue->fresh()?->request_status !== 'waiting') {
                return null;
            }
        }

        return null;
    }

    /**
     * Assign a helper to a waiting request.
     *
     * @return Session on success, or a string containing the concrete
     *                 rejection reason when the assignment cannot complete.
     */
    public function manualAssign(QueueRequest $queue, int $helperId, bool $emergencyOverride = false, bool $reassign = false, string $method = 'manual', ?Carbon $scheduledStart = null): Session|string|null
    {
        $reason = DB::transaction(function () use ($queue, $helperId, $emergencyOverride, $reassign, $method, $scheduledStart) {
            $queue = QueueRequest::whereKey($queue->id)->lockForUpdate()->firstOrFail();
            if ($queue->request_status !== ($reassign ? 'assigned' : 'waiting')) {
                return 'This request is no longer waiting in the queue.';
            }
            $helper = Helper::whereKey($helperId)->lockForUpdate()->first();
            $session = $this->pendingSessionForQueue($queue);
            if (! $session || ! $session->submitted_at || ! $session->permitsPeerMatching()) {
                return 'This request requires a different competency or adviser review and cannot be assigned to a peer helper.';
            }
            // A Helper is never matched to someone who can no longer sign in.
            if (! $session->seeker?->user?->is_active) {
                return 'The Seeker\'s account is inactive, so this request cannot be assigned.';
            }
            if (config('app.relax_duty_hours', false) || app(OperatingHoursService::class)->acceptsAssignments()) {
                app(QueueAssignmentHistory::class)->processed($queue);
            }
            if (in_array($helperId, $this->declinedOffers($session), true)) {
                return app(HelperEligibilityService::class)->declinedOfferReason($session);
            }
            if ($session->permitsEmergencySupport() && $emergencyOverride) {
                return 'Emergency support requires all normal Helper eligibility checks.';
            }
            if (! $helper) {
                return 'The selected helper could not be found.';
            }
            if (! $helper->user?->is_active) {
                return 'The selected helper account is inactive.';
            }
            $consents = app(ConsentService::class);
            if (! $consents->valid($session->seeker, 'privacy_policy') || ! $consents->valid($session->seeker, 'informed_consent')) {
                return 'The seeker does not have the current consents required for a session.';
            }
            if (DB::table('helper_conflicts')->where('helper_id', $helperId)->where('seeker_id', $session->seeker_id)->exists()) {
                return 'A declared conflict prevents this assignment.';
            }
            if (! $helper->canHandleRiskLevel($session->matchingRiskLevel())) {
                return 'This request requires a different competency or adviser review and cannot be assigned to a peer helper.';
            }

            // Capacity and concurrency rules: a helper is never overloaded past
            // one live session or the two-session duty-shift limit. The
            // duty-shift limit is bypassed while RELAX_DUTY_HOURS is enabled
            // for testing; concurrency is always enforced, even under an
            // override.
            if ($helper->getRemainingCapacity() === 0) {
                return 'The two-session duty-shift limit has been reached.';
            }
            // An emergency and another request may wait for the Helper together; a scheduled appointment never pairs.
            if ($scheduledStart ? $helper->assignmentBlockers()->where('id', '!=', $session->id)->exists() : app(PairedOffers::class)->blocks($helper, $session)) {
                return 'The helper is already assigned to an active session.';
            }

            $overrideReasons = [];
            $helperEligibility = app(HelperEligibilityService::class);
            if ($emergencyOverride) {
                // Audited moderator override: bypass verification, off-duty and
                // readiness/availability blocks, but never the seeker-safety or
                // capacity rules enforced above.
                $overrideReasons = collect($helperEligibility->reasons($helper, $session, true))
                    ->reject(fn (string $r) => str_contains($r, 'Service is closed for new assignments.'))
                    ->values()->all();
            } else {
                if (! config('app.relax_duty_hours', false) && ! app(OperatingHoursService::class)->acceptsAssignments()) {
                    return 'Service is closed for new assignments.';
                }
                // Single authoritative eligibility check (readiness, shift, capacity…).
                if (! $helperEligibility->allows($helper, $session)) {
                    $reasons = $helperEligibility->reasons($helper, $session);

                    return collect($reasons)->first(fn ($r) => ! str_contains($r, 'Service is closed for new assignments.'))
                        ?? $reasons[0] ?? 'The helper is not currently eligible for this assignment.';
                }
            }
            $session = $this->pendingSessionForQueue($queue);
            if ($reassign && (! $session || $session->session_status !== Session::STATUS_HELPER_ASSIGNED)) {
                return 'This request is no longer awaiting helper acceptance.';
            }
            $oldHelperId = $session?->helper_id;
            if ($reassign && $oldHelperId === $helperId) {
                return 'That helper is already assigned to this request.';
            }
            $session ??= Session::create([
                'seeker_id' => $queue->seeker_id, 'session_type' => 'chat',
                'risk_level' => $queue->priority_level, 'created_date' => now(),
            ]);
            $session->update([
                'helper_id' => $helper->id, 'queue_request_id' => $queue->id,
                'moderator_id' => Auth::user()?->moderator?->id ?? $session->moderator_id,
                'session_status' => Session::STATUS_HELPER_ASSIGNED, 'scheduled_start' => $scheduledStart ?? now()->addMinutes(2),
                'match_method' => $method, 'matched_by' => $method === 'automatic' ? 'system' : (string) Auth::id(),
                'helper_accepted_at' => null, 'match_status' => 'awaiting_acceptance',
                'pre_session_brief_expires_at' => $scheduledStart ?? now()->addMinutes($this->preSessionBriefMinutes),
            ]);
            $queue->update([
                'assigned_helper_id' => $helper->id, 'request_status' => 'assigned',
                'queue_position' => null, 'estimated_wait' => null, 'matched_date' => now(),
                'matching_started_at' => now(), 'helper_proposed_at' => now(),
                'scheduled_date' => $scheduledStart,
            ]);
            $helper->update(['status' => 'busy']);
            $helper->syncSessionCounters();
            if ($oldHelperId && $oldHelperId !== $helper->id && ($old = Helper::find($oldHelperId))) {
                $old->syncSessionCounters();
                if ($old->status === 'busy' && ! $old->assignmentBlockers()->exists()) {
                    app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($old);
                }
            }
            $this->logAssignment($queue, $helper, $method);
            app(QueueAssignmentHistory::class)->offered($queue, $session, $helper, $method, $emergencyOverride);
            SupportAudit::record('match_recommended', $session);
            Cache::forget('moderator_dashboard_stats');
            if ($emergencyOverride) {
                SupportAudit::record('match_override', $session, [
                    'helper_id' => $helper->id,
                    'queue_id' => $queue->id,
                    'moderator_id' => Auth::user()?->moderator?->id,
                    'bypassed_reasons' => $overrideReasons,
                ]);
            }
            DB::afterCommit(function () use ($session, $helper) {
                $this->sendAssignmentNotifications($session, $helper);
                $this->broadcastQueueUpdated();
                if ($session->seeker) {
                    $this->broadcastSafely(new NewHelperAssigned($session, $session->seeker->user_account_id, 'Peer Helper '.str_pad((string) $helper->id, 4, '0', STR_PAD_LEFT), $helper->competency_level));
                }
            });

            return $session;
        });

        return $reason;
    }

    private function declinedOffers(Session $session): array
    {
        return app(HelperEligibilityService::class)->declinedOffers($session);
    }

    protected function pendingSessionForQueue(QueueRequest $queue): ?Session
    {
        return Session::with('concern')
            ->where('seeker_id', $queue->seeker_id)
            ->where('queue_request_id', $queue->id)
            ->whereIn('session_status', Session::PENDING_STATUSES)
            ->latest('created_date')
            ->first();
    }

    protected function logAssignment(QueueRequest $queue, Helper $helper, string $method): void
    {
        AuditLog::create([
            'user_account_id' => Auth::id(),
            'action' => 'helper_assigned',
            'module' => 'matching',
            'description' => json_encode([
                'queue_id' => $queue->id,
                'seeker_id' => $queue->seeker_id,
                'helper_id' => $helper->id,
                'risk_level' => $queue->priority_level,
                'method' => $method,
                'matching_score' => $helper->matching_score ?? null,
            ]),
        ]);
    }

    protected function sendAssignmentNotifications(Session $session, Helper $helper): void
    {
        Notification::create([
            'user_account_id' => $helper->user_account_id,
            'title' => 'New case assigned',
            'message' => 'You have been assigned to support '.($session->seeker?->generated_alias ?? 'a seeker').($session->requires_immediate_action ? '. Urgent staff safety review is open. Prioritize this assignment and follow the support plan.' : '. Follow the support plan and escalate safety concerns.'),
            'notification_type' => 'assignment',
            'type_icon' => 'fa-clipboard-list',
            'link' => '/helper/session/'.$session->id.'/pre-assessment',
            'status' => 'unread',
        ]);
        if (Session::where('helper_id', $helper->id)->whereKeyNot($session->id)->where('session_status', Session::STATUS_HELPER_ASSIGNED)->whereNull('helper_accepted_at')->exists()) {
            Notification::create([
                'user_account_id' => $helper->user_account_id, 'title' => 'You have two requests',
                'message' => 'An emergency request and another request are both waiting for you. Accept the one you will take; the other goes back to the queue.',
                'notification_type' => 'assignment', 'status' => 'unread', 'link' => '/helper/cases',
            ]);
        }

        $alert = $session->emergencyAlerts()->whereNotIn('status', ['resolved', 'closed'])->latest('id')->first();
        if ($alert) {
            Notification::create([
                'user_account_id' => $helper->user_account_id, 'title' => 'Urgent safety case assigned',
                'message' => 'An emergency review is open for your assigned case. Prioritize the assignment and follow the Adviser instructions.',
                'notification_type' => 'emergency', 'status' => 'unread',
                'link' => '/helper/session/'.$session->id.'/pre-assessment',
            ]);
            if ($helper->adviser?->user?->is_active && $helper->adviser->user->role === 'adviser'
                && (int) $helper->adviser_id !== (int) $alert->adviser_id) {
                Notification::create([
                    'user_account_id' => $helper->adviser->user_account_id, 'title' => 'Urgent case assigned to your Helper',
                    'message' => 'Your Helper has been assigned a case with an open emergency review. Coordinate with the responsible reviewer.',
                    'notification_type' => 'emergency', 'status' => 'unread',
                    'link' => route('adviser.emergencies.show', $alert->id, false),
                ]);
            }
        }

        if ($session->seeker?->user_account_id) {
            Notification::create([
                'user_account_id' => $session->seeker->user_account_id,
                'title' => 'Helper matched',
                'message' => 'A helper has been matched to your request.',
                'notification_type' => 'assignment',
                'type_icon' => 'fa-handshake',
                'link' => '/request/matching',
                'status' => 'unread',
            ]);
        }

        $this->broadcastSafely(new NewCaseAssigned($session, $helper->user_account_id));
    }

    protected function broadcastQueueUpdated(): void
    {
        foreach (User::where('role', 'moderator')->pluck('id') as $moderatorUserId) {
            $this->broadcastSafely(new QueueUpdated($moderatorUserId));
        }
    }
}
