<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A program announcement sent to chosen groups as notifications. */
class Announcement extends Model
{
    protected $fillable = ['author_user_id', 'author_role', 'title', 'message', 'audience', 'recipient_count'];

    protected $casts = ['audience' => 'array'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function eventKey(): string
    {
        return 'announcement:'.$this->id;
    }

    /** Whether the user received this announcement (or wrote it, or is an Administrator). */
    public function visibleTo(User $user): bool
    {
        return $user->role === 'admin' || $user->id === $this->author_user_id
            || Notification::withoutGlobalScopes()->where('user_account_id', $user->id)->where('popup_event_key', $this->eventKey())->exists();
    }
}
