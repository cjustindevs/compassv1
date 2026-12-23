<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyAlert extends Model
{
    protected $fillable = [
        'seeker_id',
        'session_id',
        'adviser_id',
        'referral_id',
        'alert_type',
        'risk_level',
        'triggered_at',
        'triggered_by',
        'trigger_reason',
        'status',
        'notification_sent',
        'adviser_notified',
        'professional_referred',
        'adviser_notified_at',
        'notification_sent_at',
        'professional_referred_at',
        'resolved_at',
        'resolution_notes',
        'resolution_outcome',
    ];

    protected $casts = [
        'triggered_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'adviser_notified_at' => 'datetime',
        'notification_sent_at' => 'datetime',
        'professional_referred_at' => 'datetime',
        'resolved_at' => 'datetime',
        'case_resolved_at' => 'datetime',
        'notification_sent' => 'boolean',
        'adviser_notified' => 'boolean',
        'professional_referred' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $alert) {
            if ($alert->wasChanged('status') && in_array($alert->status, ['resolved', 'closed'], true)) {
                $alert->synchronizeIncidentResolution();
                app(\App\Services\CaseResolution::class)->sync($alert);
            }
        });
    }

    public function synchronizeIncidentResolution(): void
    {
        if (! $this->session_id || ! in_array($this->status, ['resolved', 'closed'], true)) {
            return;
        }
        if (self::where('session_id', $this->session_id)->whereNotIn('status', ['resolved', 'closed'])->exists()) {
            return;
        }
        IncidentReport::where('session_id', $this->session_id)
            ->whereIn('incident_category', ['emergency_flag', 'classification_emergency'])
            ->whereIn('status', ['open', 'under_review', 'escalated'])
            ->update(['status' => 'resolved', 'resolved_at' => $this->resolved_at ?? now(),
                'resolved_by' => auth()->id(), 'resolution_summary' => $this->resolution_notes]);
    }

    public function seeker(): BelongsTo
    {
        return $this->belongsTo(HelpSeeker::class, 'seeker_id', 'id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id', 'id');
    }

    public function adviser(): BelongsTo
    {
        return $this->belongsTo(Adviser::class, 'adviser_id', 'id');
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class, 'referral_id', 'id');
    }

    public function chatIncidents()
    {
        return $this->hasMany(IncidentReport::class, 'emergency_alert_id');
    }

    /** Every active emergency is visible for Adviser coordination; private history stays assigned. */
    public function scopeVisibleForAdviser(Builder $query, int $adviserId): Builder
    {
        return $query->where(fn ($q) => $q->where('adviser_id', $adviserId)
            ->orWhereHas('session.helper', fn ($h) => $h->where('adviser_id', $adviserId))
            ->orWhere(fn ($open) => $open->whereNotIn('status', ['resolved', 'closed'])->whereNull('archived_at')));
    }

    public function scopeActiveForAdviser(Builder $query, int $adviserId): Builder
    {
        return $query->visibleForAdviser($adviserId)->whereNotIn('status', ['resolved', 'closed']);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->where('status', 'resolved');
    }
}
