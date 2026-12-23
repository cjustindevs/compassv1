<?php

namespace App\Services;

use App\Models\{ConsentRecord, Session, User, VoiceCall, VoiceRecording, VoiceRecordingChunk};
use Generator;
use Illuminate\Support\Facades\{DB, Gate, Storage};
use Illuminate\Support\Str;

/**
 * Voice call recordings (Privacy Notice, Appendix Q). A voice call needs the Seeker's recording consent
 * and the Helper's agreement. The Helper's browser records both voices and uploads 10-second pieces;
 * each piece is encrypted here and stored on the recordings disk. Recordings are deleted after the
 * retention period (Admin > Data Retention). Supervising Advisers open them with a stated purpose.
 */
class VoiceRecordingService
{
    // Stored in consent_records.scope, which holds at most 100 characters (PostgreSQL enforces it).
    public const SEEKER_SCOPE = 'Voice calls recorded and encrypted for Adviser supervision and review; deleted after retention.';

    public const MIMES = ['audio/webm', 'audio/webm;codecs=opus', 'audio/ogg', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/mp4;codecs=mp4a.40.2'];

    public function __construct(private VoiceRecordingCipher $cipher)
    {
    }

    public function seekerConsented(Session $session): bool
    {
        $consent = ConsentRecord::where('seeker_id', $session->seeker_id)->where('session_id', $session->id)
            ->where('purpose', 'voice_recording')->latest('id')->first();

        return $consent && $consent->version === ConsentService::VERSION && $consent->consent_given
            && ! $consent->withdrawn && $consent->decision === 'accepted';
    }

    public function helperConsented(Session $session): bool
    {
        return $session->helper_recording_consent_at !== null;
    }

    /** The session's Helper agrees that their calls in this session are recorded. */
    public function recordHelperConsent(User $user, Session $session): void
    {
        Gate::forUser($user)->authorize('participate', $session);
        abort_unless($user->role === 'helper' && $user->is_active && (int) $session->helper?->user_account_id === (int) $user->id, 403);
        DB::transaction(function () use ($session) {
            $case = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($case->isActive(), 409, 'This session is no longer active.');
            if ($case->helper_recording_consent_at) {
                return;
            }
            $case->update(['helper_recording_consent_at' => now()]);
            SupportAudit::record('helper_recording_consent', $case);
        });
    }

    /** Start a new recording of a call (a reload or reconnection starts another one). */
    public function begin(User $user, Session $session, string $callId, string $mime): VoiceRecording
    {
        $mime = strtolower(trim($mime));
        abort_unless(in_array($mime, self::MIMES, true), 422, 'This recording format is not supported.');

        return DB::transaction(function () use ($user, $session, $callId, $mime) {
            $case = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $call = $this->recordableCall($user, $case, $callId, false);
            $segment = (int) VoiceRecording::where('call_id', $call->id)->max('segment') + 1;
            $id = (string) Str::orderedUuid();
            $recording = VoiceRecording::create(['id' => $id, 'call_id' => $call->id, 'session_id' => $case->id,
                'recorded_by_user_id' => $user->id, 'segment' => $segment, 'mime' => $mime,
                'disk' => (string) config('voice.recording.disk'), 'directory' => config('voice.recording.path').'/'.$case->id.'/'.$id,
                'status' => 'recording', 'started_at' => now(), 'expires_at' => now()->addDays(\App\Services\DataRetention::days('voice.recording.retention_days'))]);
            SupportAudit::record('voice_recording_started', $case, ['call_id' => $call->id, 'recording_id' => $id, 'segment' => $segment]);

            return $recording;
        });
    }

    /** Encrypt and store one piece. Sending the same piece twice is harmless. */
    public function storeChunk(User $user, Session $session, VoiceRecording $recording, int $seq, string $bytes): void
    {
        abort_unless((int) $recording->session_id === (int) $session->id, 404);
        abort_unless((int) $recording->recorded_by_user_id === (int) $user->id, 403);
        abort_if($recording->deleted_at !== null, 409, 'This recording was deleted.');
        abort_unless($seq >= 0 && $seq < (int) config('voice.recording.max_chunks'), 422, 'This recording is too long.');
        abort_if($bytes === '' || strlen($bytes) > (int) config('voice.recording.max_chunk_kb') * 1024, 422, 'This recording piece is empty or too large.');
        $this->recordableCall($user, $session, $recording->call_id, true);
        if (VoiceRecordingChunk::where('recording_id', $recording->id)->where('seq', $seq)->exists()) {
            return;
        }
        $stored = Storage::disk($recording->disk)->put($recording->chunkPath($seq), $this->cipher->encrypt($bytes, $recording->id.':'.$seq));
        abort_if($stored === false, 503, 'The recording could not be saved right now.');
        DB::transaction(function () use ($recording, $seq, $bytes) {
            $row = VoiceRecording::whereKey($recording->id)->lockForUpdate()->firstOrFail();
            if (VoiceRecordingChunk::where('recording_id', $row->id)->where('seq', $seq)->exists()) {
                return;
            }
            VoiceRecordingChunk::create(['recording_id' => $row->id, 'seq' => $seq, 'bytes' => strlen($bytes), 'created_at' => now()]);
            $row->update(['chunk_count' => $row->chunk_count + 1, 'bytes' => $row->bytes + strlen($bytes), 'last_chunk_at' => now()]);
        });
    }

    /** The Helper's device could not record: keep a record of why (no audio is involved). */
    public function unavailable(User $user, Session $session, string $callId, string $reason): void
    {
        Gate::forUser($user)->authorize('participate', $session);
        abort_unless($user->role === 'helper', 403);
        $call = VoiceCall::where('session_id', $session->id)->whereKey($callId)->firstOrFail();
        SupportAudit::record('voice_recording_unavailable', $session, ['call_id' => $call->id, 'reason' => Str::limit($reason, 200, '')]);
    }

    /** When a call ends, its recordings are complete (late pieces are still accepted for a short time). */
    public function finishCall(string $callId): void
    {
        VoiceRecording::where('call_id', $callId)->where('status', 'recording')->update(['status' => 'complete', 'ended_at' => now()]);
    }

    /** @return Generator<int, string> the audio, piece by piece, in order */
    public function stream(VoiceRecording $recording): Generator
    {
        abort_if($recording->deleted_at !== null, 410, 'This recording was deleted after its retention period.');
        $disk = Storage::disk($recording->disk);
        foreach (VoiceRecordingChunk::where('recording_id', $recording->id)->orderBy('seq')->pluck('seq') as $seq) {
            $blob = $disk->get($recording->chunkPath((int) $seq));
            if ($blob === null) {
                continue;
            }
            yield $this->cipher->decrypt($blob, $recording->id.':'.$seq);
        }
    }

    public function dueForDeletion(): int
    {
        return VoiceRecording::whereNull('deleted_at')->where('expires_at', '<=', now())->count();
    }

    /** Delete the audio of recordings past their retention period. The row stays as a record that it existed. */
    public function purgeExpired(): int
    {
        $removed = 0;
        VoiceRecording::whereNull('deleted_at')->where('expires_at', '<=', now())
            ->chunkById(100, function ($recordings) use (&$removed) {
                foreach ($recordings as $recording) {
                    $this->erase($recording, 'retention_period');
                    $removed++;
                }
            }, 'id');

        return $removed;
    }

    public function erase(VoiceRecording $recording, string $reason): void
    {
        Storage::disk($recording->disk)->deleteDirectory($recording->directory);
        VoiceRecordingChunk::where('recording_id', $recording->id)->delete();
        $recording->update(['status' => 'deleted', 'deleted_at' => now(), 'delete_reason' => $reason]);
    }

    /** Where recordings go, in words for System Health. */
    public function storageStatus(): array
    {
        $disk = (string) config('voice.recording.disk');
        if (! config('filesystems.disks.'.$disk)) {
            return ['ok' => false, 'text' => 'The recordings disk "'.$disk.'" is not set up.'];
        }
        if (config('filesystems.disks.'.$disk.'.driver') === 'local' && app()->environment('production')) {
            return ['ok' => false, 'text' => 'Recordings are saved on this server, which is wiped on every deploy. Set RECORDING_DISK=s3 (Cloudflare R2).'];
        }

        return ['ok' => true, 'text' => config('filesystems.disks.'.$disk.'.driver') === 's3' ? 'Saved encrypted in private cloud storage' : 'Saved encrypted on this server'];
    }

    /** The call a piece belongs to, checked against who is recording and whether recording is allowed. */
    private function recordableCall(User $user, Session $session, string $callId, bool $allowJustEnded): VoiceCall
    {
        Gate::forUser($user)->authorize('participate', $session);
        abort_unless($user->role === 'helper' && $user->is_active && (int) $session->helper?->user_account_id === (int) $user->id, 403, 'Only the session Helper records the call.');
        abort_unless($this->seekerConsented($session) && $this->helperConsented($session), 409, 'Recording consent is missing for this session.');
        $call = VoiceCall::where('session_id', $session->id)->whereKey($callId)->firstOrFail();
        abort_unless(in_array($user->id, [$call->caller_user_id, $call->callee_user_id], true), 403);
        $open = in_array($call->status, ['connecting', 'connected'], true);
        $recent = $allowJustEnded && $call->ended_at && $call->ended_at->gte(now()->subSeconds((int) config('voice.recording.grace_seconds')));
        abort_unless($open || $recent, 409, 'This call is no longer connected.');

        return $call;
    }
}
