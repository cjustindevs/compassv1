<?php

namespace App\Services;

use App\Models\{Session, VoiceRecording};

/**
 * Supervising Advisers open a completed session's call recordings with a stated purpose and reason
 * (Privacy Notice, Appendix Q; supervision policy). Access lasts ten minutes and is written to the
 * audit log, the same way transcript access works.
 */
class AdviserRecordingAccess
{
    public const MINUTES = 10;

    public function eligible(Session $session): bool
    {
        $actor = auth()->user();

        return (bool) $actor && $actor->is_active && $actor->role === 'adviser' && $actor->adviser
            && (int) $session->helper?->adviser_id === (int) $actor->adviser->id
            && in_array($session->session_status, [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED], true)
            && VoiceRecording::where('session_id', $session->id)->available()->exists();
    }

    public function grant(Session $session, string $purpose, string $reason): void
    {
        abort_unless($this->eligible($session), 403, 'Recording access needs a completed session with recordings and current supervision of its Helper.');
        abort_unless(in_array($purpose, AdviserTranscriptAccess::PURPOSES, true) && mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 500, 422);
        request()->session()->put('adviser_recording.'.$session->id, [
            'actor_id' => auth()->id(), 'purpose' => $purpose, 'played' => [], 'expires_at' => now()->addMinutes(self::MINUTES)->timestamp,
        ]);
        SupportAudit::record('voice_recording_access_authorized', $session, ['purpose' => $purpose, 'reason' => $reason]);
    }

    public function allowed(Session $session): bool
    {
        if (! $this->eligible($session) || ! request()->hasSession()) {
            return false;
        }
        $grant = request()->session()->get('adviser_recording.'.$session->id);

        return $grant && ($grant['actor_id'] ?? null) === auth()->id() && ($grant['expires_at'] ?? 0) > now()->timestamp;
    }

    /** Log the first play of each recording under the current authorization. */
    public function notePlayed(Session $session, VoiceRecording $recording): void
    {
        $key = 'adviser_recording.'.$session->id;
        $grant = request()->session()->get($key, []);
        if (in_array($recording->id, $grant['played'] ?? [], true)) {
            return;
        }
        $grant['played'][] = $recording->id;
        request()->session()->put($key, $grant);
        SupportAudit::record('voice_recording_played', $session, ['recording_id' => $recording->id, 'purpose' => $grant['purpose'] ?? null]);
    }
}
