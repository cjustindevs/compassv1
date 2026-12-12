<?php

namespace App\Support;

/**
 * The P-DAF chat reactions. Keep in step with resources/js/chat-reaction-list.js and
 * resources/views/partials/chat-reactions-sprite.blade.php (the faces).
 */
final class ChatReactions
{
    public const IDS = [
        'support', 'hug', 'hear', 'with', 'care', 'ribbon',
        'strong', 'proud', 'clap', 'wow', 'hope', 'idea',
        'thanks', 'love', 'joy', 'aww',
        'sad', 'cry', 'worried', 'ohno', 'tired', 'relieved', 'calm', 'thinking',
    ];
}
