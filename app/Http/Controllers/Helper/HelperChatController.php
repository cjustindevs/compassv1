<?php

namespace App\Http\Controllers\Helper;

use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Session;
use App\Services\ChatTranscriptionService;
use App\Services\SessionDurationService;
use App\Traits\BroadcastsSafely;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HelperChatController extends Controller
{
    use BroadcastsSafely;

    public function __construct(protected ChatTranscriptionService $transcriptionService) {}

    /**
     * Live Chat entry point — jump to the most recent session, or show a list.
     */
    public function index()
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;

        $active = Session::with('seeker')
            ->where('helper_id', $helper->id)
            ->where('session_status', 'active')
            ->orderByDesc('start_time')
            ->first();

        if ($active) {
            return redirect()->route('helper.session.chat', ['id' => $active->id]);
        }

        $sessions = Session::with(['seeker', 'concern'])
            ->where('helper_id', $helper->id)
            ->whereIn('session_status', ['helper_assigned', 'active'])
            ->orderByDesc('created_date')
            ->get();

        return view('helper.chat', [
            'sessions' => $sessions,
        ]);
    }

    /**
     * Show the chat room for a session (messages from the database).
     */
    public function show(int $id)
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;

        $session = Session::with(['seeker', 'seeker.user', 'messages' => fn ($q) => $q->orderBy('created_at', 'asc')->limit(50)])
            ->where('helper_id', $helper->id)
            ->find($id);

        if (! $session) {
            return redirect()->route('helper.chat')
                ->with('info', 'That session is no longer available. Select an active session below.');
        }

        if ($session->isCompleted()) {
            return redirect()->route('helper.session.notes', ['id' => $session->id])
                ->with('info', 'This session has ended. Please complete your session notes.');
        }

        if (! $session->isActive() || ! $session->helper_accepted_at) {
            if ($session->isHelperAssigned() && $session->helper_accepted_at) {
                return redirect()->route('helper.session.pre-assessment', $session->id)
                    ->with('info', 'Start the session to open the chat.');
            }

            return redirect()->route('helper.cases')
                ->with('info', 'Accept the recommendation before opening chat.');
        }

        $messages = $session->messages
            ->sortBy('sent_datetime')
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'sender' => $m->is_helper ? 'helper' : 'seeker',
                'sender_role' => $m->is_helper ? 'helper' : 'seeker',
                'sender_id' => $m->publicSenderId(),
                'sender_name' => $m->senderName(),
                'message' => $m->message_text,
                'time' => $m->time_formatted,
                'sent_datetime' => $m->time_formatted,
                'sent_datetime_iso' => ($m->sent_datetime ?? now())->toIso8601String(),
            ])
            ->values();

        $seekerName = $session->seeker->generated_alias ?? 'Seeker';

        return view($session->session_type === 'voice' ? 'session.voice' : 'helper.chat.show', [
            'session' => $session,
            'activeSession' => $session,
            'messages' => $messages,
            'seekerName' => $seekerName,
        ]);
    }

    /**
     * JSON endpoint — returns the latest messages for live polling.
     */
    public function messages(int $id)
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;

        $session = Session::with(['messages' => fn ($q) => $q->orderBy('sent_datetime', 'desc')->limit(50)])
            ->where('helper_id', $helper->id)
            ->findOrFail($id);

        abort_unless($session->helper_accepted_at && ($session->isActive() || $session->isCompleted()), 409);
        $state = app(SessionDurationService::class)->state($session);

        $messages = ($session->isActive() ? $session->messages : collect())
            ->reverse()
            ->sortBy('sent_datetime')
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'sender' => $m->is_helper ? 'helper' : 'seeker',
                'sender_role' => $m->is_helper ? 'helper' : 'seeker',
                'sender_id' => $m->publicSenderId(),
                'sender_name' => $m->senderName(),
                'message' => $m->message_text,
                'time' => $m->time_formatted,
                'sent_datetime' => $m->time_formatted,
                'sent_datetime_iso' => ($m->sent_datetime ?? now())->toIso8601String(),
            ])
            ->values();

        return response()->json(['success' => true, 'messages' => $messages, 'session' => $state]);
    }

    /**
     * Store a helper message in the database.
     * Works via /helper/session/{id}/chat/send (id in URL) or
     * /helper/chat/send (session_id in the request body).
     */
    public function send(Request $request, ?int $id = null)
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $id = $id ?? (int) $request->input('session_id');

        $helper = Auth::user()->helper;

        $session = Session::where('helper_id', $helper->id)->find($id);

        if (! $session) {
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['error' => 'Session not found.'], 404);
            }

            return redirect()->route('helper.chat')
                ->with('error', 'That session is no longer available.');
        }

        app(SessionDurationService::class)->expire($session);

        if ($session->isCompleted()) {
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['error' => 'This session has already ended.'], 409);
            }

            return redirect()->route('helper.session.notes', ['id' => $session->id])
                ->with('info', 'This session has ended. Please complete your session notes.');
        }

        $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        abort_unless($session->isActive() && $session->helper_accepted_at, 409, 'This session is not ready for chat.');
        // While a Moderator continues the chat, the Helper reads along (one writer on the Helper's side).
        if ($takeover = app(\App\Services\SessionTakeovers::class)->active($session)) {
            $who = $takeover->moderatorUser?->moderator?->full_name ?? 'A Moderator';
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json(['error' => $who.' is continuing this chat. You can read along; they will hand it back to you.'], 409);
            }

            return back()->with('error', $who.' is continuing this chat. You can read along; they will hand it back to you.');
        }

        $message = Message::create([
            'session_id' => $session->id,
            'sender_id' => Auth::id(),
            'sender' => 'helper',
            'message_text' => trim($request->message),
            'transcript' => trim($request->message),
            'is_transcript' => true,
            'transcript_generated_at' => now(),
            'sent_datetime' => now(),
            'is_reviewed' => false,
        ]);

        $this->broadcastSafely(new MessageSent($message));

        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'id' => $message->id,
                'message' => [
                    'id' => $message->id,
                    'message' => $message->message_text,
                    'sender_id' => $message->publicSenderId(),
                    'sender' => 'helper',
                    'sender_role' => 'helper',
                    'sender_name' => $message->senderName(),
                    'sent_datetime' => $message->time_formatted,
                    'sent_datetime_iso' => ($message->sent_datetime ?? now())->toIso8601String(),
                ],
            ]);
        }

        return redirect()->route('helper.session.chat', ['id' => $session->id]);
    }

    /** Private coach notes from the supervising Adviser for this session (QA: live supervision). */
    public function coachNotes(int $id): \Illuminate\Http\JsonResponse
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $helper = Auth::user()->helper;
        $session = Session::where('helper_id', $helper?->id)->findOrFail($id);
        $after = (int) request()->query('after', 0);
        $notes = \App\Models\SessionCoachNote::with('adviser', 'moderator')->where('session_id', $session->id)->where('helper_id', $helper->id)->where('is_private', false)
            ->where('id', '>', $after)->orderBy('id')->get();
        \App\Models\SessionCoachNote::whereIn('id', $notes->whereNull('read_at')->pluck('id'))->update(['read_at' => now()]);

        $takeover = app(\App\Services\SessionTakeovers::class)->active($session);
        $help = \App\Models\HelperHelpRequest::with('answeredBy.moderator')->where('session_id', $session->id)->latest('id')->first();

        return response()->json(['notes' => $notes->map->toFeed()->values(),
            'takeover' => $takeover ? ['moderator' => $takeover->moderatorUser?->moderator?->full_name ?? 'A Moderator'] : null,
            'help' => $help ? ['open' => $help->status === \App\Models\HelperHelpRequest::OPEN,
                'answered_by' => $help->answeredBy ? ($help->answeredBy->moderator?->full_name ?? 'A Moderator') : null] : null]);
    }

    /** Ask Moderator for help: alerts the paired Moderator (or whoever covers). Asking twice keeps one request. */
    public function askHelp(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        abort_unless(auth()->user()?->role === 'helper' && auth()->user()?->is_active, 403);
        $session = Session::where('helper_id', Auth::user()->helper?->id)->findOrFail($id);
        $data = $request->validate(['message' => 'nullable|string|max:300']);
        $help = app(\App\Services\HelperHelpRequests::class)->ask($session, $data['message'] ?? null);

        return response()->json(['ok' => true, 'status' => $help->status,
            'message' => 'Your Moderator was alerted. Keep supporting the Seeker; they will join or guide you shortly.']);
    }
}
