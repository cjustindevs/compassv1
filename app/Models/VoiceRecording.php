<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One unbroken recording of a voice call, stored as encrypted pieces on the recordings disk. */
class VoiceRecording extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['disk', 'directory'];

    protected $casts = [
        'session_id' => 'integer', 'recorded_by_user_id' => 'integer', 'segment' => 'integer',
        'chunk_count' => 'integer', 'bytes' => 'integer',
        'started_at' => 'datetime', 'last_chunk_at' => 'datetime', 'ended_at' => 'datetime',
        'expires_at' => 'datetime', 'deleted_at' => 'datetime',
    ];

    public function chunks(): HasMany
    {
        return $this->hasMany(VoiceRecordingChunk::class, 'recording_id')->orderBy('seq');
    }

    /** Recordings whose audio still exists. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('deleted_at')->where('chunk_count', '>', 0);
    }

    public function chunkPath(int $seq): string
    {
        return $this->directory.'/'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT).'.bin';
    }

    /** Length in seconds, measured from the first piece to the last one received. */
    public function durationSeconds(): ?int
    {
        if (! $this->started_at || ! $this->last_chunk_at) {
            return null;
        }

        return (int) abs($this->last_chunk_at->diffInSeconds($this->started_at));
    }
}
