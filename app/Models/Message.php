<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $table = 'messages';

    /** A sent message ends that person's "is typing" signal. */
    protected static function booted(): void
    {
        static::created(fn (Message $message) => app(\App\Services\ChatTyping::class)->clear((int) $message->session_id, (string) $message->sender));
    }

    protected $fillable = [
        'session_id',
        'sender_id',
        'sender',
        'message_text',
        'transcript',
        'is_transcript',
        'transcript_generated_at',
        'transcript_verified_by',
        'transcript_verified_at',
        'audio_url',
        'voice_consent_obtained',
        'voice_consent_obtained_at',
        'sent_datetime',
        'is_reviewed',
    ];

    protected $casts = [
        'sent_datetime' => 'datetime',
        'transcript_generated_at' => 'datetime',
        'transcript_verified_at' => 'datetime',
        'voice_consent_obtained_at' => 'datetime',
        'is_transcript' => 'boolean',
        'voice_consent_obtained' => 'boolean',
        'is_reviewed' => 'boolean',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id', 'id');
    }

    public function reactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id', 'id');
    }

    public function transcriptVerifier(): BelongsTo
    {
        return $this->belongsTo(Adviser::class, 'transcript_verified_by', 'id');
    }

    public function scopeInSession($query, int $sessionId)
    {
        return $query->where('session_id', $sessionId);
    }

    public function scopeOrderBySent($query)
    {
        return $query->orderBy('sent_datetime', 'asc')->orderBy('id', 'asc');
    }

    public function scopeFrom($query, string $sender)
    {
        return $query->where('sender', $sender);
    }

    public function getTimeFormattedAttribute(): string
    {
        return $this->sent_datetime
            ? $this->sent_datetime->copy()->timezone('Asia/Manila')->format('h:i A')
            : now('Asia/Manila')->format('h:i A');
    }

    public function getDateFormattedAttribute(): string
    {
        return $this->sent_datetime
            ? $this->sent_datetime->copy()->timezone('Asia/Manila')->format('M d, Y')
            : now('Asia/Manila')->format('M d, Y');
    }

    public function getIsHelperAttribute(): bool
    {
        return $this->sender === 'helper';
    }

    public function getSenderRoleAttribute(): string
    {
        return $this->is_helper ? 'helper' : 'seeker';
    }

    public function getSenderTypeAttribute(): string
    {
        return $this->sender_role;
    }

    public function getMessageAttribute(): string
    {
        return (string) $this->message_text;
    }

    public function getSentAtAttribute()
    {
        return $this->sent_datetime;
    }

    public function markAsTranscript(?string $transcriptText = null): void
    {
        $this->is_transcript = true;
        $this->transcript = $transcriptText ?: $this->message_text;
        $this->transcript_generated_at = now();
        $this->save();
    }

    public function verifyTranscript(int $adviserId): void
    {
        $this->transcript_verified_by = $adviserId;
        $this->transcript_verified_at = now();
        $this->save();
    }

    public function isTranscriptVerified(): bool
    {
        return $this->transcript_verified_at !== null;
    }

    /**
     * Human-friendly sender label (seeker alias / helper full name).
     */
    public function senderName(): string
    {
        // A Moderator continuing the chat writes on the Helper's side, under the Helper's name (Dec 23).
        if ($this->is_helper) {
            return $this->session?->helper?->public_alias ?: ($this->senderUser?->role === 'helper' ? $this->senderUser->displayName() : 'Peer Helper');
        }
        if ($this->senderUser) {
            return $this->senderUser->displayName();
        }

        return $this->session?->seeker?->generated_alias ?: 'Seeker';
    }

    /** The sender id chat pages receive: a Moderator's message on the Helper's side carries the Helper's account. */
    public function publicSenderId(): ?int
    {
        if ($this->is_helper && $this->takenOver()) {
            return $this->session?->helper?->user_account_id;
        }

        return $this->sender_id;
    }

    /** True when someone other than the session's Helper wrote this Helper-side message (a Moderator takeover). */
    public function takenOver(): bool
    {
        $helperUserId = $this->session?->helper?->user_account_id;

        return $this->is_helper && $this->sender_id && $helperUserId && (int) $this->sender_id !== (int) $helperUserId;
    }

    /** For staff pages only: who really wrote it. */
    public function staffSenderLabel(): string
    {
        if ($this->takenOver()) {
            return ($this->senderUser?->moderator?->full_name ?? 'Moderator').' (Moderator, for '.($this->session?->helper?->full_name ?? 'the Helper').')';
        }

        return $this->is_helper ? ($this->session?->helper?->full_name ?? 'Helper') : ($this->session?->seeker?->generated_alias ?? 'Seeker');
    }
}
