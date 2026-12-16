<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One accept or decline of the staff confidentiality agreement. */
class StaffAgreementDecision extends Model
{
    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    protected $fillable = ['user_account_id', 'version', 'decision', 'reason', 'decided_at', 'ip_address', 'user_agent'];

    protected $casts = ['decided_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id');
    }
}
