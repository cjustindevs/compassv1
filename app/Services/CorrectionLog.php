<?php

namespace App\Services;

use App\Models\SessionReport;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Panel, Dec 23: each correction of the session documentation, field by field: which field changed, what it said
 * before and after, who edited it, when, and why. Built from the saved versions (each holds the record as it was
 * before that correction), so nothing new has to be stored.
 */
class CorrectionLog
{
    public const FIELDS = [
        'help_seeker_condition' => 'Seeker condition',
        'session_summary' => 'Session summary',
        'observations' => 'Observations',
        'actions_taken' => 'Actions taken',
        'session_result' => 'Session result',
        'follow_up_plan' => 'Follow-up or referral plan',
        'risk_level_assessed' => 'Risk reassessment requested',
        'personal_reflection' => 'Personal reflection',
        'skills_applied' => 'Skills applied',
    ];

    /** Newest correction first; each has its changed fields. */
    public function forReport(?SessionReport $report): Collection
    {
        if (! $report) {
            return collect();
        }
        $revisions = DB::table('session_report_revisions')->where('report_id', $report->id)->orderBy('id')->get();
        if ($revisions->isEmpty()) {
            return collect();
        }
        $editors = User::whereIn('id', $revisions->pluck('actor_id'))->pluck('name', 'id');
        $current = $report->getAttributes();
        $log = collect();
        foreach ($revisions as $i => $revision) {
            $before = json_decode($revision->snapshot, true) ?? [];
            $after = isset($revisions[$i + 1]) ? (json_decode($revisions[$i + 1]->snapshot, true) ?? []) : $current;
            $changes = [];
            foreach (self::FIELDS as $field => $label) {
                $old = $this->text($field, $before[$field] ?? null);
                $new = $this->text($field, $after[$field] ?? null);
                if ($old !== $new) {
                    $changes[] = ['field' => $label, 'before' => $old, 'after' => $new];
                }
            }
            $log->push(['editor' => $editors[$revision->actor_id] ?? 'Unknown', 'at' => Carbon::parse($revision->created_at),
                'reason' => $revision->reason, 'changes' => $changes]);
        }

        return $log->reverse()->values();
    }

    private function text(string $field, mixed $value): string
    {
        if (is_string($value) && $field === 'skills_applied') {
            $value = json_decode($value, true) ?? $value;
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn ($skill) => ucwords(str_replace('_', ' ', (string) $skill)), $value));
        }
        $value = trim((string) $value);
        if ($field === 'session_result' || $field === 'risk_level_assessed') {
            return $value === '' ? '' : ucfirst(str_replace('_', ' ', $value));
        }

        return $value;
    }
}
