<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Training a Helper attended (seminar, workshop, assessment or program), verified by their Adviser. */
class TrainingRecord extends Model
{
    public const TYPES = [
        'seminar' => 'Seminar',
        'workshop' => 'Workshop',
        'assessment' => 'Competency assessment',
        'program' => 'Development program',
        'other' => 'Other training',
    ];

    public const STATUSES = ['pending' => 'Waiting for review', 'verified' => 'Verified', 'rejected' => 'Not verified'];

    protected $fillable = ['helper_id', 'type', 'title', 'provider', 'completed_on', 'hours', 'proof_note', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $casts = ['completed_on' => 'date', 'reviewed_at' => 'datetime', 'hours' => 'float'];

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** Total verified training hours for a Helper. */
    public static function verifiedHours(int $helperId): float
    {
        return round((float) static::where('helper_id', $helperId)->where('status', 'verified')->sum('hours'), 1);
    }
}
