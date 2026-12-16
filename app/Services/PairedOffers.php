<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A Helper holds one request at a time, with one exception: an emergency request and another request the Helper
 * has not accepted yet can wait for them together. The Helper accepts the one they will take, and the other goes
 * back to the queue. Two emergencies, two other requests, an accepted request, a started session or a scheduled
 * appointment never pair.
 */
class PairedOffers
{
    public static function isEmergency(Session $session): bool
    {
        return $session->risk_level === 'emergency' || $session->queue?->priority_level === 'emergency';
    }

    /** An offer waiting for the Helper's answer: assigned, not accepted, not a scheduled appointment. */
    public static function isOpenOffer(Session $session): bool
    {
        return $session->session_status === Session::STATUS_HELPER_ASSIGNED && ! $session->helper_accepted_at
            && ! $session->queue?->scheduled_date;
    }

    /** Whether $candidate (being offered or answered) may wait for the Helper next to the offer they hold. */
    public static function pairs(Session $candidate, Session $held): bool
    {
        return self::isOpenOffer($held)
            && in_array($candidate->session_status, Session::PENDING_STATUSES, true)
            && ! $candidate->helper_accepted_at && ! $candidate->queue?->scheduled_date
            && self::isEmergency($candidate) !== self::isEmergency($held);
    }

    /** Whether the Helper's live assignments stop them taking $session (or any request, when none is given). */
    public function blocks(Helper $helper, ?Session $session = null): bool
    {
        $query = $helper->assignmentBlockers()->when($session, fn ($q) => $q->whereKeyNot($session->id));
        if (! $session) {
            return $query->exists();
        }
        $others = $query->with('queue')->limit(2)->get();

        return ! ($others->isEmpty() || ($others->count() === 1 && self::pairs($session, $others->first())));
    }

    /** The Helper's offers waiting for an answer, emergencies first. */
    public function waiting(Helper $helper): Collection
    {
        return Session::where('helper_id', $helper->id)->where('session_status', Session::STATUS_HELPER_ASSIGNED)
            ->whereNull('helper_accepted_at')->with('queue')->orderBy('id')->get()
            ->sortBy(fn (Session $offer) => self::isEmergency($offer) ? 0 : 1)->values();
    }

    /**
     * The Helper accepted $chosen: every other offer still waiting for them goes back to the queue. A normal request
     * keeps its original request time, so it stays first in line; an emergency is offered to the next free Helper
     * and the Moderators are told. Call inside the accepting transaction.
     */
    public function releaseOthers(Helper $helper, Session $chosen): void
    {
        $others = Session::where('helper_id', $helper->id)->whereKeyNot($chosen->id)
            ->where('session_status', Session::STATUS_HELPER_ASSIGNED)->whereNull('helper_accepted_at')
            ->with(['queue', 'seeker'])->lockForUpdate()->get();
        foreach ($others as $other) {
            $emergency = self::isEmergency($other);
            $other->update(['helper_id' => null, 'session_status' => Session::STATUS_WAITING,
                'match_status' => $emergency ? 'released_for_other_request' : 'withdrawn_for_emergency',
                'helper_accepted_at' => null, 'scheduled_start' => null, 'pre_session_brief_expires_at' => null]);
            $other->queue?->update(['request_status' => 'waiting', 'assigned_helper_id' => null, 'matched_date' => null, 'helper_proposed_at' => null]
                + ($emergency ? [] : ['bumped_for_emergency_at' => now()]));
            app(QueueAssignmentHistory::class)->synchronize($other);
            SupportAudit::record('offer_released_for_other_request', $other, ['helper_id' => $helper->id, 'chosen_session_id' => $chosen->id]);
            $queue = $other->queue;
            $seekerUserId = $other->seeker?->user_account_id;
            DB::afterCommit(function () use ($emergency, $queue, $seekerUserId, $helper) {
                if ($seekerUserId && ! $emergency) {
                    Notification::create(['user_account_id' => $seekerUserId, 'title' => 'Your Helper was needed for an urgent case',
                        'message' => "You're first in line and will be connected as soon as a Helper is free.",
                        'notification_type' => 'session', 'link' => '/request/matching']);
                }
                if ($emergency) {
                    foreach (User::where('role', 'moderator')->where('is_active', true)->pluck('id') as $moderator) {
                        Notification::create(['user_account_id' => $moderator, 'title' => 'Emergency support needs another Helper',
                            'message' => 'The Helper took another request, so this emergency went back to the queue. Coordinate another eligible Helper; the Adviser emergency review remains open.',
                            'notification_type' => 'emergency', 'link' => '/moderator/queue']);
                    }
                }
                if ($queue) {
                    app(HelperMatchingService::class)->processQueueRequest($queue->fresh(), $helper->id);
                }
            });
        }
        if ($others->isNotEmpty()) {
            $helper->syncSessionCounters();
        }
    }
}
