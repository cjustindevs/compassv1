<?php

namespace App\Services;

use App\Models\HelperCompetencyHistory;
use App\Models\Notification;
use App\Models\SessionReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Panel, Dec 23: the Adviser's final button. After the session is evaluated (by the paired Moderator or the
 * Adviser), the Helper's Adviser closes the review with a final remark and a closing comment. A closed review
 * cannot be corrected by the Helper or re-evaluated. If two Advisers close it at once, the first one stands.
 */
class ReviewClosing
{
    public const COMMENT_MIN = 20;
    public const COMMENT_MAX = 1000;
    public const CLOSED_MESSAGE = 'This review is closed, so it can no longer be changed.';

    public function canClose(SessionReport $report): bool
    {
        return ! $report->reviewClosed() && HelperCompetencyHistory::where('report_id', $report->id)->exists();
    }

    public function close(SessionReport $report, User $adviserUser, string $result, string $comment): SessionReport
    {
        $adviser = app(AdviserScope::class)->actor($adviserUser);
        abort_unless($report->session?->helper?->adviser_id === $adviser->id, 403);
        if (! array_key_exists($result, SessionReport::REVIEW_RESULTS)) {
            throw ValidationException::withMessages(['review_result' => 'Choose Satisfactory or Needs improvement.']);
        }

        return DB::transaction(function () use ($report, $adviserUser, $result, $comment) {
            $report = SessionReport::with('session.helper', 'reviewCloser')->lockForUpdate()->findOrFail($report->id);
            if ($report->reviewClosed()) {
                throw ValidationException::withMessages(['review_result' => ($report->reviewCloser?->name ?? 'Another Adviser').' already closed this review.']);
            }
            if (! HelperCompetencyHistory::where('report_id', $report->id)->exists()) {
                throw ValidationException::withMessages(['review_result' => 'Evaluate the session before closing the review.']);
            }
            $done = SessionReport::whereKey($report->id)->whereNull('review_closed_at')->update(['review_result' => $result,
                'review_closing_comment' => trim($comment), 'review_closed_by' => $adviserUser->id, 'review_closed_at' => now(), 'updated_at' => now()]);
            if (! $done) {
                throw ValidationException::withMessages(['review_result' => 'Another Adviser already closed this review.']);
            }
            $report->refresh();
            SupportAudit::record('session_review_closed', $report, ['result' => $result]);
            if ($helperUser = $report->session?->helper?->user_account_id) {
                Notification::create(['user_account_id' => $helperUser, 'notification_type' => 'evaluation', 'title' => 'Review closed: '.$report->reviewResultLabel(),
                    'message' => 'Your Adviser closed the review of session #'.$report->session_id.'. Read the closing comment on the session.', 'link' => '/helper/session/'.$report->session_id.'/notes']);
            }

            return $report;
        }, 3);
    }
}
