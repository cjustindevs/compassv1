<?php

namespace App\Services;

use App\Models\Session;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived "is typing" signal kept on the server, so the other person
 * sees it through polling even when live updates (Reverb) are not running.
 */
class ChatTyping
{
    public const SECONDS = 6;

    public function set(Session $session, User $user, bool $typing): void
    {
        $key = $this->key($session->id, $user->role);
        $typing && $session->isActive() ? Cache::put($key, true, self::SECONDS) : Cache::forget($key);
    }

    public function clear(int $sessionId, string $role): void
    {
        Cache::forget($this->key($sessionId, $role));
    }

    public function peerTyping(Session $session, User $user): bool
    {
        return $session->isActive() && Cache::has($this->key($session->id, $user->role === 'helper' ? 'seeker' : 'helper'));
    }

    private function key(int $sessionId, ?string $role): string
    {
        return 'chat-typing:'.$sessionId.':'.($role === 'helper' ? 'helper' : 'seeker');
    }
}
