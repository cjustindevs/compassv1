<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Moderator's private guidance note about a paired Helper. Only the Moderator who wrote it reads it. Stored encrypted. */
class ModeratorGuidanceNote extends Model
{
    protected $fillable = ['moderator_id', 'helper_id', 'session_id', 'body'];

    protected $casts = ['body' => 'encrypted'];

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }
}
