<?php

namespace App\Services;

use App\Models\{ConsentRecord, Session, User, VoiceCall, VoiceListen};
use Illuminate\Support\Facades\DB;

/**
 * Live voice supervision: the Adviser who supervises a session's Helper, or a COMPASS Moderator, may listen,
 * receive-only, to a connected call when the Seeker agreed to supervision for that session. A Moderator may listen
 * only when the Seeker agreed under the wording that names Moderators (SCOPE); earlier agreements covered the Adviser only. The Adviser's browser
 * never asks for a microphone, listening adds no recording of its own, every listen is audited, and the Seeker and
 * Helper see a notice while an Adviser is listening.
 */
class VoiceSupervisionService
{
    public const PURPOSES = AdviserTranscriptAccess::PURPOSES;

    /** What the Seeker agrees to (stored as the consent scope). Moderators were added on 2026-12-14. */
    public const SCOPE = 'Supervising Adviser or a COMPASS Moderator may listen live.';

    public function hasConsent(Session $session, bool $moderator = false): bool
    {
        $consent = ConsentRecord::where('seeker_id', $session->seeker_id)->where('session_id', $session->id)
            ->where('purpose', 'voice_supervision')->latest('id')->first();

        return $consent && $consent->version === ConsentService::VERSION && $consent->consent_given
            && ! $consent->withdrawn && $consent->decision === 'accepted'
            && (! $moderator || $consent->scope === self::SCOPE);
    }

    /** Whether this user may watch the session at all: its Helper's Adviser, or any active Moderator. */
    public function canSupervise(User $user, Session $session): bool
    {
        if (! $user->is_active) return false;
        if ($user->role === 'moderator') return true;

        return $user->role === 'adviser' && $user->adviser && (int) $session->helper?->adviser_id === (int) $user->adviser->id;
    }

    /** The open, answered call of a session, if any. */
    public function listenableCall(Session $session): ?VoiceCall
    {
        $call = VoiceCall::where('session_id', $session->id)->whereIn('status', ['connecting', 'connected'])->latest('created_at')->first();

        return $call && ! app(VoiceCallService::class)->stale($call) ? $call : null;
    }

    /** Why this Adviser or Moderator cannot listen right now, or null when they can. */
    public function blocker(User $user, Session $session): ?string
    {
        if (! $this->canSupervise($user, $session)) return 'Only the Adviser who supervises this Helper, or a Moderator, can listen.';
        if (! $session->isActive()) return 'This session is no longer active.';
        if (! app(VoiceConfiguration::class)->ready()) return 'Voice is unavailable right now.';
        if (! $this->listenableCall($session)) return 'There is no connected call to listen to.';
        if (! $this->hasConsent($session)) return 'The Seeker has not agreed to live supervision for this session, so this call cannot be listened to.';
        if ($user->role === 'moderator' && ! $this->hasConsent($session, true)) return 'The Seeker agreed only to their supervising Adviser listening to this call, so a Moderator cannot listen.';

        return null;
    }

    public function start(User $user, Session $session, string $purpose, string $reason): VoiceListen
    {
        abort_unless(in_array($purpose, self::PURPOSES, true), 422, 'Select one of the listed purposes.');
        abort_unless(mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 500, 422, 'Explain your reason in 10 to 500 characters.');

        return DB::transaction(function () use ($user, $session, $purpose, $reason) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_if($blocker = $this->blocker($user, $session), 409, $blocker);
            $call = $this->listenableCall($session);
            VoiceListen::where('call_id', $call->id)->where('adviser_user_id', $user->id)->active()->update(['ended_at' => now()]);
            $listen = VoiceListen::create(['call_id' => $call->id, 'session_id' => $session->id, 'adviser_user_id' => $user->id,
                'purpose' => $purpose, 'reason' => trim($reason), 'started_at' => now()]);
            SupportAudit::record($user->role.'_voice_listen_started', $session, ['listen_id' => $listen->id, 'call_id' => $call->id, 'purpose' => $purpose]);

            return $listen;
        });
    }

    public function stop(VoiceListen $listen, string $reason = 'adviser_stopped'): void
    {
        if ($listen->ended_at) return;
        $listen->update(['ended_at' => now()]);
        SupportAudit::record('adviser_voice_listen_ended', Session::findOrFail($listen->session_id), ['listen_id' => $listen->id, 'reason' => $reason]);
    }

    /** End every listen on a call (the call ended or failed). */
    public function endForCall(string $callId): void
    {
        foreach (VoiceListen::where('call_id', $callId)->active()->get() as $listen) $this->stop($listen, 'call_ended');
    }

    /** Listeners the call participants must connect to: only while the call is answered. */
    public function listenersFor(VoiceCall $call): array
    {
        if (! in_array($call->status, ['connecting', 'connected'], true)) return [];

        // The role lets the participants' notice say who is listening (an Adviser or a Moderator).
        return VoiceListen::where('voice_listens.call_id', $call->id)->active()->join('users', 'users.id', '=', 'voice_listens.adviser_user_id')
            ->orderBy('voice_listens.id')->get(['voice_listens.id', 'users.role'])
            ->map(fn ($row) => ['id' => (int) $row->id, 'role' => $row->role === 'moderator' ? 'moderator' : 'adviser'])->all();
    }
}
