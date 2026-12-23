<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message between the referral's Professional and its Seeker. Only those two read it (stored encrypted). */
class ReferralMessage extends Model
{
    protected $fillable = ['referral_id', 'sender_user_id', 'sender_role', 'body', 'read_at'];

    protected $casts = ['body' => 'encrypted', 'read_at' => 'datetime'];

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
