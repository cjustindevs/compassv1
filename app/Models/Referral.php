<?php

namespace App\Models;

use App\Services\IdentityVaultService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Referral extends Model
{
    public function scopeForAdviser($query, int $adviserId)
    {
        return $query->where(fn ($q) => $q->where('adviser_id', $adviserId)
            ->orWhereHas('helper', fn ($helper) => $helper->where('adviser_id', $adviserId))
            ->orWhere(fn ($unassigned) => $unassigned->whereNull('adviser_id')
                ->whereHas('session', fn ($session) => $session->where('review_adviser_id', $adviserId))));
    }

    public function scopeProfessionalAuthorized($query)
    {
        // Concluded work stays readable so a closed case does not disappear
        // from the professional's history; writes are still blocked separately.
        return $query->whereNotNull('approved_at')->where('help_seeker_consent', true)->whereIn('status', array_merge(
            [self::STATUS_PENDING_PROFESSIONAL],
            self::ACTIVE_STATUSES,
            self::COMPLETED_STATUSES,
        ));
    }

    public function releaseIdentity(): void
    {
        app(IdentityVaultService::class)->releaseForReferral($this);
    }

    /** Encrypted token for links (route parameter), so referral numbers cannot be guessed from a URL. Never shown as text. */
    public function getCaseReferenceAttribute(): string
    {
        return bin2hex(Crypt::encryptString((string) $this->id));
    }

    /** Readable case reference shown on screen, e.g. CASE-0036. */
    public function getCaseLabelAttribute(): string
    {
        return 'CASE-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    protected $table = 'referrals';

    protected $fillable = [
        'seeker_reminded_at', 'seeker_no_answer_at', 'seeker_wait_reset_at',
        'session_id',
        'helper_id',
        'moderator_id',
        'adviser_id',
        'professional_id',
        'planned_professional_id',
        'seeker_history_shared_at',
        'priority_level',
        'help_seeker_consent',
        'identity_disclosed',
        'referral_reason',
        'referral_date',
        'reviewed_at',
        'review_notes',
        'approved_at',
        'declined_at',
        'consent_requested_at',
        'consent_obtained_at',
        'consent_declined_at',
        'professional_notified_at',
        'accepted_at',
        'outcome',
        'follow_up_required',
        'follow_up_notes',
        'completed_at',
        'status',
        'closed_date',
        'closure_notes',
        'decline_reason',
        'withdrawn_at',
        'withdrawal_reviewed_at',
        'withdrawal_reviewed_by',
        'withdrawal_review_outcome',
        'withdrawal_review_notes',
        'withdrawal_reminded_at',
    ];

    protected $casts = [
        'seeker_reminded_at' => 'datetime', 'seeker_no_answer_at' => 'datetime', 'seeker_wait_reset_at' => 'datetime',
        'recommendation_form' => 'encrypted:array',
        'referral_date' => 'datetime',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
        'declined_at' => 'datetime',
        'consent_requested_at' => 'datetime',
        'consent_obtained_at' => 'datetime',
        'consent_declined_at' => 'datetime',
        'professional_notified_at' => 'datetime',
        'accepted_at' => 'datetime',
        'completed_at' => 'datetime',
        'seeker_history_shared_at' => 'datetime',
        'closed_date' => 'datetime',
        'stage_started_at' => 'datetime',
        'aging_reminded_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'withdrawal_reviewed_at' => 'datetime',
        'withdrawal_reminded_at' => 'datetime',
        'withdrawal_review_notes' => 'encrypted',
        'help_seeker_consent' => 'boolean',
        'identity_disclosed' => 'boolean',
        'follow_up_required' => 'boolean',
    ];

    // Status constants
    const STATUS_PENDING_ADVISER = 'pending_adviser';

    // Raised when a recommendation exists but no Adviser could be resolved, so
    // a Moderator/Administrator must complete the assignment.
    const STATUS_PENDING_ADVISER_ASSIGNMENT = 'pending_adviser_assignment';

    const STATUS_PENDING_CONSENT = 'pending_consent';

    const STATUS_CONSENT_REQUESTED = 'consent_requested';

    const STATUS_PENDING_PROFESSIONAL = 'pending_professional';

    const STATUS_ACCEPTED = 'accepted';

    const STATUS_IN_PROGRESS = 'in_progress';

    const STATUS_DECLINED = 'declined';

    const STATUS_COMPLETED = 'completed';

    const STATUS_CLOSED = 'closed';

    const STATUS_NO_PROFESSIONAL_AVAILABLE = 'no_professional_available';

    // The Seeker withdrew an urgent referral: a Professional or Moderator checks on their
    // safety before it becomes "withdrawn".
    const STATUS_WITHDRAWAL_REVIEW = 'withdrawal_review';

    // Withdrawn by Seeker. Only the referral ID and dates stay visible in history.
    const STATUS_WITHDRAWN = 'withdrawn';

    const WITHDRAWN_STATUSES = [self::STATUS_WITHDRAWAL_REVIEW, self::STATUS_WITHDRAWN];

    /**
     * Every status the referrals table accepts, in workflow order. Filters,
     * dropdowns and label maps must read from this so a newly added status
     * cannot be silently missing from a report or an admin filter.
     */
    const STATUSES = [
        self::STATUS_PENDING_ADVISER,
        self::STATUS_PENDING_ADVISER_ASSIGNMENT,
        self::STATUS_PENDING_CONSENT,
        self::STATUS_CONSENT_REQUESTED,
        self::STATUS_PENDING_PROFESSIONAL,
        self::STATUS_NO_PROFESSIONAL_AVAILABLE,
        self::STATUS_ACCEPTED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CLOSED,
        self::STATUS_DECLINED,
        self::STATUS_WITHDRAWAL_REVIEW,
        self::STATUS_WITHDRAWN,
    ];

    // Statuses treated as an "active case" for the professional
    const ACTIVE_STATUSES = [
        self::STATUS_ACCEPTED,
        self::STATUS_IN_PROGRESS,
    ];

    // Statuses treated as finished work. A professional keeps read access to
    // these so a closed case does not vanish from their history.
    const COMPLETED_STATUSES = [
        self::STATUS_COMPLETED,
        self::STATUS_CLOSED,
    ];

    // Priority constants
    const PRIORITY_LOW = 'low';

    const PRIORITY_MODERATE = 'moderate';

    const PRIORITY_HIGH = 'high';

    // Kept only for referrals stored before the Dec 23 clean-up; shown and handled as Urgent.
    // "Emergency" belongs to the session and its emergency case, not to a referral.
    const PRIORITY_EMERGENCY = 'emergency';

    /** One urgency scale for every referral (panel, Dec 23): Routine, Priority, Urgent. */
    const URGENCY = [
        'routine' => self::PRIORITY_LOW,
        'priority' => self::PRIORITY_MODERATE,
        'urgent' => self::PRIORITY_HIGH,
    ];

    const PRIORITY_LABELS = [
        self::PRIORITY_LOW => 'Routine',
        self::PRIORITY_MODERATE => 'Priority',
        self::PRIORITY_HIGH => 'Urgent',
        self::PRIORITY_EMERGENCY => 'Urgent',
    ];

    public static function priorityLabel(?string $priority): string
    {
        return self::PRIORITY_LABELS[$priority] ?? 'Routine';
    }

    /** A stored priority, an urgency word (routine/priority/urgent) or a risk level, as one of low/moderate/high. */
    public static function normalisePriority(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : $value;

        return match (true) {
            isset(self::URGENCY[$value]) => self::URGENCY[$value],
            in_array($value, [self::PRIORITY_HIGH, self::PRIORITY_EMERGENCY], true) => self::PRIORITY_HIGH,
            $value === self::PRIORITY_MODERATE => self::PRIORITY_MODERATE,
            default => self::PRIORITY_LOW,
        };
    }

    public function isUrgent(): bool
    {
        return in_array($this->priority_level, [self::PRIORITY_HIGH, self::PRIORITY_EMERGENCY], true);
    }

    public function getPriorityLabelAttribute(): string
    {
        return self::priorityLabel($this->priority_level);
    }

    // Relationships
    public function hasPendingCompletion(): bool
    {
        $report = $this->completionReviews()->latest('id')->first();

        return $report && $report->review_status === 'pending' && $report->professional_id === $this->professional_id;
    }

    public function completionReviews()
    {
        return $this->hasMany(ReferralCompletionReview::class);
    }

    public function appointments()
    {
        return $this->hasMany(ReferralAppointment::class)->latest('id');
    }

    /** Times the Seeker asked for from the Professional's weekly hours (Dec 23). */
    public function appointmentRequests()
    {
        return $this->hasMany(AppointmentRequest::class)->latest('id');
    }

    /** Professional and Seeker messages (Dec 23). Only those two read them. */
    public function messages()
    {
        return $this->hasMany(ReferralMessage::class)->orderBy('id');
    }

    public function session()
    {
        return $this->belongsTo(Session::class, 'session_id', 'id');
    }

    public function helper()
    {
        return $this->belongsTo(Helper::class, 'helper_id', 'id');
    }

    public function adviser()
    {
        return $this->belongsTo(Adviser::class, 'adviser_id', 'id');
    }

    public function professional()
    {
        return $this->belongsTo(PsychologyProfessional::class, 'professional_id', 'id');
    }

    /** The Professional the Adviser chose at approval; the referral is sent to them once the Seeker shares contact details. */
    public function plannedProfessional()
    {
        return $this->belongsTo(PsychologyProfessional::class, 'planned_professional_id', 'id');
    }

    public function moderator()
    {
        return $this->belongsTo(Moderator::class, 'moderator_id', 'id');
    }

    public function professionalNotes()
    {
        return $this->hasMany(ProfessionalNote::class, 'referral_id', 'id')->latest();
    }

    public function consentRecords()
    {
        return $this->hasMany(ConsentRecord::class, 'referral_id', 'id');
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->whereIn('status', [self::STATUS_PENDING_ADVISER, self::STATUS_PENDING_CONSENT, self::STATUS_PENDING_PROFESSIONAL]);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_ACCEPTED);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeUrgent($query)
    {
        return $query->whereIn('priority_level', [self::PRIORITY_HIGH, self::PRIORITY_EMERGENCY]);
    }

    /** Urgent referrals first, then the oldest. */
    public function scopeUrgentFirst($query)
    {
        return $query->orderByRaw("CASE WHEN priority_level IN ('high', 'emergency') THEN 0 ELSE 1 END");
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_ADVISER, self::STATUS_PENDING_CONSENT, self::STATUS_PENDING_PROFESSIONAL], true);
    }

    /**
     * Stages where the referral is still open for the Seeker. While one exists
     * general consent cannot be withdrawn, and the Seeker can withdraw the
     * referral itself at any of these stages.
     */
    public const SEEKER_WITHDRAWABLE = [
        self::STATUS_PENDING_ADVISER, self::STATUS_PENDING_ADVISER_ASSIGNMENT, self::STATUS_CONSENT_REQUESTED,
        self::STATUS_PENDING_CONSENT, self::STATUS_PENDING_PROFESSIONAL, self::STATUS_NO_PROFESSIONAL_AVAILABLE,
        self::STATUS_ACCEPTED, self::STATUS_IN_PROGRESS,
    ];

    public function seekerCanWithdraw(): bool
    {
        return in_array($this->status, self::SEEKER_WITHDRAWABLE, true);
    }

    /** Withdrawn by the Seeker, or waiting for the safety review that comes before it. */
    public function isWithdrawn(): bool
    {
        return in_array($this->status, self::WITHDRAWN_STATUSES, true);
    }

    public function awaitingWithdrawalReview(): bool
    {
        return $this->status === self::STATUS_WITHDRAWAL_REVIEW;
    }

    /** An urgent referral (or one whose session has an open emergency case) gets a safety review before it closes. */
    public function needsSafetyReviewOnWithdrawal(): bool
    {
        return $this->isUrgent() || (bool) $this->session?->hasOpenEmergencyCase();
    }

    public function scopeWithdrawn($query)
    {
        return $query->whereIn('status', self::WITHDRAWN_STATUSES);
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_WITHDRAWN => 'Withdrawn by Seeker',
            self::STATUS_WITHDRAWAL_REVIEW => 'Withdrawal requested – safety review',
            self::STATUS_NO_PROFESSIONAL_AVAILABLE => 'No Professional available',
            default => ucwords(str_replace('_', ' ', (string) $status)),
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING_ADVISER,
            self::STATUS_PENDING_CONSENT,
            self::STATUS_CONSENT_REQUESTED,
            self::STATUS_PENDING_PROFESSIONAL,
            self::STATUS_NO_PROFESSIONAL_AVAILABLE,
            self::STATUS_ACCEPTED,
            self::STATUS_IN_PROGRESS,
        ], true);
    }

    /**
     * A seeker may store identity details and an adviser may authorize release
     * only after approval, with recorded consent, and while the referral is open.
     */
    public function canProvideIdentity(): bool
    {
        return (bool) $this->approved_at && (bool) $this->help_seeker_consent && $this->isOpen();
    }

    public function isCompleted(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CLOSED], true);
    }

    /**
     * QA: the Seeker must be notified when staff close a referral. Every path that closes one
     * goes through this hook, so the Seeker always hears about it. A Seeker's own withdrawal is
     * notified by ReferralWithdrawal. Declines already notify the Seeker in ReferralManagementService.
     */
    protected static function booted(): void
    {
        // Referral Aging: remember when the referral entered its current stage. Handing a waiting
        // referral to a different Professional is a new stage too: the new Professional's clock starts now.
        static::saving(function (Referral $referral) {
            $newProfessional = $referral->status === self::STATUS_PENDING_PROFESSIONAL && $referral->professional_id && $referral->isDirty('professional_id');
            if (! $referral->exists || $referral->isDirty('status') || $newProfessional) {
                $referral->stage_started_at = now();
            }
        });

        static::updated(function (Referral $referral) {
            // An urgent referral finishing can complete its emergency case.
            if ($referral->wasChanged('status') && in_array($referral->status, \App\Services\CaseResolution::FINISHED_REFERRAL, true)) {
                app(\App\Services\CaseResolution::class)->syncSession($referral->session_id);
            }
            if (! $referral->wasChanged('status') || $referral->status !== self::STATUS_CLOSED) {
                return;
            }
            // A Seeker's withdrawal has its own status and notices (ReferralWithdrawal).
            $seekerUserId = $referral->session?->seeker?->user_account_id;
            if ($seekerUserId) {
                Notification::create([
                    'user_account_id' => $seekerUserId,
                    'notification_type' => 'referral',
                    'title' => 'Referral closed',
                    'message' => 'Referral #'.$referral->id.' was closed by the care team. Open My referrals to see the outcome.',
                    'link' => '/seeker/referrals',
                ]);
            }
        });
    }
}
