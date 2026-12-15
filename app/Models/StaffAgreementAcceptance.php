<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAgreementAcceptance extends Model
{
    protected $fillable = ['user_account_id', 'version', 'accepted_at', 'ip_address', 'user_agent'];

    protected $casts = ['accepted_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id');
    }
}
