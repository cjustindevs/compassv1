<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionReport extends Model
{
    protected $table = 'session_reports';

    protected $fillable = [
        'session_result',
        'follow_up_plan',
        'summary_submitted_at',
        'reflection_submitted_at',
        'reassessment_requested_at',
        'reassessment_reviewed_at',

        'session_id',
        'help_seeker_condition',
        'referral_recommended',
        'session_summary',
        'observations',
        'actions_taken',
        'risk_level_assessed',
        'personal_reflection',
        'skills_applied',
        'adviser_reviewed',
        'reviewed_date',
        'adviser_review_note',
        'created_date',
        'documented_at',
        'documentation_late',
        'review_result',
        'review_closing_comment',
        'review_closed_by',
        'review_closed_at',
    ];

    protected $casts = [
        'summary_submitted_at'=>'datetime',
        'reflection_submitted_at'=>'datetime',
        'reassessment_requested_at'=>'datetime',
        'reassessment_reviewed_at'=>'datetime',

        'referral_recommended' => 'boolean',
        'adviser_reviewed' => 'boolean',
        'reviewed_date' => 'datetime',
        'created_date' => 'datetime',
        'documented_at' => 'datetime',
        'documentation_late' => 'boolean',
        'skills_applied' => 'array',
        'review_closed_at' => 'datetime',
    ];

    /** Reports currently offered in the Adviser's evaluation queue. */
    public function scopePendingEvaluationForAdviser(Builder $query, int $adviserId): Builder
    {
        return $query->where('adviser_reviewed', false)
            ->where(function (Builder $q) {
                $q->whereRaw("TRIM(COALESCE(session_reports.session_summary, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(session_reports.personal_reflection, '')) <> ''");
            })
            ->whereHas('session', fn (Builder $q) => $q
                ->whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED])
                ->whereHas('helper', fn (Builder $helper) => $helper->where('adviser_id', $adviserId)));
    }

    public const REVIEW_RESULTS = ['satisfactory' => 'Satisfactory', 'needs_improvement' => 'Needs improvement'];

    public function reviewClosed(): bool
    {
        return $this->review_closed_at !== null;
    }

    public function reviewResultLabel(): ?string
    {
        return self::REVIEW_RESULTS[$this->review_result] ?? null;
    }

    public function reviewCloser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_closed_by');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id', 'id');
    }

    public function getSkillsAttribute(): array
    {
        return is_array($this->skills_applied) ? $this->skills_applied : [];
    }
}
