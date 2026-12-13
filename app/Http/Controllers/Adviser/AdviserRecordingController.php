<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\{Session, VoiceRecording};
use App\Services\{AdviserRecordingAccess, AdviserTranscriptAccess, VoiceRecordingService};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Call recordings of completed sessions, for the Adviser who supervises the session's Helper. */
class AdviserRecordingController extends Controller
{
    public function __construct(private AdviserRecordingAccess $access, private VoiceRecordingService $recordings)
    {
    }

    public function access(Request $request, int $sessionId): View
    {
        // A rejected form reopens on its own row of Transcript access.
        $request->merge(['recording_session_id' => $sessionId]);
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => trim($request->input('reason'))]);
        }
        $data = $request->validate([
            'purpose' => ['required', 'string', Rule::in(AdviserTranscriptAccess::PURPOSES)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'purpose.required' => 'Select a review purpose.',
            'purpose.in' => 'Select one of the listed review purposes.',
            'reason.min' => 'Explain your reason for access in at least 10 characters.',
            'reason.max' => 'Keep your access reason within 500 characters.',
        ]);
        $session = Session::findOrFail($sessionId);
        $this->access->grant($session, $data['purpose'], $data['reason']);
        $recordings = VoiceRecording::where('session_id', $session->id)->available()->orderBy('started_at')->orderBy('segment')->get();

        return view('adviser.recording-content', compact('session', 'recordings'));
    }

    public function audio(int $sessionId, string $recording): StreamedResponse
    {
        $session = Session::findOrFail($sessionId);
        abort_unless($this->access->allowed($session), 403, 'Open the recordings again with a review purpose. Access lasts ten minutes.');
        $model = VoiceRecording::where('session_id', $session->id)->whereKey($recording)->available()->firstOrFail();
        $this->access->notePlayed($session, $model);
        $type = explode(';', $model->mime)[0];
        $extension = match ($type) { 'audio/mp4' => 'm4a', 'audio/ogg' => 'ogg', default => 'webm' };

        return response()->stream(function () use ($model) {
            foreach ($this->recordings->stream($model) as $piece) {
                echo $piece;
                flush();
            }
        }, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline; filename="'.$session->reference_number.'-recording-'.substr($model->id, -6).'.'.$extension.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
