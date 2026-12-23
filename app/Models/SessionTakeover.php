<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Moderator continuing a live chat for the Helper. One at a time per session (active_session_id is unique). */
class SessionTakeover extends Model
{
    protected $fillable = ['session_id', 'moderator_user_id', 'reason', 'started_at', 'ended_at', 'active_session_id'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function moderatorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_user_id');
    }
}
