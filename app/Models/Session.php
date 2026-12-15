<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Session extends Model
{
    // ── Status flow for the request-support journey ──
    // screening_completed → preferences_set → waiting → helper_assigned → active → completed
    const STATUS_SCREENING_COMPLETED = 'screening_completed';

    const STATUS_PREFERENCES_SET = 'preferences_set';

    const STATUS_WAITING = 'waiting';

    const STATUS_HELPER_ASSIGNED = 'helper_assigned';

    const STATUS_ACTIVE = 'active';

    const STATUS_COMPLETED = 'completed';

    const STATUS_EVALUATED = 'evaluated';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_NO_SHOW = 'no_show';

    const STATUS_SCHEDULED = 'scheduled';

    const STATUS_EMERGENCY = 'emergency';

    const STATUS_PENDING_REVIEW = 'pending_review';

    /**
     * Statuses that count as an in-progress request (not yet started or finished).
     */
    public const PENDING_STATUSES = [
        self::STATUS_SCREENING_COMPLETED,
        self::STATUS_PREFERENCES_SET,
        self::STATUS_WAITING,
        self::STATUS_HELPER_ASSIGNED,
    ];

    public function permitsEmergencySupport(): bool
    {
        return ($this->risk_level === 'emergency' || $this->permitsPrioritySafetySupport())
            && $this->requires_immediate_action
            && ($this->emergencyAlerts()->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)->whereNull('archived_at')->exists()
                || $this->supportEmergencyAlert()->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)->whereNull('archived_at')->exists());
    }

    /** Adviser approval and an active safety-support branch are distinct permissions. */
    public function permitsPeerMatching(): bool
    {
        if ($this->permitsParallelScreeningSupport()) return true;
        if (!in_array($this->risk_level, ['low', 'moderate', 'high', 'emergency'], true)) return false;
        if ($this->permitsEmergencySupport()) return true;
        if ($this->risk_level === 'emergency') return false;

        return (!$this->requires_adviser_review && $this->risk_level !== 'high')
            || $this->peer_support_approved_at !== null;
    }

    public function permitsPrioritySafetySupport(): bool
    {
        return $this->risk_level==='high' && $this->requires_immediate_action
            && $this->screeningResponses()->where('instrument_version',\App\Services\CompactScreening::SINGLE_VERSION)->where('rule_code','single_safety_yes')->exists();
    }

    /** Intake review runs alongside matching; the original answer stays immutable. */
    public function permitsParallelScreeningSupport(): bool
    {
        if ($this->risk_level === 'emergency') return false;
        $original = $this->screeningResponses()->oldest('id')->first();
        return $original?->instrument_version === \App\Services\CompactScreening::SINGLE_VERSION
            && in_array($original->responses['suicidal_thoughts'] ?? null, ['yes', 'prefer_not_to_say'], true);
    }

    /** Unknown is not Low risk: use high-qualified Helpers without relabelling it. */
    public function matchingRiskLevel(): string
    {
        return $this->risk_level ?? 'high';
    }

    public function queuePriorityLevel(): string
    {
        return $this->permitsPrioritySafetySupport() || $this->permitsEmergencySupport()
            ? 'emergency' : $this->matchingRiskLevel();
    }

    public function hasConversation(bool $requireExchange = false): bool
    {
        if (VoiceCall::where('session_id', $this->id)->whereNotNull('connected_at')->exists()) return true;
        $messages = $this->messages()->whereNull('audio_url')->whereRaw("TRIM(message_text) <> ''");
        $seeker = (clone $messages)->where('sender', 'seeker')->where('sender_id', $this->seeker?->user_account_id)->exists();
        $helper = (clone $messages)->where('sender', 'helper')->where('sender_id', $this->helper?->user_account_id)->exists();
        return $requireExchange ? $seeker && $helper : $seeker || $helper;
    }

    public function canRecommendReferral(): bool
    {
        return $this->isReferralEligible() && $this->hasConversation(true);
    }

    public function canReportEmergency(): bool
    {
        return $this->isActive() && $this->helper_accepted_at && $this->hasConversation();
    }

    /**
     * Emergency cases for this chat that are still open: not resolved, closed or archived,
     * and not returned to the Helper as "not an emergency".
     */
    private function openEmergencyCases()
    {
        return EmergencyAlert::query()
            ->where(fn ($query) => $query->where('session_id', $this->id)
                ->when($this->support_emergency_alert_id, fn ($query) => $query->orWhere('id', $this->support_emergency_alert_id)))
            ->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)
            ->whereNull('archived_at')
            ->where(fn ($query) => $query->whereNull('review_decision')->orWhere('review_decision', '!=', 'rejected'));
    }

    /** While an emergency case is open the time limit does not close the chat. */
    public function hasOpenEmergencyCase(): bool
    {
        return $this->exists && $this->openEmergencyCases()->exists();
    }

    /** Until an Adviser acknowledges the emergency, the Helper must stay with the Seeker. */
    public function awaitingEmergencyAcknowledgement(): bool
    {
        return $this->exists && $this->openEmergencyCases()->whereNull('acknowledged_at')->exists();
    }

    public function supportEmergencyAlert()
    {
        return $this->belongsTo(EmergencyAlert::class, 'support_emergency_alert_id');
    }

    protected $table = 'counseling_sessions';

    protected $fillable = [
        'is_test_record', 'duplicate_of_id',
        'match_status',
        'documentation_status',
        'completion_reason',
        'documentation_notified_at',

        'workflow_state',
        'helper_accepted_at',
        'submitted_at',
        'preferred_language',
        'preferred_helper_id',
        'cancelled_at',
        'expired_at',
        'warning_sent_at',
        'last_helper_message_at',
        'no_response_escalated_at',
        'peer_support_approved_at',
        'review_adviser_id',

        'seeker_id',
        'helper_id',
        'moderator_id',
        'queue_request_id',
        'concern_id',
        'concern_ids',
        'scheduled_start',
        'pre_session_brief_expires_at',
        'session_type',
        'voice_consent_obtained',
        'match_method',
        'matched_by',
        'matching_details',
        'session_status',
        'voice_recording_consent',
        'helper_recording_consent_at',
        'risk_level',
        'concern_category',
        'escalation_required',
        'requires_immediate_action',
        'requires_adviser_review',
        'elevated_priority',
        'requires_closer_monitoring',
        'emergency_triggered_at',
        'risk_updated_at',
        'risk_update_reason',
        'risk_updated_by',
        'start_time',
        'end_time',
        'duration',
        'created_date',
        'completion_status',
        'seeker_evaluation_submitted',
        'auto_completed',
        'auto_completed_at',
        'no_show',
        'abandoned',
        'abandoned_at',
        'transcript_verified',
        'transcript_verified_by',
        'transcript_verified_at',
        'transcript_verification_note',
        'transcript_generated_at',
    ];

    protected $casts = [
        'concern_ids' => 'array',
        'documentation_notified_at' => 'datetime',

        'scheduled_start' => 'datetime',
        'pre_session_brief_expires_at' => 'datetime',
        'submitted_at' => 'datetime',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'created_date' => 'datetime',
        'last_helper_message_at' => 'datetime',
        'helper_heartbeat_at' => 'datetime',
        'seeker_heartbeat_at' => 'datetime',
        'no_response_escalated_at' => 'datetime',
        'voice_recording_consent' => 'boolean',
        'helper_recording_consent_at' => 'datetime',
        'voice_consent_obtained' => 'boolean',
        'escalation_required' => 'boolean',
        'requires_immediate_action' => 'boolean',
        'requires_adviser_review' => 'boolean',
        'elevated_priority' => 'boolean',
        'requires_closer_monitoring' => 'boolean',
        'emergency_triggered_at' => 'datetime',
        'risk_updated_at' => 'datetime',
        'duration' => 'integer',
        'seeker_evaluation_submitted' => 'boolean',
        'auto_completed' => 'boolean',
        'auto_completed_at' => 'datetime',
        'no_show' => 'boolean',
        'abandoned' => 'boolean',
        'abandoned_at' => 'datetime',
        'matching_details' => 'array',
        'transcript_verified' => 'boolean',
        'transcript_verified_at' => 'datetime',
        'transcript_generated_at' => 'datetime',
    ];

    public function seeker(): BelongsTo
    {
        return $this->belongsTo(HelpSeeker::class, 'seeker_id', 'id');
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class, 'helper_id', 'id');
    }

    /** The previous Helper the Seeker asked to talk with again (matching tries them first). */
    public function preferredHelper(): BelongsTo
    {
        return $this->belongsTo(Helper::class, 'preferred_helper_id');
    }

    public function reviewAdviser(): BelongsTo
    {
        return $this->belongsTo(Adviser::class, 'review_adviser_id', 'id');
    }

    public function concern(): BelongsTo
    {
        return $this->belongsTo(ConcernCategory::class, 'concern_id', 'id');
    }

    /**
     * Every concern the seeker picked, main concern first, e.g.
     * "Academic Stress, Family Problems". Null when none was recorded.
     */
    public function getConcernLabelAttribute(): ?string
    {
        $label = $this->concernNames();
        // "Others" alone tells staff nothing; show what the Seeker wrote with it.
        if ($label !== null && preg_match('/\bOthers?\b/i', $label)) {
            $other = $this->otherConcernText();
            if ($other !== null) {
                $label = preg_replace_callback('/\b(Others?)\b/i', fn ($match) => $match[1].': '.$other, $label, 1);
            }
        }

        return $label;
    }

    private function concernNames(): ?string
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($this->concern_ids ?? [])))));
        if (count($ids) > 1) {
            static $names = [];
            $missing = array_diff($ids, array_keys($names));
            if ($missing) {
                $names += ConcernCategory::whereIn('id', $missing)->pluck('concern_name', 'id')->all();
            }
            $labels = array_values(array_filter(array_map(fn ($id) => $names[$id] ?? null, $ids)));
            if ($labels) {
                return implode(', ', $labels);
            }
        }

        return $this->concern?->concern_name ?? ($this->concern_category ?: null);
    }

    /** The Seeker's own words for an "Others" concern, from their latest screening answers. */
    private function otherConcernText(): ?string
    {
        if (! $this->exists) {
            return null;
        }
        $responses = $this->relationLoaded('screeningResponses')
            ? $this->screeningResponses->sortByDesc('id')->first()?->responses
            : $this->screeningResponses()->latest('id')->first()?->responses;
        $text = trim((string) ($responses['custom_concern'] ?? ''));

        return $text === '' ? null : \Illuminate\Support\Str::limit($text, 80);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'session_id', 'id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(SessionReport::class, 'session_id', 'id');
    }

    public function callLog(): HasOne
    {
        return $this->hasOne(CallLog::class, 'session_id', 'id');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(HelpSeekerEvaluation::class, 'session_id', 'id');
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(QueueRequest::class, 'queue_request_id', 'id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(IncidentReport::class, 'session_id', 'id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'session_id', 'id');
    }

    public function screeningResponses(): HasMany
    {
        return $this->hasMany(ScreeningResponse::class, 'session_id', 'id');
    }

    public function emergencyAlerts(): HasMany
    {
        return $this->hasMany(EmergencyAlert::class, 'session_id', 'id');
    }

    /** The same outstanding screening/reassessment work shown in Screening reviews. */
    public function scopePendingScreeningReviewForAdviser(Builder $query, int $adviserId): Builder
    {
        return $query->where('review_adviser_id', $adviserId)
            ->where('requires_adviser_review', true)
            ->whereNot('session_status', self::STATUS_CANCELLED)
            ->where(function (Builder $q) {
                $q->where(fn (Builder $pending) => $pending
                    ->where(fn (Builder $state) => $state
                        ->whereIn('workflow_state', ['adviser_review_required', 'emergency_escalated'])
                        ->orWhereHas('emergencyAlerts', fn (Builder $alert) => $alert->whereNotIn('status', ['resolved', 'closed']))
                        ->orWhereHas('screeningResponses', fn (Builder $screening) => $screening
                            ->where('instrument_version', \App\Services\CompactScreening::SINGLE_VERSION)
                            ->whereIn('responses->suicidal_thoughts', ['yes', 'prefer_not_to_say'])))
                    ->whereDoesntHave('screeningResponses', fn (Builder $response) => $response->where('review_status', 'reviewed')))
                    ->orWhereHas('report', fn (Builder $report) => $report
                        ->whereNotNull('reassessment_requested_at')->whereNull('reassessment_reviewed_at'));
            });
    }

    public function scopeForHelper($query, int $helperId)
    {
        return $query->where('helper_id', $helperId);
    }

    public function scopeWithStatus($query, string $status)
    {
        return $query->where('session_status', $status);
    }

    /**
     * The latest in-progress request for a seeker, if any.
     */
    public function scopePendingForSeeker($query, int $seekerId)
    {
        return $query->where('seeker_id', $seekerId)
            ->whereIn('session_status', self::PENDING_STATUSES)
            ->orderByDesc('created_date')
            ->orderByDesc('id');
    }

    public function isPending(): bool
    {
        return in_array($this->session_status, self::PENDING_STATUSES, true);
    }

    public function isCompleted(): bool
    {
        return in_array($this->session_status, [self::STATUS_COMPLETED, self::STATUS_EVALUATED, self::STATUS_CANCELLED], true);
    }

    /**
     * Sessions still awaiting a helper that have sat untouched for 24+ hours.
     */
    public function scopeAbandoned($query)
    {
        return $query->whereIn('session_status', [self::STATUS_PREFERENCES_SET, self::STATUS_WAITING, self::STATUS_HELPER_ASSIGNED])
            ->whereDoesntHave('emergencyAlerts', fn ($q) => $q->whereNotIn('status', ['resolved', 'closed']))
            ->where('created_date', '<', now()->subHours(24));
    }

    /**
     * Mark long-stale pending sessions as cancelled (called on login/flow entry).
     */
    public function scopeMarkAbandoned($query): void
    {
        $query->whereIn('session_status', [self::STATUS_PREFERENCES_SET, self::STATUS_WAITING, self::STATUS_HELPER_ASSIGNED])
            ->whereDoesntHave('emergencyAlerts', fn ($q) => $q->whereNotIn('status', ['resolved', 'closed']))
            ->where('created_date', '<', now()->subHours(24))
            ->update([
                'session_status' => self::STATUS_CANCELLED,
                'completion_status' => 'cancelled',
                'end_time' => now(),
            ]);
    }

    public function isWaitingForHelper(): bool
    {
        return $this->session_status === self::STATUS_WAITING;
    }

    public function isHelperAssigned(): bool
    {
        return $this->session_status === self::STATUS_HELPER_ASSIGNED;
    }

    public function isActive(): bool
    {
        return $this->session_status === self::STATUS_ACTIVE;
    }

    /**
     * Whether a helper may raise a referral recommendation for this session.
     *
     * A recommendation is valid while the session is live and after it has
     * concluded (completed or evaluated), because the helper may only notice
     * the need for professional support while documenting the outcome.
     * Cancelled sessions are excluded: the seeker withdrew, so no referral
     * should be created on their behalf.
     */
    public function isReferralEligible(): bool
    {
        return in_array($this->session_status, [
            self::STATUS_ACTIVE,
            self::STATUS_COMPLETED,
            self::STATUS_EVALUATED,
        ], true);
    }

    public function getStatusLabelAttribute(): string
    {
        $labels = [
            'screening_completed' => 'Screening Done',
            'preferences_set' => 'Awaiting Helper',
            'waiting' => 'In Queue',
            'helper_assigned' => 'Helper Assigned',
            'active' => 'Active',
            'completed' => 'Completed',
            'evaluated' => 'Evaluated',
            'cancelled' => 'Cancelled',
            'no_show' => 'No Show',
            'scheduled' => 'Scheduled',
            'emergency' => 'Emergency',
            'pending_review' => 'Pending Review',
        ];

        return $labels[$this->session_status] ?? ucfirst(str_replace('_', ' ', $this->session_status));
    }

    public function getReferenceNumberAttribute(): string
    {
        return 'R-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getModeLabelAttribute(): string
    {
        return $this->session_type === 'voice' ? 'Voice' : 'Chat';
    }
}
