<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single-use link an Administrator sends so a staff member can register their own account.
 */
class StaffInvitation extends Model
{
    /** Roles that join COMPASS by invitation. Helpers and Moderators are added by staff inside the system. */
    // Advisers may invite Psychology Professionals only; an Administrator approves those accounts.
    public const ROLES = ['adviser', 'professional', 'admin'];

    /** Hours => label, shown in the Invite staff form. */
    public const EXPIRY_OPTIONS = [24 => '24 hours', 48 => '48 hours', 72 => '72 hours', 168 => '7 days'];

    public const DEFAULT_EXPIRY_HOURS = 48;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'expires_at' => 'datetime',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'revoked_at' => 'datetime',
        'requires_approval' => 'boolean',
    ];

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', self::hashToken($token))->first();
    }

    /** Not accepted and not revoked; may still be expired. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    /** Open and still inside its time limit: the link works. */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->open()->where('expires_at', '>', now());
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    public function isUsable(): bool
    {
        return $this->status() === 'pending';
    }

    public function roleLabel(): string
    {
        return User::ROLE_LABELS[$this->role] ?? $this->role;
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
