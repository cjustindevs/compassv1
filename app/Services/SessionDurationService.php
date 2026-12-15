<?php

namespace App\Services;

use App\Events\SessionEnded;
use App\Models\Session;
use App\Traits\BroadcastsSafely;
use Illuminate\Support\Facades\DB;

class SessionDurationService
{
    use BroadcastsSafely;

    /** Both participants are warned once when this much time is left. */
    public const ENDING_SOON_SECONDS = 900;

    public const MAX_MINUTES = 90;

    public function state(Session $session): array
    {
        // An open emergency case pauses the time limit, so the chat is not cut off mid-crisis.
        $emergencyHold = $session->isActive() && $session->hasOpenEmergencyCase();
        $timedOut = ! $emergencyHold && $session->isActive() && $session->start_time && now()->gte($session->start_time->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes()));
        $deadline = $session->start_time?->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes());

        return [
            'session_id' => $session->id,
            'status' => $timedOut ? 'completed' : $session->session_status,
            'ended' => $session->isCompleted() || $timedOut,
            'requires_completion' => (bool) $timedOut,
            'remaining_seconds' => $session->isCompleted() ? 0 : ($deadline ? max(0, now()->diffInSeconds($deadline, false)) : null),
            'emergency_hold' => $emergencyHold,
            'helper_can_end' => ! ($session->isActive() && $session->awaitingEmergencyAcknowledgement()),
            'limit_seconds' => \App\Support\ProgramRules::sessionMinutes() * 60,
            'message' => $session->completion_reason === 'seeker_disconnected' ? 'This session ended because the Seeker was away.' : ($session->auto_completed ? 'The '.\App\Support\ProgramRules::sessionMinutes().'-minute session limit has been reached.' : 'This session has ended.'),
            'warning' => ! $emergencyHold && $session->start_time && now()->gte($session->start_time->copy()->addMinutes(max(1, \App\Support\ProgramRules::sessionMinutes() - 5))),
            'seeker_redirect' => $session->completion_reason === 'connection_handoff' ? '/session/chat'
                : (in_array($session->session_status, ['cancelled', 'no_show'], true) ? '/seeker/requests' : '/session/evaluation?session_id='.$session->id),
            'helper_redirect' => '/helper/session/'.$session->id.'/notes',
        ];
    }

    public function complete(Session $session): bool
    {
        \Illuminate\Support\Facades\Gate::authorize('participate',$session);
        return DB::transaction(function () use ($session) {
            $locked=Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->isCompleted()) return false;
            abort_unless($locked->isActive() && $locked->helper_accepted_at && $locked->start_time,409,'Only an accepted active session can be completed.');
            if ($this->expire($locked)) { $session->refresh(); return false; }
            $locked->update(['session_status'=>'completed','completion_status'=>'completed','completion_reason'=>'participant_ended','end_time'=>now(),
                'duration'=>min(\App\Support\ProgramRules::sessionMinutes(),max(1,(int)$locked->start_time->diffInMinutes(now())))]);
            $locked->queue?->update(['completed_at'=>now()]);
            SupportAudit::record('session_completed',$locked);
            $this->notifyDocumentationCompletion($locked);
            if ($helper=$locked->helper) { $helper->syncSessionCounters(); if (!$helper->activeSessions()->exists()) app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper); }
            $session->refresh(); return true;
        });
    }

    public function expire(Session $session): bool
    {
        if (! $session->isActive() || ! $session->start_time || now()->lt($session->start_time->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes()))) {
            return false;
        }
        // Emergency chats are never closed by the time limit while their case is open.
        if ($session->hasOpenEmergencyCase()) {
            return false;
        }

        $expired = DB::transaction(function () use ($session) {
            $locked = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isActive() || ! $locked->start_time || now()->lt($locked->start_time->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes())) || $locked->hasOpenEmergencyCase()) {
                return false;
            }
            $locked->update([
                'session_status' => Session::STATUS_COMPLETED,
                'completion_status' => 'completed',
                'end_time' => $locked->start_time->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes()),
                'duration' => \App\Support\ProgramRules::sessionMinutes(), 'completion_reason'=>'duration_limit', 'auto_completed' => true, 'auto_completed_at' => now(),
            ]);
            \App\Models\AuditLog::create([
                'user_account_id' => auth()->id(),
                'action' => 'session_duration_limit_exceeded',
                'module' => auth()->user()?->role === 'helper' ? 'helper' : 'session',
                'description' => 'Session #'.$locked->id.' automatically closed at the '.\App\Support\ProgramRules::sessionMinutes().'-minute limit. Recorded duration capped at '.\App\Support\ProgramRules::sessionMinutes().' minutes.',
            ]);
            $locked->queue?->update(['completed_at'=>now()]);
            SupportAudit::record('session_completed',$locked,['reason'=>'duration_limit']);
            $this->notifyDocumentationCompletion($locked);
            if ($helper = $locked->helper) {
                $helper->syncSessionCounters();
                if ($helper->status === 'busy' && $helper->activeSessions()->doesntExist()) {
                    app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($helper);
                }
            }
            return true;
        });

        $session->refresh();
        if ($expired) {
            $this->broadcastSafely(new SessionEnded($session, 'system'));
        }
        return $expired;
    }
    public function announceEnded(Session $session, string $endedBy): void
    {
        $this->broadcastSafely(new SessionEnded($session, $endedBy));
    }

    public function notifyDocumentationCompletion(Session $session): void
    {
        if (!$session->helper?->user_account_id) return;
        // Called while the session row is locked: repeated completion/expiry is idempotent.
        \App\Models\Notification::withoutGlobalScope('unarchived')->firstOrCreate([
            'user_account_id'=>$session->helper->user_account_id,
            'title'=>'Session completed', 'notification_type'=>'reminder',
            'link'=>'/helper/session/'.$session->id.'/notes',
        ], ['message'=>'Complete the summary and reflection for '.$session->reference_number.'.']);
    }
}
