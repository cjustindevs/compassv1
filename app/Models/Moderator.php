<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Moderator extends Model
{
    protected $table = 'moderators';

    /** QA: a new Moderator is not shown as Available until they set their password through the emailed link. */
    public const AWAITING_ACTIVATION = 'awaiting_activation';

    /** The shifts offered when adding a Moderator (they can describe another one in Settings). */
    public const SHIFTS = ['Morning shift', 'Afternoon shift', 'Evening shift, 6:00 PM to 11:00 PM', 'Weekend shift'];

    protected $fillable = [
        'user_account_id',
        'first_name',
        'last_name',
        'assigned_shift',
        'status',
        'email',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id', 'id');
    }

    /** Account state shown to Advisers: Awaiting activation, Active or Deactivated. */
    public function getAccountStateAttribute(): string
    {
        return match (true) {
            ! ($this->user?->is_active) => 'Deactivated',
            $this->status === self::AWAITING_ACTIVATION => 'Awaiting activation',
            default => 'Active',
        };
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? '')) ?: ($this->email ?? 'Moderator');
    }
}