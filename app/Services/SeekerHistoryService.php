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

    /** The most earlier sessions listed in the brief (the first SHOWN open, the rest behind "Show all"). */
    public const LISTED = 20;

    /** Session key set when a Helper opens the brief; accepting needs it, so the history is read first. */
    public static function seenKey(int $sessionId): string
    {
        return 'helper_brief_seen.'.$sessionId;
    }

    /**
     * Finished sessions per Seeker for the Helper's request list: all of them, and how many were with $helperId.
     *
     * @return array<int, array{total: int, with_you: int}>
     */
    public function earlierCounts(array $seekerIds, ?int $helperId = null): array
    {
        return Session::whereIn('seeker_id', array_unique(array_filter($seekerIds)))->whereIn('session_status', self::FINISHED)
            ->selectRaw('seeker_id, COUNT(*) as total, SUM(CASE WHEN helper_id = ? THEN 1 ELSE 0 END) as with_you', [(int) $helperId])
            ->groupBy('seeker_id')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->seeker_id => ['total' => (int) $row->total, 'with_you' => (int) $row->with_you]])->all();
    }

    /** "Earlier sessions: 3 (with you: 1)", the same words on the request list and both briefs. */
    public static function label(int $total, int $withYou): string
    {
        return 'Earlier sessions: '.$total.' (with you: '.$withYou.')';
    }

    /** Helpers read every earlier session, with any Helper, as a summary only. */
    public const SUMMARY_ONLY = 'You see every earlier session, including those with other Helpers, as a summary only: the concern, how it ended and the follow-up plan. Chat messages and private reflections are never shown.';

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
        $listed = $past->take(self::LISTED);
        $emergencies = DB::table('emergency_alerts')->whereIn('session_id', $listed->pluck('id'))->distinct()->pluck('session_id')->flip();
        $referrals = DB::table('referrals')->whereIn('session_id', $listed->pluck('id'))->distinct()->pluck('session_id')->flip();

        return [
            'total' => $past->count(),
            'with_you' => $past->where('helper_id', $viewer->id)->count(),
            // 'you': the Seeker asked for this Helper; 'other': they asked for someone who was not available.
            'same_helper' => $session->preferred_helper_id ? ((int) $session->preferred_helper_id === (int) $viewer->id ? 'you' : 'other') : null,
            'emergencies' => $emergencies->count(),
            'referrals' => $referrals->count(),
            'sessions' => $listed->map(fn (Session $past) => [
                'date' => ($past->end_time ?? $past->start_time ?? $past->created_at)?->copy()->setTimezone($zone),
                'concern' => $past->concern_label ?? 'Not specified',
                'mode' => $past->session_type === 'voice' ? 'Voice call' : 'Text chat',
                'minutes' => $past->start_time && $past->end_time ? max(1, (int) round(abs($past->end_time->diffInMinutes($past->start_time)))) : null,
                'with_you' => (int) $past->helper_id === (int) $viewer->id,
                'result' => self::RESULTS[$past->report?->session_result] ?? null,
                'follow_up' => $past->report?->follow_up_plan,
                'emergency' => $emergencies->has($past->id),
                'referral' => $referrals->has($past->id),
            ])->values()->all(),
        ];
    }
}
