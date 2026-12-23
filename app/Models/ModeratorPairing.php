<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Helper paired with one Moderator for a semester. Only one current pairing per Helper (active_helper_id is unique). */
class ModeratorPairing extends Model
{
    public const MAX_HELPERS = 10;

    protected $fillable = ['moderator_id', 'helper_id', 'semester', 'starts_on', 'ends_on', 'ended_at', 'end_reason', 'active_helper_id', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'ended_at' => 'datetime'];

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(Moderator::class);
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNotNull('active_helper_id');
    }
}
