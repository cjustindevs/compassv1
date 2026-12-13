<?php

namespace App\Services;

use App\Models\{ConsentRecord, Session, User, VoiceCall, VoiceSignalPacket};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Support\Str;

class VoiceCallService
{
    public function hasConsent(Session $session): bool
    {
        $consent = ConsentRecord::where('seeker_id',$session->seeker_id)->where('session_id',$session->id)
            ->where('purpose','voice_participation')->latest('id')->first();
        // A voice call is always recorded (Privacy Notice, Appendix Q), so voice needs both agreements.
        return $consent && $consent->version === ConsentService::VERSION && $consent->consent_given
            && !$consent->withdrawn && $consent->decision === 'accepted' && app(VoiceRecordingService::class)->seekerConsented($session);
    }
    public function authorize(User $user, Session $session): void
    {
        Gate::forUser($user)->authorize('participate', $session);
        abort_unless($session->helper_accepted_at && $session->isActive() && $session->start_time, 409, 'Only an accepted, active session can use voice.');
        app(SessionDurationService::class)->expire($session);
        abort_if($session->isCompleted(), 409, 'This session has ended.');
        abort_unless(in_array($session->session_type, ['voice','chat'], true), 409, 'Voice is unavailable for this session.');
        abort_unless($session->seeker?->user?->is_active && $session->helper?->user?->is_active, 409, 'The other participant is unavailable.');
        abort_unless(app(ConsentService::class)->isFull($session->seeker), 409, 'Current support consent is required.');
        $consent = ConsentRecord::where('seeker_id',$session->seeker_id)->where('session_id',$session->id)
            ->where('purpose','voice_participation')->latest('id')->first();
        abort_unless($consent && $consent->version === ConsentService::VERSION && $consent->consent_given && !$consent->withdrawn && $consent->decision === 'accepted', 409, 'Voice participation consent is required.');
        abort_unless(app(VoiceRecordingService::class)->seekerConsented($session), 409, 'Voice calls are recorded, so recording consent is required.');
    }

    /** The Helper agrees to the recording once per session, before their first call. */
    private function requireHelperAgreement(User $user, Session $session): void
    {
        abort_if($user->role === 'helper' && !app(VoiceRecordingService::class)->helperConsented($session), 409, 'Agree that this call is recorded before you call.');
    }

    public function stale(VoiceCall $call): bool
    {
        if (!in_array($call->status, VoiceCall::OPEN, true)) return false;
        if ($call->status === 'ringing') return $call->created_at->lte(now()->subSeconds(config('voice.ring_seconds')));
        if (!$call->connected_at && $call->accepted_at?->lte(now()->subSeconds(config('voice.connection_seconds')))) return true;
        return ($call->caller_seen_at && $call->caller_seen_at->lte(now()->subSeconds(config('voice.heartbeat_seconds'))))
            || ($call->callee_seen_at && $call->callee_seen_at->lte(now()->subSeconds(config('voice.heartbeat_seconds'))));
    }

    private function finish(VoiceCall $call, string $status, string $reason): VoiceCall
    {
        if (in_array($call->status, VoiceCall::OPEN, true)) {
            $call->update(['status'=>$status, 'end_reason'=>$reason, 'ended_at'=>now()]);
            VoiceSignalPacket::where('call_id', $call->id)->delete();
            app(VoiceSupervisionService::class)->endForCall($call->id);
            app(VoiceRecordingService::class)->finishCall($call->id);
            SupportAudit::record('voice_call_'.$status, Session::findOrFail($call->session_id), ['call_id'=>$call->id,'reason'=>$reason]);
        }
        return $call;
    }

    /** A ring nobody answered is a missed call; a call that stalled after it was answered failed. */
    private function timeOut(VoiceCall $call): VoiceCall
    {
        return $call->status === 'ringing' ? $this->finish($call,'missed','no_answer') : $this->finish($call,'failed','connection_timeout');
    }

