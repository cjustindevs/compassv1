<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoiceRecordingChunk extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['seq' => 'integer', 'bytes' => 'integer'];
}
