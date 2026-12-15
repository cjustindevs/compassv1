<?php

namespace App\Services;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moderators never override the risk rule. When it blocks a request, the
 * queue explains why and the Moderator can ask the responsible Adviser.
 */
class QueueAdviserRequest
{
    public const AUDIT_ACTION = 'moderator_asked_adviser';

    /** The plain-language reason the risk rule blocks this request, or null. */
    public function blockReason(Session $session, iterable $helpers): ?string
    {
        if (! $session->permitsPeerMatching()) {
            return 'This request needs an Adviser\'s review before a peer Helper can be assigned. Moderators cannot override this safety rule.';
        }
        $risk = $session->matchingRiskLevel();
        $any = false;
        foreach ($helpers as $helper) {
            // Only Helpers who could ever take requests count: an inactive or unverified account never can.
            if (! $this->onRoster($helper)) continue;
            $any = true;
            if ($helper->canHandleRiskLevel($risk)) return null;
        }

        return $any ? 'No Helper is trained for this request\'s risk level. Moderators cannot override this safety rule.' : null;
    }

    private function onRoster(Helper $helper): bool
    {
        return $helper->user?->is_active && $helper->user->role === 'helper'
            && $helper->verification_status === 'verified' && $helper->verified_at && $helper->verified_by && $helper->training_verified
            && $helper->adviser?->user?->is_active;
    }

    /** Notify the responsible Adviser once per open request; returns the message for the Moderator. */
    public function ask(QueueRequest $queue, User $moderator): string
    {
        return DB::transaction(function () use ($queue, $moderator) {
            $queue = QueueRequest::whereKey($queue->id)->lockForUpdate()->firstOrFail();
            $session = Session::where('queue_request_id', $queue->id)->latest('id')->first();
            abort_unless($queue->request_status === 'waiting' && $session, 409, 'This request is no longer waiting in the queue.');
            $reason = $this->blockReason($session, Helper::with(['user', 'adviser.user'])->get());
            abort_if($reason === null, 409, 'This request is not blocked by the risk rule, so no Adviser review is needed.');
            $adviser = $this->responsibleAdviser($session);
            abort_unless($adviser, 409, 'No active Adviser is available. Contact the Administrator.');
            if ($session->requires_adviser_review && ! $session->review_adviser_id) {
                $session->update(['review_adviser_id' => $adviser->id]);
            }

            $key = 'queue-adviser-request:'.$queue->id;
            $asked = Notification::where('user_account_id', $adviser->user_account_id)
                ->where('popup_event_key', $key)->where('status', 'unread')->exists();
            if ($asked) return $adviser->full_name.' was already asked about this request.';

            $alias = $queue->seeker?->generated_alias ?? 'a Seeker';
            Notification::create([
                'user_account_id' => $adviser->user_account_id,
                'title' => 'A Moderator asked for your review',
                'message' => 'Queue request #'.$queue->id.' from '.$alias.' cannot be assigned. '.$reason,
                'notification_type' => 'queue',
                'status' => 'unread',
                'type_icon' => 'fa-user-shield',
                'link' => $session->requires_adviser_review ? route('adviser.screenings', [], false) : route('adviser.helpers', [], false),
                'popup_event_key' => $key,
            ]);
            SupportAudit::record(self::AUDIT_ACTION, $session, [
                'queue_request_id' => $queue->id, 'adviser_id' => $adviser->id, 'moderator_user_id' => $moderator->id,
                'reason' => $session->permitsPeerMatching() ? 'competency' : 'adviser_review',
            ]);

            return 'Asked '.$adviser->full_name.' to review this request.';
        });
    }

    /** The assigned reviewer when active, otherwise the least-loaded active Adviser. */
    private function responsibleAdviser(Session $session): ?Adviser
    {
        $reviewer = $session->reviewAdviser;
        if ($reviewer?->user?->is_active) return $reviewer;

        return Adviser::whereHas('user', fn ($q) => $q->where('is_active', true))
            ->withCount(['reviewSessions as pending_review_count' => fn ($q) => $q->where('requires_adviser_review', true)])
            ->withCount('helpers as handled_count')
            ->orderBy('pending_review_count')->orderBy('handled_count')->orderBy('id')->first();
    }
}
