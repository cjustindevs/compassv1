<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\Notification;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Training Record Management: Helpers submit what they attended; their Adviser verifies or rejects it. */
class TrainingRecordService
{
    public function submit(Helper $helper, array $data): TrainingRecord
    {
        return DB::transaction(function () use ($helper, $data) {
            $record = TrainingRecord::create($data + ['helper_id' => $helper->id, 'status' => 'pending']);
            SupportAudit::record('training_record_submitted', $record, ['type' => $record->type, 'hours' => $record->hours]);
            if ($adviserUser = $helper->adviser?->user_account_id) {
                Notification::create(['user_account_id' => $adviserUser, 'notification_type' => 'training', 'type_icon' => 'TRN',
                    'title' => 'Training record to review',
                    'message' => ($helper->full_name ?? 'A Helper').' logged "'.$record->title.'" ('.$record->hours.' h). Verify or reject it.',
                    'link' => '/adviser/training#training-records']);
            }

            return $record;
        });
    }

    public function review(TrainingRecord $record, User $adviser, string $decision, ?string $note): TrainingRecord
    {
        abort_unless($record->status === 'pending', 409, 'This training record was already reviewed.');

        return DB::transaction(function () use ($record, $adviser, $decision, $note) {
            $record->update(['status' => $decision, 'reviewed_by' => $adviser->id, 'reviewed_at' => now(), 'review_note' => $note]);
            SupportAudit::record('training_record_'.$decision, $record, ['note' => $note]);
            if ($helperUser = $record->helper?->user_account_id) {
                Notification::create(['user_account_id' => $helperUser, 'notification_type' => 'training', 'type_icon' => 'TRN',
                    'title' => $decision === 'verified' ? 'Training record verified' : 'Training record not verified',
                    'message' => '"'.$record->title.'" was '.($decision === 'verified' ? 'verified by your Adviser.' : 'not verified.'.($note ? ' Note: '.$note : '')),
                    'link' => '/helper/training#training-records']);
            }

            return $record;
        });
    }
}
