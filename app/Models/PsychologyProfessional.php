<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PsychologyProfessional extends Model
{
    protected $table = 'psychology_professionals';

    protected $fillable = [
        'user_account_id',
        'first_name',
        'last_name',
        'email',
        'specialization',
        'license_number',
        'phone',
        'is_available',
        'weekly_availability',
        'max_caseload',
    ];

    protected $casts = [
        'is_available' => 'boolean',
        'weekly_availability' => 'array',
        'max_caseload' => 'integer',
    ];

    /** Days used for weekly hours, Monday first. */
    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    /** Referrals that take up a place in the caseload: waiting for an answer, accepted or ongoing. */
    public function openCaseload(): int
    {
        return $this->referrals()->whereIn('status', [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS])->count();
    }

    public function isFull(): bool
    {
        return $this->max_caseload !== null && $this->max_caseload > 0 && $this->openCaseload() >= $this->max_caseload;
    }

    /** "3 of 5 Seekers", or "3 Seekers" when there is no limit. */
    public function caseloadLabel(): string
    {
        $open = $this->openCaseload();

        return $this->max_caseload ? $open.' of '.$this->max_caseload.' Seekers' : $open.' '.($open === 1 ? 'Seeker' : 'Seekers');
    }

    /** Short weekly hours, e.g. "Mon 9:00 AM–5:00 PM, Wed 1:00 PM–4:00 PM"; null when not set. */
    public function availabilitySummary(): ?string
    {
        $parts = [];
        foreach (self::DAYS as $key => $day) {
            $slot = $this->weekly_availability[$key] ?? null;
            if (! empty($slot['start']) && ! empty($slot['end'])) {
                $parts[] = substr($day, 0, 3).' '.\Illuminate\Support\Carbon::createFromFormat('H:i', $slot['start'])->format('g:i A').'–'.\Illuminate\Support\Carbon::createFromFormat('H:i', $slot['end'])->format('g:i A');
            }
        }

        return $parts ? implode(', ', $parts) : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id', 'id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'professional_id', 'id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ProfessionalNote::class, 'professional_id', 'id');
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? '')) ?: ($this->email ?? 'Professional');
    }

    public function getTitleAttribute(): string
    {
        $name = trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));

        return $name ? 'Dr. ' . $name : ($this->email ?? 'Professional');
    }

    public function getInitialsAttribute(): string
    {
        return strtoupper(
            mb_substr($this->first_name ?? '', 0, 1) . mb_substr($this->last_name ?? '', 0, 1)
        ) ?: 'PR';
    }
}