    /**
     * Close calls whose participants stopped reporting in (both closed the page, or lost their connection),
     * so they do not stay "connected" and their recordings are finalized. Runs every minute.
     */
    public function sweepStale(): int
    {
        $closed = 0;
        foreach (VoiceCall::whereIn('status', VoiceCall::OPEN)->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$closed) {
                $call = VoiceCall::lockForUpdate()->find($id);
                if (! $call || ! in_array($call->status, VoiceCall::OPEN, true)) {
                    return;
                }
                $session = Session::whereKey($call->session_id)->lockForUpdate()->first();
                if (! $session?->isActive()) {
                    $this->finish($call, 'ended', 'session_unavailable');
                    $closed++;
                } elseif ($this->stale($call)) {
                    $this->timeOut($call);
                    $closed++;
                }
            });
        }

        return $closed;
    }

    public function closeForSession(Session $session): void
    {
        foreach (VoiceCall::where('session_id',$session->id)->whereIn('status',VoiceCall::OPEN)->get() as $call) {
            $this->finish($call,'ended','session_changed');
        }
    }

    public function state(User $user, Session $session, ?string $activeCall = null): array
    {
        Gate::forUser($user)->authorize('participate', $session);
        app(SessionDurationService::class)->expire($session);
        if ($user->role === 'helper' && $session->isActive() && (int)$session->helper_id === (int)$user->helper?->id) {
            app(SessionReconnectionService::class)->heartbeat($session);
        }
        return DB::transaction(function () use ($user, $session, $activeCall) {
            Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $call = VoiceCall::where('session_id',$session->id)->latest('created_at')->latest('id')->first();
            $allowed = true;
            try { $this->authorize($user, $session->fresh()); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $allowed = false; }
            if ($call && in_array($call->status,VoiceCall::OPEN,true)) {
                if (!$allowed || !config('voice.enabled')) $this->finish($call,'ended','session_unavailable');
                elseif ($this->stale($call)) $this->timeOut($call);
                elseif ($activeCall === $call->id) $call->update([$call->caller_user_id === $user->id ? 'caller_seen_at' : 'callee_seen_at'=>now()]);
            }
            return ['available'=>$allowed && app(VoiceConfiguration::class)->ready(),
                'voice_consent_required'=>!$this->hasConsent($session),
                'voice_requested'=>\App\Models\AuditLog::where('target_type',$session->getTable())->where('target_id',$session->id)->where('action','voice_consent_requested')->exists(),
                'session'=>app(SessionDurationService::class)->state($session->fresh()),
                'recording'=>$this->recordingState($user, $session->fresh()),
                'call'=>$call ? $this->present($call,$user) : null,
                // Advisers listening live (receive-only). Each participant sends them a copy of their own audio,
                // and sees a notice while the list is not empty.
                'listeners'=>$call && $allowed && in_array($call->fresh()->status, VoiceCall::OPEN, true) ? app(VoiceSupervisionService::class)->listenersFor($call->fresh()) : []];
        });
    }

    public function start(User $user, Session $session): VoiceCall
    {
        $this->authorize($user,$session);
        abort_unless(app(VoiceConfiguration::class)->ready(),503,'Voice is unavailable. You can continue using text chat.');
        return DB::transaction(function () use ($user,$session) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $this->authorize($user,$session);
            $this->requireHelperAgreement($user,$session);
            $open = VoiceCall::where('session_id',$session->id)->whereIn('status',VoiceCall::OPEN)->first();
            if ($open && $this->stale($open)) { $this->timeOut($open); $open=null; }
            abort_if($open !== null,409,'A call is already in progress.');
            $peerId = $user->role === 'helper' ? $session->seeker->user_account_id : $session->helper->user_account_id;
            $call = VoiceCall::create(['id'=>(string)Str::orderedUuid(),'session_id'=>$session->id,'caller_user_id'=>$user->id,'callee_user_id'=>$peerId,
                'status'=>'ringing','caller_seen_at'=>now(),'callee_seen_at'=>now()]);
            SupportAudit::record('voice_call_requested',$session,['call_id'=>$call->id]);
            return $call;
        });
    }

    public function action(User $user, Session $session, string $id, string $action): VoiceCall
    {
        Gate::forUser($user)->authorize('participate',$session);
        return DB::transaction(function () use ($user,$session,$id,$action) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $call = VoiceCall::where('session_id',$session->id)->whereKey($id)->firstOrFail();
            abort_unless(in_array($user->id,[$call->caller_user_id,$call->callee_user_id],true),403);
            if ($action === 'leave') return $this->finish($call,'ended','participant_left');
            if ($action === 'fail') return $this->finish($call,'failed','connection_failed');
            if ($this->stale($call)) $this->timeOut($call);
            $this->authorize($user,$session);
            abort_unless(config('voice.enabled'),503,'Voice is unavailable.');
            if ($action === 'decline') {
                abort_unless($user->id === $call->callee_user_id && $call->status === 'ringing',409);
                return $this->finish($call,'declined','participant_declined');
            }
            if ($action === 'accept') {
                abort_unless($user->id === $call->callee_user_id && $call->status === 'ringing',409);
                $this->requireHelperAgreement($user,$session);
                $call->update(['status'=>'connecting','accepted_at'=>now(),'caller_seen_at'=>now(),'callee_seen_at'=>now()]);
            } elseif ($action === 'connected') {
                abort_unless(in_array($call->status,['connecting','connected'],true),409);
                $call->update([$user->id === $call->caller_user_id ? 'caller_connected_at' : 'callee_connected_at'=>now()]);
                if ($call->caller_connected_at && $call->callee_connected_at) $call->update(['status'=>'connected','connected_at'=>$call->connected_at ?? now()]);
            }
            return $call;
        });
    }

    /**
     * Recording state for the call panel: every voice call is recorded; the Helper's browser does the
     * recording, once the Helper has agreed for this session.
     *
     * @return array{required:bool,agreement_required:bool,record:bool}
     */
    private function recordingState(User $user, Session $session): array
    {
        $recordings = app(VoiceRecordingService::class);
        $helper = $user->role === 'helper' && (int) $session->helper?->user_account_id === (int) $user->id;

        return ['required'=>true, 'agreement_required'=>$helper && !$recordings->helperConsented($session),
            'record'=>$helper && $recordings->helperConsented($session) && $recordings->seekerConsented($session)];
    }

    /**
     * Finished calls of a session as chat records ("Missed call", "Call declined", ...), oldest first,
     * worded for the person viewing them.
     *
     * @return list<array{id:string,kind:string,label:string,duration:?int,at:string,is_caller:bool}>
     */
    public function history(Session $session, User $user, int $limit = 50): array
    {
        return VoiceCall::where('session_id', $session->id)->whereNotIn('status', VoiceCall::OPEN)
            ->latest('created_at')->latest('id')->limit($limit)->get()->reverse()->values()
            ->map(fn (VoiceCall $call) => $this->record($call, $user))->all();
    }

    /** @return array{id:string,kind:string,label:string,duration:?int,at:string,is_caller:bool} */
    public function record(VoiceCall $call, User $user): array
    {
        $caller = $user->id === $call->caller_user_id;
        [$kind, $label] = match (true) {
            // The audio was connected, then the connection was lost.
            $call->connected_at !== null && $call->status === 'failed' => ['dropped', 'Call dropped'],
            $call->connected_at !== null => ['ended', 'Voice call'],
            $call->status === 'missed' => $caller ? ['no_answer', 'No answer'] : ['missed', 'Missed call'],
            $call->status === 'declined' => [$caller ? 'declined' : 'declined_by_you', $caller ? 'Call declined' : 'You declined a call'],
            $call->status === 'failed' => ['failed', 'Call failed'],
            // Hung up before it was answered: the caller cancelled it, the other person missed it.
            $call->end_reason === 'participant_left' => $caller ? ['cancelled', 'Cancelled call'] : ['missed', 'Missed call'],
            default => ['ended', 'Call ended'],
        };

        return ['id' => 'call-'.$call->id, 'kind' => $kind, 'label' => $label,
            'duration' => $call->connected_at && $call->ended_at ? (int) abs($call->ended_at->diffInSeconds($call->connected_at)) : null,
            'at' => ($call->ended_at ?? $call->updated_at ?? $call->created_at)->toIso8601String(), 'is_caller' => $caller];
    }

    public function present(VoiceCall $call, User $user): array
    {
        return ['id'=>$call->id,'status'=>$call->status,'is_caller'=>$user->id === $call->caller_user_id,
            'created_at'=>$call->created_at->toIso8601String(),'connected_at'=>$call->connected_at?->toIso8601String(), 'end_reason'=>$call->end_reason,
            'record'=>in_array($call->status, VoiceCall::OPEN, true) ? null : $this->record($call, $user)];
    }
}
