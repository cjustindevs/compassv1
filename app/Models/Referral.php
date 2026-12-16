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
    ];

    protected $casts = [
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

    const PRIORITY_EMERGENCY = 'emergency';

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

    public function scopeEmergency($query)
    {
        return $query->where('priority_level', self::PRIORITY_EMERGENCY);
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
     * QA: the Seeker must be notified when a referral is withdrawn. Every path that closes a
     * referral (Seeker withdrawing consent, staff closing it) goes through this hook, so the
     * Seeker always hears about it. Declines already notify the Seeker in ReferralManagementService.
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
            if (! $referral->wasChanged('status') || $referral->status !== self::STATUS_CLOSED) {
                return;
            }
            $seekerUserId = $referral->session?->seeker?->user_account_id;
            $withdrawnBySeeker = $referral->help_seeker_consent === false
                && str_contains(strtolower((string) $referral->closure_notes), 'withdrew');
            if ($seekerUserId) {
                Notification::create([
                    'user_account_id' => $seekerUserId,
                    'notification_type' => 'referral',
                    'title' => $withdrawnBySeeker ? 'Referral withdrawn' : 'Referral closed',
                    'message' => $withdrawnBySeeker
                        ? 'You withdrew referral #'.$referral->id.'. It is now closed and no further professional action will be taken. Peer support, self-help and crisis hotlines are still available.'
                        : 'Referral #'.$referral->id.' was closed by the care team. Open My referrals to see the outcome.',
                    'link' => '/seeker/referrals',
                ]);
            }
            if ($withdrawnBySeeker && $referral->professional?->user_account_id) {
                Notification::create([
                    'user_account_id' => $referral->professional->user_account_id,
                    'notification_type' => 'referral',
                    'title' => 'Referral withdrawn by the Seeker',
                    'message' => 'The Seeker withdrew consent for referral #'.$referral->id.'. Stop further action on this case.',
                    'link' => '/professional/referrals',
                ]);
            }
        });
    }
}
