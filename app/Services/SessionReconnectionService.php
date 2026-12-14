<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Models\SessionReconnection;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionReconnectionService
{
    // Helpers post a heartbeat every 15 seconds, but background tabs throttle
    // timers to about once a minute, so only prolonged silence is treated as a
    // real disconnection instead of flagging an alive helper on every tick.
    public const HEARTBEAT_STALE_SECONDS = 120;

    // A Seeker is shown as away after the same silence. After ten minutes the Helper may end the
    // session; after twenty it ends on its own. Emergency sessions are never ended this way: the
    // responsible Adviser is told instead.
    public const SEEKER_END_MINUTES = 10;

    public const SEEKER_AUTO_CLOSE_MINUTES = 20;

    /** Seconds since the Seeker's page last reported in; null before it ever has. */
    public function seekerAbsentSeconds(Session $session): ?int
    {
        return $session->seeker_heartbeat_at ? max(0, (int) $session->seeker_heartbeat_at->diffInSeconds(now(), false)) : null;
    }

    public function seekerAway(Session $session): bool
    {
        return ($this->seekerAbsentSeconds($session) ?? 0) >= self::HEARTBEAT_STALE_SECONDS;
    }

    private function emergency(Session $session): bool
    {
        return (bool) ($session->requires_immediate_action || $session->risk_level === 'emergency');
    }

    /** What the Helper's page shows about the Seeker's connection. */
    public function seekerState(Session $session): array
    {
        $seconds = $this->seekerAbsentSeconds($session);
        $away = $session->isActive() && ($seconds ?? 0) >= self::HEARTBEAT_STALE_SECONDS;

        return ['away' => $away, 'absent_minutes' => $away ? intdiv($seconds, 60) : 0, 'emergency' => $this->emergency($session),
            'can_end' => $away && ! $this->emergency($session) && $seconds >= self::SEEKER_END_MINUTES * 60,
            'auto_close_minutes' => self::SEEKER_AUTO_CLOSE_MINUTES];
    }

    /**
     * End a session because the Seeker left: by the Helper after ten minutes away, or automatically after twenty.
     * Returns false when the session no longer qualifies (the Seeker came back, it already ended, or it is an emergency).
     */
    public function endForSeekerAbsence(Session $session, bool $automatic = false): bool
    {
        $ended = DB::transaction(function () use ($session, $automatic) {
            $session = Session::lockForUpdate()->findOrFail($session->id);
            $minutes = $automatic ? self::SEEKER_AUTO_CLOSE_MINUTES : self::SEEKER_END_MINUTES;
            if (! $session->isActive() || $this->emergency($session) || ($this->seekerAbsentSeconds($session) ?? 0) < $minutes * 60) {
                return false;
            }
            if (app(SessionDurationService::class)->expire($session)) {
                return false;
            }
            $away = intdiv($this->seekerAbsentSeconds($session), 60);
            $session->update(['session_status' => Session::STATUS_COMPLETED, 'completion_status' => 'completed', 'completion_reason' => 'seeker_disconnected', 'end_time' => now(),
                'duration' => min(\App\Support\ProgramRules::sessionMinutes(), max(1, (int) $session->start_time->diffInMinutes(now())))]);
            $session->queue?->update(['completed_at' => now()]);
            SupportAudit::record('session_completed', $session, ['reason' => 'seeker_disconnected', 'automatic' => $automatic, 'away_minutes' => $away]);
            app(SessionDurationService::class)->notifyDocumentationCompletion($session);
            if ($helper = $session->helper) {
                $helper->syncSessionCounters();
                if (! $helper->activeSessions()->exists()) {
                    app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper);
                }
                if ($automatic) {
                    Notification::create(['user_account_id' => $helper->user_account_id, 'title' => 'Session ended: the Seeker left',
                        'message' => 'The Seeker was away for '.$away.' minutes, so the session ended. Complete the summary and reflection.', 'notification_type' => 'session', 'link' => '/helper/session/'.$session->id.'/notes']);
                }
            }
            Notification::create(['user_account_id' => $session->seeker?->user_account_id, 'title' => 'Your session ended while you were away',
                'message' => 'You were away for '.$away.' minutes, so the session ended. If you still need support, you can start a new request.', 'notification_type' => 'session', 'link' => '/seeker/requests']);

            return true;
        });
        if ($ended) {
            app(SessionDurationService::class)->announceEnded($session->fresh(), $automatic ? 'system' : 'helper');
        }

        return $ended;
    }

    public function absentMinutes(Session $session, SessionReconnection $incident): int
    {
        $lastSeen = $session->helper_heartbeat_at ?? $session->start_time ?? $incident->detected_at;
        return max(0, (int) Carbon::parse($lastSeen)->diffInMinutes(now(), false));
    }

    public function current(Session $session)
    {
        return SessionReconnection::where('session_id', $session->id)->latest('id')->first();
    }

    private function notice($recipient, $title, $link)
    {
        if ($recipient) {
            Notification::create(['user_account_id' => $recipient, 'title' => $title, 'message' => 'Open the session connection review for the next step.', 'notification_type' => 'session', 'link' => $link]);
        }
    }

    /** Moderators and, for an emergency session, its Adviser. Kept for moments that need a person. */
    private function staff(Session $session, $title)
    {
        foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $id) {
            $this->notice($id, $title, '/moderator/reconnections');
        }
        $this->emergencyAdviser($session, $title);
    }

    /** Routine connection updates go only to the Adviser responsible for an emergency session. */
    private function emergencyAdviser(Session $session, $title)
    {
        if ($session->requires_immediate_action || $session->risk_level === 'emergency') {
            $reviewer = $session->supportEmergencyAlert?->adviser ?? $session->emergencyAlerts()->latest('id')->first()?->adviser;
            $this->notice($reviewer?->user_account_id ?? $session->helper?->adviser?->user_account_id, 'Emergency session: '.$title, '/adviser/emergencies');
        }
    }

    public function heartbeat(Session $session): void
    {
        $user = Auth::user();
        if ($user?->is_active && $user->role === 'seeker' && $user->helpSeeker?->id === $session->seeker_id) {
            abort_unless(Session::whereKey($session->id)->where('session_status', Session::STATUS_ACTIVE)->update(['seeker_heartbeat_at' => now()]) === 1, 409);

            return;
        }
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'helper' && Auth::user()->helper?->id === $session->helper_id, 403);
        DB::transaction(function () use ($session) {
            $session = Session::lockForUpdate()->findOrFail($session->id);
            abort_unless($session->helper_id === Auth::user()->helper->id && $session->isActive(), 409);
            $session->forceFill(['helper_heartbeat_at' => now()])->save();
            $incident = $this->current($session);
            if ($incident && in_array($incident->status, ['interrupted', 'waiting', 'requested', 'offered'])) {
                // A replacement Helper holding an offer is told it was withdrawn, instead of it silently vanishing.
                if ($incident->status === 'offered' && $incident->offered_helper_id) {
                    $this->notice(Helper::find($incident->offered_helper_id)?->user_account_id, 'Replacement offer withdrawn: the original Helper reconnected', '/helper/reconnections');
                }
                $incident->update(['status' => 'reconnected', 'resolved_at' => now()]);
                SupportAudit::record('helper_reconnected', $session);
                $this->emergencyAdviser($session, 'Helper reconnected');
                $this->notice($session->seeker->user_account_id, 'Your Helper reconnected', '/session/chat');
            }
        });
    }

    public function detect(): void
    {
        SessionReconnection::whereIn('status', ['interrupted', 'waiting', 'requested', 'offered'])->eachById(function ($row) {
            DB::transaction(function () use ($row) {
                $session = Session::lockForUpdate()->findOrFail($row->session_id);
                $incident = SessionReconnection::lockForUpdate()->findOrFail($row->id);
                if (! in_array($incident->status, ['interrupted', 'waiting', 'requested', 'offered'])) {
                    return;
                }if (! $session->isActive() || app(SessionDurationService::class)->expire($session)) {
                    $incident->update(['status' => 'closed', 'resolved_at' => now()]);

                    return;
                }if ($incident->status === 'offered' && $incident->offered_at?->lte(now()->subMinutes(2))) {
                    $previousHelperId = $incident->offered_helper_id;
                    $incident->update(['status' => 'requested', 'offered_helper_id' => null]);
                    SupportAudit::record('replacement_offer_expired', $session, ['helper_id'=>$previousHelperId]);
                }
                // A requested replacement keeps looking every minute, so a Helper who becomes available is offered it.
                if ($incident->status === 'requested') {
                    $this->seekReplacement($session, $incident);
                }
                $minutes = $this->absentMinutes($session, $incident);
                foreach ([10, 15] as $threshold) {
                    if ($minutes < $threshold || \App\Models\AuditLog::where('target_type', $incident->getTable())
                        ->where('target_id', $incident->id)->where('action', 'connection_follow_up_'.$threshold)->exists()) continue;
                    if ($threshold === 10) {
                        $this->notice($session->seeker?->user_account_id, 'Helper disconnected for '.$minutes.' minutes', '/session/chat');
                    } else {
                        $this->staff($session, 'Helper disconnected for '.$minutes.' minutes — follow-up needed');
                    }
                    SupportAudit::record('connection_follow_up_'.$threshold, $incident, ['elapsed_minutes'=>$minutes]);
                }
            });
        });
        $this->detectSeekerAbsence();
        Session::where('session_status', 'active')->whereRaw('COALESCE(helper_heartbeat_at, start_time) <= ?', [now()->subSeconds(self::HEARTBEAT_STALE_SECONDS)])->eachById(function ($row) {
            DB::transaction(function () use ($row) {
                $session = Session::lockForUpdate()->findOrFail($row->id);
                if (! $session->isActive() || !$session->start_time || Carbon::parse($session->helper_heartbeat_at ?? $session->start_time)->gt(now()->subSeconds(self::HEARTBEAT_STALE_SECONDS))) {
                    return;
                }if (app(SessionDurationService::class)->expire($session)) {
                    return;
                }$incident = $this->current($session);
                if ($incident && in_array($incident->status, ['interrupted', 'waiting', 'requested', 'offered'])) {
                    return;
                }$incident = SessionReconnection::create(['session_id' => $session->id, 'original_helper_id' => $session->helper_id, 'detected_at' => now()]);
                SupportAudit::record('helper_connection_interrupted', $session);
                $this->emergencyAdviser($session, 'Helper connection interrupted');
                $this->notice($session->seeker->user_account_id, 'Your Helper is reconnecting', '/session/chat');
            });
        });
    }

    /** Seekers who left: tell the Helper at ten minutes, end at twenty (emergencies go to the Adviser instead). */
    private function detectSeekerAbsence(): void
    {
        Session::where('session_status', Session::STATUS_ACTIVE)->whereNotNull('seeker_heartbeat_at')
            ->where('seeker_heartbeat_at', '<=', now()->subMinutes(self::SEEKER_END_MINUTES))->eachById(function ($session) {
                $since = $session->seeker_heartbeat_at->getTimestamp();
                if ($this->emergency($session)) {
                    $adviser = $session->supportEmergencyAlert?->adviser ?? $session->emergencyAlerts()->latest('id')->first()?->adviser ?? $session->helper?->adviser;
                    $this->once($adviser?->user_account_id, 'seeker-away:'.$session->id.':'.$since, 'Seeker disconnected during an emergency session',
                        'The Seeker in session '.$session->reference_number.' has been away for '.self::SEEKER_END_MINUTES.' minutes. The session stays open; follow the emergency plan.', '/adviser/emergencies');
                    $this->once($session->helper?->user_account_id, 'seeker-away:'.$session->id.':'.$since, 'The Seeker has been away for '.self::SEEKER_END_MINUTES.' minutes',
                        'Keep the session open. The responsible Adviser has been told.', '/helper/chat');

                    return;
                }
                if ($session->seeker_heartbeat_at->lte(now()->subMinutes(self::SEEKER_AUTO_CLOSE_MINUTES))) {
                    $this->endForSeekerAbsence($session, true);

                    return;
                }
                $this->once($session->helper?->user_account_id, 'seeker-away:'.$session->id.':'.$since, 'The Seeker has been away for '.self::SEEKER_END_MINUTES.' minutes',
                    'You can end the session from the chat. It ends on its own after '.self::SEEKER_AUTO_CLOSE_MINUTES.' minutes away.', '/helper/chat');
            });
    }

    /** One notification per user and event key. */
    private function once(?int $userId, string $key, string $title, string $message, string $link): void
    {
        if ($userId) {
            Notification::withoutGlobalScopes()->firstOrCreate(['user_account_id' => $userId, 'popup_event_key' => $key],
                ['title' => $title, 'message' => $message, 'notification_type' => 'session', 'link' => $link]);
        }
    }

    public function choose(Session $session, string $decision): void
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'seeker' && Auth::user()->helpSeeker?->id === $session->seeker_id, 403);
        DB::transaction(function () use ($session, $decision) {
            $session = Session::lockForUpdate()->findOrFail($session->id);
            $incident = $this->current($session);
            if (! $session->isActive() || ! $incident || ! in_array($incident->status, ['interrupted', 'waiting', 'requested', 'offered']) || $incident->detected_at->gt(now()->subMinutes(2))) {
                throw ValidationException::withMessages(['connection' => 'Please allow the reconnection window to finish.']);
            }if (($decision === 'replace' && in_array($incident->status, ['requested', 'offered'])) || ($decision === 'wait' && $incident->status === 'waiting')) {
                return;
            }
            if ($incident->status === 'offered' && $incident->offered_helper_id) {
                $this->notice(Helper::find($incident->offered_helper_id)?->user_account_id, 'Replacement offer withdrawn: the Seeker chose to wait', '/helper/reconnections');
            }
            $incident->update(['status' => $decision === 'replace' ? 'requested' : 'waiting', 'offered_helper_id' => null, 'requested_at' => $decision === 'replace' ? now() : null]);
            SupportAudit::record('seeker_reconnection_choice', $session, ['decision' => $decision]);
            if ($decision === 'replace') {
                // Staff hear about every request, even when automatic matching finds someone at once.
                if (! $this->blockedByEmergency($session)) {
                    foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $id) {
                        $this->once($id, 'replacement-requested:'.$incident->id.':'.$incident->requested_at?->getTimestamp(), 'A Seeker asked for another Helper',
                            'Their Helper disconnected. An offer goes out automatically; you can also invite a Helper yourself.', '/moderator/reconnections');
                    }
                    $this->emergencyAdviser($session, 'the Seeker asked for another Helper');
                }
                $this->seekReplacement($session, $incident);
            }
        });
    }

    public function offer(SessionReconnection $incident): void
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'moderator', 403);
        DB::transaction(function () use ($incident) {
            $session = Session::lockForUpdate()->findOrFail($incident->session_id);
            $incident = SessionReconnection::lockForUpdate()->findOrFail($incident->id);
            if (! $session->isActive() || $incident->status !== 'requested' || app(SessionDurationService::class)->expire($session)) {
                throw ValidationException::withMessages(['connection' => 'This request is no longer awaiting replacement.']);
            }if ($this->blockedByEmergency($session)) {
                throw ValidationException::withMessages(['connection' => 'An emergency is active. Coordinate with the responsible Adviser instead of ordinary replacement matching.']);
            }
            if (! $this->offerNext($session, $incident, false)) {
                throw ValidationException::withMessages(['connection' => 'No eligible Helper is available. The Seeker remains in the current session. Try again when availability changes.']);
            }
        });
    }

    /** True when the chat is an emergency without an open emergency case, so no other Helper may join yet. */
    public function replacementBlocked(Session $session): bool
    {
        return $this->blockedByEmergency($session);
    }

    /** Helpers a Moderator may invite: eligible now, qualified for the risk level, not the original Helper, and not one who declined. */
    public function inviteCandidates(Session $session)
    {
        if ($this->blockedByEmergency($session)) {
            return collect();
        }

        return app(HelperMatchingService::class)->rankedCandidates($session, $this->declinedHelperIds($session));
    }

    /** A Moderator offers the chat to a Helper they chose from the eligible list. */
    public function invite(SessionReconnection $incident, int $helperId): Helper
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'moderator', 403);

        return DB::transaction(function () use ($incident, $helperId) {
            $session = Session::lockForUpdate()->findOrFail($incident->session_id);
            $incident = SessionReconnection::lockForUpdate()->findOrFail($incident->id);
            if (! $session->isActive() || ! in_array($incident->status, ['requested', 'offered'], true) || app(SessionDurationService::class)->expire($session)) {
                throw ValidationException::withMessages(['connection' => 'This chat is no longer waiting for another Helper.']);
            }
            if ($this->blockedByEmergency($session)) {
                throw ValidationException::withMessages(['connection' => 'This chat is flagged as an emergency but has no open emergency case, so another Helper cannot join yet.']);
            }
            $helper = $this->inviteCandidates($session)->first(fn ($candidate) => (int) $candidate->id === $helperId);
            if (! $helper) {
                throw ValidationException::withMessages(['connection' => 'That Helper cannot take this chat right now. Choose someone from the list.']);
            }
            $previous = $incident->status === 'offered' ? $incident->offered_helper_id : null;
            if ($previous && $previous !== $helper->id) {
                $this->notice(Helper::find($previous)?->user_account_id, 'Replacement offer withdrawn: a Moderator invited another Helper', '/helper/reconnections');
                SupportAudit::record('replacement_offer_withdrawn', $session, ['helper_id' => $previous]);
            }
            $incident->update(['status' => 'offered', 'offered_helper_id' => $helper->id, 'offered_at' => now()]);
            $this->notice($helper->user_account_id, 'Replacement session offer', '/helper/reconnections');
            SupportAudit::record('replacement_helper_invited', $session, ['helper_id' => $helper->id, 'replaces_offer_to' => $previous]);
            $this->emergencyAdviser($session, 'a Moderator invited a replacement Helper');

            return $helper;
        });
    }

    private function declinedHelperIds(Session $session): array
    {
        return \App\Models\AuditLog::where('target_type', $session->getTable())->where('target_id', $session->id)
            ->whereIn('action', ['replacement_offer_declined', 'replacement_offer_expired'])->get()->map(fn ($row) => (int) ($row->metadata['helper_id'] ?? 0))->all();
    }

    private function blockedByEmergency(Session $session): bool
    {
        return ($session->requires_immediate_action || $session->risk_level === 'emergency') && ! $session->permitsEmergencySupport() && ! $session->permitsParallelScreeningSupport();
    }

    /** Offer the session to the best eligible Helper who has not already declined or let an offer for it lapse. */
    private function offerNext(Session $session, SessionReconnection $incident, bool $automatic): ?Helper
    {
        $excluded = $this->declinedHelperIds($session);
        $helper = app(HelperMatchingService::class)->findBestMatch($session->seeker, $session->matchingRiskLevel(), $session->concern_category, $session->preferred_language, $session->helper_id, $excluded);
        if (! $helper) {
            return null;
        }
        $incident->update(['status' => 'offered', 'offered_helper_id' => $helper->id, 'offered_at' => now()]);
        $this->notice($helper->user_account_id, 'Replacement session offer', '/helper/reconnections');
        SupportAudit::record('replacement_helper_offered', $session, ['helper_id' => $helper->id, 'automatic' => $automatic]);

        return $helper;
    }

    /**
     * The Seeker asked for another Helper: offer it automatically, one Helper at a time. Moderators are only
     * involved when nobody eligible is available, or when an emergency needs the responsible Adviser.
     */
    private function seekReplacement(Session $session, SessionReconnection $incident): void
    {
        if ($this->blockedByEmergency($session)) {
            foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $id) {
                $this->once($id, 'replacement-emergency:'.$incident->id, 'Seeker in an emergency session asked for another Helper',
                    'Coordinate with the responsible Adviser. Ordinary replacement matching is paused for emergencies.', '/moderator/reconnections');
            }
            $this->emergencyAdviser($session, 'the Seeker asked for another Helper');

            return;
        }
        if (! $this->offerNext($session, $incident, true)) {
            foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $id) {
                $this->once($id, 'no-replacement:'.$incident->id, 'No replacement Helper available',
                    'A Seeker asked for another Helper and nobody eligible is available yet. Matching keeps trying every minute.', '/moderator/reconnections');
            }
        }
    }

    public function accept(SessionReconnection $incident, bool $accept): void
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'helper' && Auth::user()->helper?->id === $incident->offered_helper_id, 403);
        DB::transaction(function () use ($incident, $accept) {
            $helper = Helper::lockForUpdate()->findOrFail(Auth::user()->helper->id);
            $session = Session::lockForUpdate()->findOrFail($incident->session_id);
            $incident = SessionReconnection::lockForUpdate()->findOrFail($incident->id);
            if ($incident->offered_at?->lte(now()->subMinutes(2)) || $incident->status !== 'offered' || $incident->offered_helper_id !== $helper->id || ! $session->isActive() || app(SessionDurationService::class)->expire($session)) {
                throw ValidationException::withMessages(['connection' => 'This offer is no longer available.']);
            }if (! $accept) {
                $incident->update(['status' => 'requested', 'offered_helper_id' => null]);
                SupportAudit::record('replacement_offer_declined', $session, ['helper_id'=>$helper->id]);
                $this->seekReplacement($session, $incident);

                return;
            }if (! app(HelperEligibilityService::class)->allows($helper, $session) || ! $helper->canHandleRiskLevel($session->matchingRiskLevel()) || (($session->requires_immediate_action || $session->risk_level === 'emergency') && !$session->permitsEmergencySupport() && !$session->permitsParallelScreeningSupport()) || DB::table('helper_conflicts')->where('helper_id', $helper->id)->where('seeker_id', $session->seeker_id)->exists()) {
                throw ValidationException::withMessages(['connection' => 'Eligibility changed. Ask the Moderator to review this replacement.']);
            }
            $continuation = Session::create(['seeker_id' => $session->seeker_id, 'helper_id' => $helper->id, 'concern_id' => $session->concern_id, 'concern_category' => $session->concern_category, 'risk_level' => $session->risk_level, 'session_type' => $session->session_type, 'preferred_language' => $session->preferred_language, 'voice_recording_consent' => $session->voice_recording_consent, 'peer_support_approved_at' => $session->peer_support_approved_at, 'requires_closer_monitoring' => $session->requires_closer_monitoring, 'session_status' => 'active', 'start_time' => $session->start_time, 'helper_accepted_at' => now(), 'created_date' => now(), 'submitted_at' => $session->submitted_at, 'review_adviser_id' => $helper->adviser_id]);
            if ($session->permitsEmergencySupport()) {
                $alert = $session->supportEmergencyAlert ?? $session->emergencyAlerts()->whereNotIn('status', ['resolved','closed'])->latest('id')->firstOrFail();
                $continuation->forceFill([
                    'support_emergency_alert_id'=>$alert->id,
                    'review_adviser_id'=>$alert->adviser_id ?? $session->review_adviser_id,
                    'requires_immediate_action'=>true, 'requires_adviser_review'=>true,
                    'escalation_required'=>true,
                ])->save();
                SupportAudit::record('emergency_support_continued', $alert, ['original_session_id'=>$session->id,'continuation_id'=>$continuation->id]);
            }
            $continuation->forceFill(['helper_heartbeat_at' => now(), 'seeker_heartbeat_at' => $session->seeker_heartbeat_at])->save();
            // The Seeker's voice agreements were given for this conversation, so they carry over; the new Helper
            // still agrees to the recording themselves before their first call.
            \App\Models\ConsentRecord::where('session_id', $session->id)->whereIn('purpose', ['voice_participation', 'voice_recording'])->orderBy('id')->get()
                ->each(fn ($consent) => $consent->replicate()->fill(['session_id' => $continuation->id])->save());
            $session->forceFill(['session_status' => 'completed', 'completion_status' => 'completed', 'end_time' => now(), 'completion_reason' => 'connection_handoff'])->save();
            $incident->update(['status' => 'transferred', 'continuation_id' => $continuation->id, 'resolved_at' => now()]);
            $session->helper?->syncSessionCounters();
            $helper->syncSessionCounters();
            SupportAudit::record('connection_handoff_completed', $session, ['continuation_id' => $continuation->id, 'previous_helper_id' => $session->helper_id, 'helper_id' => $helper->id]);
            $this->notice($session->seeker->user_account_id,'A replacement Helper is ready','/session/chat');
            $this->notice($session->helper?->user_account_id,'Your session was handed over','/helper/cases');
            $this->emergencyAdviser($session,'Helper handoff completed');
        });
    }
}
