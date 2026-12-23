<?php

namespace App\Http\Controllers\Moderator;

use App\Http\Controllers\Controller;
use App\Models\Session;
use App\Models\SessionCoachNote;
use App\Services\HelperHelpRequests;
use App\Services\SessionTakeovers;
use App\Services\SupportAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What a Moderator can do on a live session (Dec 23): answer a Helper's request for help, guide the Helper
 * with a note only the Helper sees, and for chats take over and hand back. Calls: listen and guide only.
 */
class ModeratorLiveActionsController extends Controller
{
    private function session(Request $request, int $id): Session
    {
        abort_unless($request->user()?->role === 'moderator' && $request->user()->is_active && $request->user()->moderator, 403);

        return Session::with('helper.user', 'seeker')->findOrFail($id);
    }

    private function reply(Request $request, string $message, array $extra = []): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $message] + $extra) : back()->with('success', $message);
    }

    public function takeover(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $session = $this->session($request, $id);
        $data = $request->validate(['reason' => 'required|string|min:10|max:300'], ['reason.min' => 'Give the reason in at least 10 characters. It is kept in the audit log.']);
        app(SessionTakeovers::class)->start($session, $request->user(), $data['reason']);

        return $this->reply($request, 'You are continuing this chat. The Seeker sees the Helper\'s name. Hand it back when you finish.');
    }

    public function send(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $session = $this->session($request, $id);
        $data = $request->validate(['message' => 'required|string|max:1000']);
        $message = app(SessionTakeovers::class)->send($session, $request->user(), $data['message']);

        return $this->reply($request, 'Sent.', ['id' => $message->id]);
    }

    public function handBack(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $session = $this->session($request, $id);
        app(SessionTakeovers::class)->handBack($session, $request->user());

        return $this->reply($request, 'The chat is back with the Helper.');
    }

    public function answerHelp(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $session = $this->session($request, $id);
        app(HelperHelpRequests::class)->answer($session, $request->user());

        return $this->reply($request, 'The Helper was told you are with them.');
    }

    /** A guidance note the Helper sees during the session (chat or call). */
    public function guide(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $session = $this->session($request, $id);
        abort_unless($session->isActive() && $session->helper_id, 409, 'You can guide the Helper during a live session.');
        $data = $request->validate(['note' => 'required|string|min:2|max:1000']);
        $note = SessionCoachNote::create(['session_id' => $session->id, 'moderator_id' => $request->user()->moderator->id, 'helper_id' => $session->helper_id,
            'note' => trim($data['note']), 'is_private' => false]);
        SupportAudit::record('moderator_guided_helper', $session, ['note_id' => $note->id]);

        return $this->reply($request, 'Guidance sent. Only the Helper sees it.');
    }
}
