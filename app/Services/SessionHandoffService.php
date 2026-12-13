<?php

namespace App\Services;

use App\Http\Controllers\Helper\HelperSessionController;
use App\Models\Helper;
use App\Models\Message;
use App\Models\Session;
use App\Models\SessionReconnection;
use Illuminate\Support\Collection;

/**
 * What carries over when a replacement Helper continues a session after a lost connection.
 * The replacement Helper gets a brief (never the chat itself); the Seeker keeps their own earlier messages.
 */
class SessionHandoffService
{
    /** Earlier sessions this one continues, oldest first (a session can be handed over more than once). */
    public function chain(Session $session): Collection
    {
        $chain = collect();
        $current = $session;
        while ($current && $previous = SessionReconnection::where('continuation_id', $current->id)->first()?->session) {
            $chain->prepend($previous);
            $current = $previous;
            if ($chain->count() > 10) {
                break;
            }
        }

        return $chain;
    }

    /** The brief a replacement Helper sees before accepting and while continuing the session. */
    public function brief(Session $original, Helper $viewer, ?Session $continuation = null): array
    {
        $chain = $this->chain($original)->push($original);
        $first = $chain->first();
        $deadline = $original->start_time?->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes());
        $history = app(SeekerHistoryService::class)->forBrief($continuation ?? $original, $viewer, $chain->pluck('id')->all());

        return [
            'screening' => app(HelperSessionController::class)->getScreeningSummary($first),
            'mode' => $original->session_type === 'voice' ? 'Voice call' : 'Text chat',
            'risk' => ucfirst((string) ($original->risk_level ?? 'low')),
            'emergency' => (bool) ($original->requires_immediate_action || $original->risk_level === 'emergency'),
            'minutes_in' => $original->start_time ? max(0, (int) $original->start_time->diffInMinutes(now())) : null,
            'minutes_left' => $deadline ? max(0, (int) now()->diffInMinutes($deadline, false)) : null,
            'handovers' => $chain->count(),
            'history' => $history,
        ];
    }

    /** For the replacement Helper's chat: the brief, when this session continues an earlier one. */
    public function forContinuation(Session $session, ?Helper $viewer): ?array
    {
        $previous = $viewer ? SessionReconnection::where('continuation_id', $session->id)->first()?->session : null;

        return $previous ? $this->brief($previous, $viewer, $session) : null;
    }

    /** The Seeker's own earlier messages from the sessions this one continues. */
    public function earlierMessages(Session $session): Collection
    {
        $ids = $this->chain($session)->pluck('id');

        return $ids->isEmpty() ? collect() : Message::whereIn('session_id', $ids)->orderBy('sent_datetime')->orderBy('id')->get();
    }
}
