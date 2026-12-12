<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A message's reactions changed; sent on the session's private channel (seeker and helper only). */
class MessageReactionsUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $sessionId, public int $messageId, public array $reactions) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('session.'.$this->sessionId);
    }

    public function broadcastAs(): string
    {
        return 'MessageReactionsUpdated';
    }

    public function broadcastWith(): array
    {
        return ['message_id' => $this->messageId, 'reactions' => $this->reactions];
    }
}
