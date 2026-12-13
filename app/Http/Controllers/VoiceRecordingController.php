<?php

namespace App\Http\Controllers;

use App\Models\{Session, VoiceRecording};
use App\Services\VoiceRecordingService;
use Illuminate\Http\{JsonResponse, Request};

/** The Helper's browser records voice calls: agreement, start of a recording, and its 10-second pieces. */
class VoiceRecordingController extends Controller
{
    public function __construct(private VoiceRecordingService $recordings)
    {
    }

    public function consent(Request $request, Session $session): JsonResponse
    {
        $request->validate(['agree' => 'required|accepted'], ['agree.*' => 'Agree that this call is recorded to continue.']);
        $this->recordings->recordHelperConsent($request->user(), $session);

        return response()->json(['message' => 'Thank you. Calls in this session are recorded.']);
    }

    public function start(Request $request, Session $session): JsonResponse
    {
        $data = $request->validate(['call_id' => 'required|uuid', 'mime' => 'required_without:unavailable|nullable|string|max:60',
            'unavailable' => 'nullable|string|max:200']);
        if (! empty($data['unavailable'])) {
            $this->recordings->unavailable($request->user(), $session, $data['call_id'], $data['unavailable']);

            return response()->json(['recorded' => false]);
        }
        $recording = $this->recordings->begin($request->user(), $session, $data['call_id'], $data['mime']);

        return response()->json(['recording_id' => $recording->id, 'segment' => $recording->segment,
            'chunk_seconds' => (int) config('voice.recording.chunk_seconds')]);
    }

    public function chunk(Request $request, Session $session, string $recording, int $seq): JsonResponse
    {
        $model = VoiceRecording::whereKey($recording)->firstOrFail();
        $this->recordings->storeChunk($request->user(), $session, $model, $seq, (string) $request->getContent());

        return response()->json(['stored' => true])->header('Cache-Control', 'no-store');
    }
}
