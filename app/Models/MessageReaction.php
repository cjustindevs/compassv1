<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's reaction (a P-DAF face) to one chat message. */
class MessageReaction extends Model
{
    protected $fillable = ['message_id', 'user_account_id', 'reaction'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** @param  iterable<MessageReaction>  $reactions */
    public static function present(iterable $reactions): array
    {
        $out = [];
        foreach ($reactions as $reaction) {
            $out[] = ['user_id' => (int) $reaction->user_account_id, 'reaction' => $reaction->reaction];
        }

        return $out;
    }
}
