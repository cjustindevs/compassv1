<?php

namespace App\Services;

use App\Events\ReferralCompleted;
use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Notification;
use App\Models\Referral;
use App\Models\ReferralCompletionReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReferralCompletionService
{
    public function submit(Referral $referral, array $data): ReferralCompletionReview
    {
        abort_unless(auth()->user()?->is_active && auth()->user()->role === 'professional', 403);
        foreach (['outcome', 'follow_up_notes'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        // The completion dialog asks what support comes next. It sets "follow-up needed" and leads the
        // follow-up notes, so the Adviser reads the next step first. Older forms send the fields directly.
        if (($data['next_support'] ?? '') !== '') {
            $next = Validator::make($data, [
                'next_support' => 'required|in:'.implode(',', array_keys(self::NEXT_SUPPORT)),
                'next_support_service' => 'nullable|required_if:next_support,other_service|string|max:200',
            ], ['next_support_service.required_if' => 'Name the service the Seeker should go to next.'])->validate();
            $data['follow_up_required'] = $next['next_support'] === 'none' ? 0 : 1;
            $lead = match ($next['next_support']) {
                'none' => null,
                'peer_support' => 'Next support: peer support with a COMPASS Helper.',
                'other_service' => 'Next support: '.trim((string) $next['next_support_service']).'.',
            };
            $data['follow_up_notes'] = $lead ? trim($lead.' '.($data['follow_up_notes'] ?? '')) : ($data['follow_up_notes'] ?? null);
        }
        $data = Validator::make($data, [
            'outcome' => 'required|string|min:10|max:2000', 'follow_up_required' => 'required|boolean',
            'follow_up_notes' => 'nullable|required_if:follow_up_required,1,true|string|min:10|max:2000',
        ])->validate();

        // Panel comment (Dec 15): the Professional's Complete closes the referral. The Adviser is told and can
        // reopen it within REOPEN_DAYS; there is no longer a review step before the referral is completed.
        return DB::transaction(function () use ($referral, $data) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            abort_unless($referral->professional_id && auth()->user()->psychologyProfessional?->id === $referral->professional_id, 403);
            $this->requireActive($referral);
            $last = $referral->completionReviews()->latest('id')->first();
            if ($last && $last->review_status === 'pending') {
                $last->update(['review_status' => 'superseded']);
            }
            $report = $referral->completionReviews()->create([
                'professional_id' => $referral->professional_id, 'submitted_by' => auth()->id(),
                'summary' => trim($data['outcome']), 'follow_up_required' => (bool) $data['follow_up_required'],
                'follow_up_notes' => $data['follow_up_notes'] ?? null, 'review_status' => self::CLOSED,
            ]);
            // Appointments: a time that has passed took place; a future one is no longer needed.
            $cancelled = [];
            foreach ($referral->appointments()->where('status', 'scheduled')->lockForUpdate()->get() as $appointment) {
                $disposition = $appointment->ends_at->isPast() ? 'completed' : 'cancelled';
                $appointment->update(['status' => $disposition]);
                if ($disposition === 'cancelled') {
                    $cancelled[] = $appointment->starts_at->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT';
                }
                SupportAudit::record('appointment_completion_disposition', $appointment, ['disposition' => $disposition, 'by' => 'professional_completion']);
            }
            $referral->update(['status' => Referral::STATUS_COMPLETED, 'completed_at' => now(), 'closed_date' => now(), 'outcome' => 'Completed by the Professional (completion report #'.$report->id.').',
                'follow_up_required' => $report->follow_up_required, 'follow_up_notes' => $report->follow_up_required ? 'See authorized completion report #'.$report->id : null]);
            $this->cancelPendingTransfers($referral);
            $this->notifyReviewer($referral);
            $cancelledNote = $cancelled === [] ? '' : ' The appointment'.(count($cancelled) > 1 ? 's' : '').' on '.implode(' and ', $cancelled).' '.(count($cancelled) > 1 ? 'were' : 'was').' cancelled.';
            foreach (array_filter([$referral->session?->seeker?->user_account_id, $referral->helper?->user_account_id]) as $recipient) {
                $this->notify($recipient, 'Referral support completed', 'Your Professional completed the referral support.'.$cancelledNote.' Any linked emergency is reviewed separately.', $recipient === $referral->helper?->user_account_id ? '/helper/cases' : '/seeker/referrals');
            }
            foreach (EmergencyAlert::where('referral_id', $referral->id)->whereNotIn('status', ['resolved', 'closed'])->whereNull('archived_at')->get() as $alert) {
                if ($alert->adviser_id !== $referral->adviser_id && $alert->adviser?->user?->is_active) {
                    $this->notify($alert->adviser->user_account_id, 'Professional completion submitted', 'A linked referral was completed by its Professional. Review the emergency separately.', '/adviser/emergencies/'.$alert->id);
                }
            }
            SupportAudit::record('referral_completion_submitted', $report, ['referral_id' => $referral->id, 'closed' => true]);
            DB::afterCommit(fn () => event(new ReferralCompleted($referral)));

            return $report;
        }, 3);
    }

    /** Report status for a completion that closed the referral and has not been acknowledged by the Adviser yet. */
    public const CLOSED = 'closed';

    /** Days the Adviser has to reopen a referral the Professional completed. */
    /** What support the Seeker has after this referral closes, chosen when completing it. */
    public const NEXT_SUPPORT = [
        'none' => 'No further support needed',
        'peer_support' => 'Peer support with a COMPASS Helper',
        'other_service' => 'Another service',
    ];

    public const REOPEN_DAYS = 7;

    public static function reopenDeadline(Referral $referral): ?\Illuminate\Support\Carbon
    {
        return $referral->completed_at?->copy()->addDays(self::REOPEN_DAYS);
    }

    public function review(ReferralCompletionReview $report, array $data): void
    {
        $actor = app(AdviserScope::class)->actor();
        foreach (['review_notes', 'appointments_reason'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        // Only a report still waiting from before Dec 15 takes the old confirm path.
        if ($report->review_status !== 'pending') {
            $this->reviewClosed($report, $data, $actor);

            return;
        }
        $data = Validator::make($data, ['decision' => 'required|in:confirmed,follow_up_requested', 'review_notes' => 'required|string|min:10|max:2000',
            'appointments_action' => 'nullable|in:completed,cancelled', 'appointments_reason' => 'nullable|string|min:10|max:1000',
        ])->validate();
        // Reports submitted before Dec 15 still wait for the Adviser to confirm before the referral completes.
        DB::transaction(function () use ($report, $data, $actor) {
            $referral = Referral::lockForUpdate()->findOrFail($report->referral_id);
            abort_unless($referral->adviser_id === $actor->id, 403);
            $report = ReferralCompletionReview::lockForUpdate()->findOrFail($report->id);
            $this->requireActive($referral);
            abort_unless($referral->professional_id === $report->professional_id, 409, 'The Professional assignment changed. A current completion report is required.');
            abort_unless($referral->completionReviews()->latest('id')->value('id') === $report->id, 409, 'A newer completion report needs review.');
            if ($report->review_status === $data['decision']) {
                return;
            }
            abort_unless($report->review_status === 'pending', 409, 'This completion report has already been reviewed.');
            if ($data['decision'] === 'confirmed') {
                if (($report->follow_up_required || $referral->professionalNotes()->whereDate('follow_up_date', '>=', now('Asia/Manila')->toDateString())->exists()) && empty($data['appointments_reason'])) {
                    throw ValidationException::withMessages(['appointments_reason' => 'Document how the outstanding follow-up will be handled before confirming completion.']);
                }
                $appointments = $referral->appointments()->where('status', 'scheduled')->lockForUpdate()->get();
                if ($appointments->isNotEmpty()) {
                    if (empty($data['appointments_action']) || empty($data['appointments_reason'])) {
                        throw ValidationException::withMessages(['appointments_action' => 'Address outstanding appointments and document the disposition before completing this referral.']);
                    }
                    if ($data['appointments_action'] === 'completed' && $appointments->contains(fn ($row) => $row->ends_at->isFuture())) {
                        throw ValidationException::withMessages(['appointments_action' => 'A future or ongoing appointment cannot be marked completed. Choose cancellation with a reason or request follow-up.']);
                    }
                    foreach ($appointments as $appointment) {
                        $appointment->update(['status' => $data['appointments_action']]);
                        SupportAudit::record('appointment_completion_disposition', $appointment, ['disposition' => $data['appointments_action'], 'reason_documented' => true]);
                    }
                }
                $referral->update(['status' => Referral::STATUS_COMPLETED, 'completed_at' => now(), 'closed_date' => now(), 'outcome' => 'Professional completion report #'.$report->id.' confirmed by Adviser.',
                    'follow_up_required' => $report->follow_up_required, 'follow_up_notes' => $report->follow_up_required ? 'See authorized completion report #'.$report->id : null]);
                $this->cancelPendingTransfers($referral);
            }
            $report->update(['review_status' => $data['decision'], 'reviewed_by' => auth()->id(), 'review_notes' => $data['review_notes'], 'reviewed_at' => now(), 'appointment_disposition_notes' => $data['appointments_reason'] ?? null]);
            $this->notify($referral->professional->user_account_id, $data['decision'] === 'confirmed' ? 'Referral completion confirmed' : 'Referral follow-up requested', 'Your Adviser reviewed your completion report. Open the case to see the decision.', '/professional/referral/'.$referral->id);
            if ($data['decision'] === 'confirmed') {
                foreach (array_filter([$referral->session?->seeker?->user_account_id, $referral->helper?->user_account_id]) as $recipient) {
                    $this->notify($recipient, 'Referral support completed', 'The Adviser confirmed completion of the referral support. Any linked emergency is reviewed separately.', $recipient === $referral->helper?->user_account_id ? '/helper/cases' : '/seeker/referrals');
                }
                DB::afterCommit(fn () => event(new ReferralCompleted($referral)));
            }
            SupportAudit::record('referral_completion_'.$data['decision'], $report, ['referral_id' => $referral->id]);
        }, 3);
    }

    /** The Adviser acknowledges a completed referral, or reopens it within REOPEN_DAYS of completion. */
    private function reviewClosed(ReferralCompletionReview $report, array $data, $actor): void
    {
        foreach (['review_notes'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        $data = Validator::make($data, ['decision' => 'required|in:confirmed,follow_up_requested',
            'review_notes' => 'nullable|required_if:decision,follow_up_requested|string|min:10|max:2000',
        ], ['review_notes.required_if' => 'Say what further support is needed before reopening the referral.'])->validate();
        DB::transaction(function () use ($report, $data, $actor) {
            $referral = Referral::lockForUpdate()->findOrFail($report->referral_id);
            abort_unless($referral->adviser_id === $actor->id, 403);
            $report = ReferralCompletionReview::lockForUpdate()->findOrFail($report->id);
            abort_unless($referral->completionReviews()->latest('id')->value('id') === $report->id, 409, 'A newer completion report exists. Refresh the referral.');
            if ($report->review_status === $data['decision']) {
                return;
            }
            $reopen = $data['decision'] === 'follow_up_requested';
            // Marking the completion as read keeps the reopen window: only reopening ends it.
            $handleable = $reopen ? [self::CLOSED, 'confirmed'] : [self::CLOSED];
            abort_unless(in_array($report->review_status, $handleable, true) && $referral->status === Referral::STATUS_COMPLETED, 409, 'This completion has already been handled.');
            if ($reopen) {
                abort_unless($referral->help_seeker_consent && $referral->professional?->user?->is_active, 409, 'The referral cannot be reopened: the Seeker consent or the Professional is no longer active.');
                abort_if(now()->greaterThan(self::reopenDeadline($referral)), 409, 'The '.self::REOPEN_DAYS.'-day reopen window has passed. A new referral is needed for further support.');
                $referral->update(['status' => Referral::STATUS_IN_PROGRESS, 'completed_at' => null, 'closed_date' => null, 'outcome' => null]);
            }
            $report->update(['review_status' => $data['decision'], 'reviewed_by' => auth()->id(), 'review_notes' => $data['review_notes'] ?? null, 'reviewed_at' => now()]);
            if ($reopen) {
                $this->notify($referral->professional->user_account_id, 'Referral reopened', 'Your Adviser reopened a referral you completed. Open the case to see what further support is needed.', '/professional/referral/'.$referral->id);
                foreach (array_filter([$referral->session?->seeker?->user_account_id, $referral->helper?->user_account_id]) as $recipient) {
                    $this->notify($recipient, 'Referral reopened', 'A COMPASS Adviser reopened the referral so the Professional can continue the support.', $recipient === $referral->helper?->user_account_id ? '/helper/cases' : '/seeker/referrals');
                }
            }
            SupportAudit::record($reopen ? 'referral_completion_reopened' : 'referral_completion_acknowledged', $report, ['referral_id' => $referral->id]);
        }, 3);
    }

    private function cancelPendingTransfers(Referral $referral): void
    {
        foreach (DB::table('referral_professional_transfers')->where('referral_id', $referral->id)->where('status', 'pending')->lockForUpdate()->get() as $transfer) {
            DB::table('referral_professional_transfers')->where('id', $transfer->id)->update(['status' => 'cancelled', 'responded_at' => now(), 'updated_at' => now()]);
            $recipient = \App\Models\PsychologyProfessional::find($transfer->to_professional_id)?->user_account_id;
            if ($recipient) $this->notify($recipient, 'Professional transfer cancelled', 'The referral was completed before the transfer was accepted. No transfer action remains.', '/professional/transfers/'.$transfer->id);
            SupportAudit::record('professional_transfer_cancelled_on_completion', $referral, ['transfer_id' => $transfer->id]);
        }
    }

    public function assignReviewer(Referral $referral, Adviser $adviser): void
    {
        abort_unless(auth()->user()?->is_active && in_array(auth()->user()->role, ['moderator', 'admin'], true), 403);
        DB::transaction(function () use ($referral, $adviser) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            $closedAwaitingAdviser = $referral->status === Referral::STATUS_COMPLETED && $referral->completionReviews()->latest('id')->value('review_status') === self::CLOSED;
            if (! $closedAwaitingAdviser) {
                $this->requireActive($referral);
            }
            abort_if($referral->adviser?->user?->is_active && $referral->adviser->user->role === 'adviser', 409, 'An active referral Adviser is already assigned.');
            abort_unless($adviser->user?->is_active && $adviser->user->role === 'adviser', 422);
            abort_unless($closedAwaitingAdviser || $referral->completionReviews()->where('review_status', 'pending')->exists(), 409);
            $referral->update(['adviser_id' => $adviser->id]);
            $this->notifyReviewer($referral->fresh());
            SupportAudit::record('completion_reviewer_assigned', $referral, ['adviser_id' => $adviser->id]);
        }, 3);
    }

    private function requireActive(Referral $referral): void
    {
        abort_unless($referral->approved_at && $referral->help_seeker_consent && in_array($referral->status, Referral::ACTIVE_STATUSES, true), 409, 'This referral is no longer active or authorized. Refresh its status.');
    }

    private function notifyReviewer(Referral $referral): void
    {
        if ($referral->adviser?->user?->is_active && $referral->adviser->user->role === 'adviser') {
            $this->notify($referral->adviser->user_account_id, 'Referral completed', 'A Professional completed a referral. Read the completion report; you can reopen it within '.self::REOPEN_DAYS.' days if more support is needed.', '/adviser/referral/'.$referral->id);
        } else {
            foreach (User::where('is_active', true)->whereIn('role', ['moderator', 'admin'])->pluck('id') as $id) {
                $this->notify($id, 'Completion reviewer assignment needed', 'A completed referral has no active Adviser to read the report. Open the assignment queue.', '/moderator/referrals/unassigned');
            }
        }
    }

    private function notify(int $userId,string $title,string $message,string $link): void
    {
        Notification::create(['user_account_id' => $userId, 'title' => $title, 'message' => $message, 'link' => $link, 'notification_type' => 'referral', 'status' => 'unread']);
    }
}
