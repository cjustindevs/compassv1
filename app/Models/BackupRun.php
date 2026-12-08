<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupRun extends Model
{
    public const KINDS = [
        'scheduled' => 'Automatic backup',
        'download' => 'Downloaded backup',
        'pre_restore' => 'Copy made before a restore',
        'restore' => 'Restore',
    ];

    protected $fillable = ['kind', 'status', 'disk', 'path', 'size_bytes', 'failure', 'details', 'user_id', 'started_at', 'finished_at'];

    protected $casts = ['details' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'size_bytes' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    /** A stored file an Administrator can download again (automatic and pre-restore copies). */
    public function isStoredFile(): bool
    {
        return $this->status === 'completed' && $this->disk !== null && $this->path !== null && in_array($this->kind, ['scheduled', 'pre_restore'], true);
    }
}
