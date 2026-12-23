<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Helper asking a Moderator for help during a session. One open request per session (active_session_id is unique). */
class HelperHelpRequest extends Model
{
    public const OPEN = 'open';
    public const ANSWERED = 'answered';
    public const CLOSED = 'closed';

    protected $fillable = ['session_id', 'helper_id', 'message', 'status', 'answered_by', 'answered_at', 'active_session_id'];

    protected $casts = ['answered_at' => 'datetime'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
