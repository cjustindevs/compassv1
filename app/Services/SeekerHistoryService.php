<?php

namespace App\Services;

use App\Models\{Helper, HelpSeeker, Session};
use Illuminate\Support\Facades\DB;

/**
 * Continuity between sessions. A Seeker can ask for their previous Helper again, and the Helper
 * who takes a request sees the Seeker's earlier COMPASS sessions in the pre-session brief:
 * when, what about, how it ended and the follow-up plan. Never chat content or private reflections.
 */
class SeekerHistoryService
{
    public const SHOWN = 3;

    public const RESULTS = ['stable' => 'Stable', 'needs_follow_up' => 'Needs follow-up', 'needs_referral' => 'Needs referral'];

    private const FINISHED = [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED];

    /** The Helper from the Seeker's most recent finished session, if they can still be asked for. */
    public function previousHelper(?HelpSeeker $seeker): ?Helper
    {
        if (! $seeker) {
            return null;
        }
        $helper = Session::where('seeker_id', $seeker->id)->whereIn('session_status', self::FINISHED)
            ->whereNotNull('helper_id')->orderByDesc('id')->first()?->helper;
        if (! $helper || ! $helper->user?->is_active) {
            return null;
        }
        $conflict = DB::table('helper_conflicts')->where('helper_id', $helper->id)->where('seeker_id', $seeker->id)->exists();

        return $conflict ? null : $helper;
    }

    /** What the Helper reading the brief should know before starting. */
    /** $exclude: sessions that are part of this one (an interrupted session a replacement Helper continues). */
    public function forBrief(Session $session, Helper $viewer, array $exclude = []): array
    {
        $past = Session::with(['concern', 'report'])->where('seeker_id', $session->seeker_id)->whereKeyNot($session->id)->whereNotIn('id', $exclude)
            ->whereIn('session_status', self::FINISHED)->orderByDesc('id')->get();
        $zone = config('app.schedule_timezone', 'Asia/Manila');

        return [
            'total' => $past->count(),
            'with_you' => $past->where('helper_id', $viewer->id)->count(),
            // 'you': the Seeker asked for this Helper; 'other': they asked for someone who was not available.
            'same_helper' => $session->preferred_helper_id ? ((int) $session->preferred_helper_id === (int) $viewer->id ? 'you' : 'other') : null,
            'sessions' => $past->take(self::SHOWN)->map(fn (Session $past) => [
                'date' => ($past->end_time ?? $past->start_time ?? $past->created_at)?->copy()->setTimezone($zone),
                'concern' => $past->concern_label ?? 'Not specified',
                'mode' => $past->session_type === 'voice' ? 'Voice call' : 'Text chat',
                'minutes' => $past->start_time && $past->end_time ? max(1, (int) round(abs($past->end_time->diffInMinutes($past->start_time)))) : null,
                'with_you' => (int) $past->helper_id === (int) $viewer->id,
                'result' => self::RESULTS[$past->report?->session_result] ?? null,
                'follow_up' => $past->report?->follow_up_plan,
            ])->values()->all(),
        ];
    }
}
