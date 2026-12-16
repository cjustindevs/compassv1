<?php

namespace App\Support;

use App\Models\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * One log line per Helper decline / accept / start request: which button sent it (the form's
 * hidden "from" field), from which page, and the request's state at that moment. Used to trace
 * reports such as "I pressed Decline but the session started" in Render's logs.
 */
class HelperCaseActionLog
{
    public static function record(string $action, Request $request, int $sessionId): void
    {
        $session = Session::find($sessionId);
        $referer = (string) $request->headers->get('referer', '');
        Log::info('helper_case_action', [
            'action' => $action,
            'from' => substr((string) $request->input('from', 'unmarked'), 0, 40),
            'session_id' => $sessionId,
            'helper_id' => $request->user()?->helper?->id,
            'status' => $session?->session_status,
            'accepted' => (bool) $session?->helper_accepted_at,
            'page' => $referer === '' ? null : (parse_url($referer, PHP_URL_PATH) ?: null),
        ]);
    }
}
