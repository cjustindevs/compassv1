<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Seeker's request for one of the Professional's open times. The Professional approves or declines it. */
class AppointmentRequest extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';
    public const CANCELLED = 'cancelled';

    public const LABELS = [self::PENDING => 'Waiting for the Professional', self::APPROVED => 'Approved', self::DECLINED => 'Declined', self::CANCELLED => 'Cancelled'];

    protected $fillable = ['referral_id', 'professional_id', 'starts_at', 'ends_at', 'status', 'seeker_note', 'decided_by', 'decided_at', 'decline_reason',
        'appointment_id', 'active_referral_id', 'active_slot_key'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'decided_at' => 'datetime'];

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(PsychologyProfessional::class, 'professional_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? ucfirst($this->status);
    }

    public static function slotKey(int $professionalId, \DateTimeInterface $start): string
    {
        return $professionalId.'|'.\Illuminate\Support\Carbon::instance($start)->utc()->format('Y-m-d H:i');
    }
}
