<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Helper extends Model
{
    public ?string $assignmentReason = null;
    public function save(array $options = [])
    {
        if (!$this->isDirty('adviser_id') || !\Illuminate\Support\Facades\Schema::hasTable('adviser_helper_assignments')) return parent::save($options);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($options) {
            $before=$this->getOriginal('adviser_id'); $target=$this->adviser_id;
            Adviser::whereIn('id',array_filter([$before,$target]))->orderBy('id')->lockForUpdate()->get();
            if($this->exists) {
                $actual=\Illuminate\Support\Facades\DB::table('helpers')->where('id',$this->id)->lockForUpdate()->value('adviser_id');
                abort_unless($actual==$before,409,'Supervision changed. Reload before trying again.');
            }
            if($target && self::where('adviser_id',$target)->when($this->exists,fn($q)=>$q->where('id','!=',$this->id))->count() >= \App\Support\ProgramRules::helpersPerAdviser()) throw \Illuminate\Validation\ValidationException::withMessages(['adviser_id'=>'Adviser capacity is '.\App\Support\ProgramRules::helpersPerAdviser().' Helpers.']);
            $saved=parent::save($options);
            $history=\Illuminate\Support\Facades\DB::table('adviser_helper_assignments')->where('helper_id',$this->id)->whereNull('ended_at');
            $reason=$this->assignmentReason ?? 'Initial account provisioning or authorized assignment';
            $actorId=auth()->id();
            if($before && !$history->exists()) \Illuminate\Support\Facades\DB::table('adviser_helper_assignments')->insert(['helper_id'=>$this->id,'adviser_id'=>$before,'started_at'=>null,'ended_at'=>now(),'reason'=>'Legacy relationship; original start unknown','actor_id'=>$actorId,'created_at'=>now()]);
            $history->update(['ended_at'=>now(),'reason'=>$reason,'actor_id'=>$actorId]);
            if($target) \Illuminate\Support\Facades\DB::table('adviser_helper_assignments')->insert(['helper_id'=>$this->id,'adviser_id'=>$target,'actor_id'=>$actorId,'started_at'=>now(),'reason'=>$reason,'created_at'=>now()]);
            \App\Services\SupportAudit::record('supervision_relationship_changed',$this,['previous_adviser_id'=>$before,'adviser_id'=>$target,'reason'=>$reason]);
            return $saved;
        },3);
    }

    public function getPublicAliasAttribute(): string
    {
        return 'Peer Helper ' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    protected $table = 'helpers';

    public ?float $matching_score = null;

    public ?array $matching_details = null;

    /** Student IDs are compared without spaces and case: " 2021-00123 " and "2021-00123" are the same. */
    public const STUDENT_ID_RULE = ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'];

    public static function normalizeStudentId(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($value)));
    }

    /** The existing Helper with this first and last name (spacing and capital letters ignored), if any. */
    public static function withSameName(string $firstName, string $lastName): ?self
    {
        $clean = fn (string $value) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));

        return static::query()->whereRaw('LOWER(TRIM(first_name)) = ?', [$clean($firstName)])
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [$clean($lastName)])->first();
    }

    public static function studentIdTaken(string $studentId, ?int $exceptHelperId = null): bool
    {
        return static::query()->whereRaw('UPPER(student_id) = ?', [static::normalizeStudentId($studentId)])
            ->when($exceptHelperId, fn ($q) => $q->whereKeyNot($exceptHelperId))->exists();
    }

    protected $fillable = [
        'student_id',
        'verification_status',
        'verified_by',
        'verified_at',
        'verification_expires_at',
        'training_verified',
        'qualification_evidence',
        'verification_document_path',
        'verification_document_name',
        'verification_document_mime',
        'verification_document_uploaded_at',
        'schedule_document_path',
        'schedule_document_name',
        'schedule_document_mime',
        'schedule_document_uploaded_at',
        'declared_specializations',

        'user_account_id',
        'adviser_id',
        'first_name',
        'last_name',
        'email',
        'status',
        'competency_level',
        'competency_score',
        'competency_risk_level',
        'availability',
        'available_since',
        'break_started_at',
        'is_ready',
        'last_readiness_at',
        'max_concurrent_sessions',
        'active_sessions_count',
        'total_sessions_handled',
        'current_shift_sessions',
        'feedback_count',
        'avg_rating',
        'specializations',
        'specialties',
        'bio',
        'phone',
        'preferred_language',
        'languages',
        'timezone',
        'default_shift_start',
        'default_shift_end',
        'is_under_review',
        'review_reason',
        'non_response_count',
    ];

    protected $casts = [
        'verified_at'=>'datetime',
        'verification_document_uploaded_at'=>'datetime', 'schedule_document_uploaded_at'=>'datetime',
        'verification_expires_at'=>'datetime',
        'training_verified'=>'boolean',

        'competency_level' => 'integer',
        'competency_score' => 'decimal:2',
        'competency_risk_level' => 'integer',
        'max_concurrent_sessions' => 'integer',
        'active_sessions_count' => 'integer',
        'total_sessions_handled' => 'integer',
        'current_shift_sessions' => 'integer',
        'feedback_count' => 'integer',
        'avg_rating' => 'decimal:2',
        'available_since' => 'datetime',
        'break_started_at' => 'datetime',
        'last_readiness_at' => 'datetime',
        'is_ready' => 'boolean',
        'is_under_review' => 'boolean',
        'non_response_count' => 'integer',
        'languages' => 'array',
        'specialties' => 'array',
    ];

    public const MAX_SESSIONS_PER_SHIFT = 2;
    public const MAX_HELPERS_PER_ADVISER = 15;
    public const BREAK_TIMEOUT_MINUTES = 30;
    public const PRE_SESSION_BRIEF_MINUTES = 5;
    public const NON_RESPONSE_LIMIT = 3;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id', 'id');
    }

    public function adviser(): BelongsTo
    {
        return $this->belongsTo(Adviser::class, 'adviser_id', 'id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'helper_id', 'id');
    }

    public function activeSessions(): HasMany
    {
        return $this->hasMany(Session::class, 'helper_id', 'id')
            ->whereIn('session_status', ['scheduled', 'helper_assigned', 'active']);
    }

    public function pendingSessions(): HasMany
    {
        return $this->hasMany(Session::class, 'helper_id', 'id')
            ->where('session_status', Session::STATUS_HELPER_ASSIGNED);
    }

    /** Reservations that can overlap a new support session (session time limit). */
    public function assignmentBlockers(): HasMany
    {
        return $this->activeSessions()->where(fn ($q) => $q->where('session_status', 'active')
            ->orWhereNull('scheduled_start')->orWhere('scheduled_start', '<=', now()->addMinutes(\App\Support\ProgramRules::sessionMinutes())));
    }

    /** Future appointments do not prevent preparing for duty. Pending offers still do. */
    public function readinessBlockers(): HasMany
    {
        return $this->activeSessions()->where(fn ($q) => $q->where('session_status', 'active')
            ->orWhereNull('scheduled_start')->orWhere('scheduled_start', '<=', now()->addMinutes(self::PRE_SESSION_BRIEF_MINUTES)));
    }

    public function completedSessions(): HasMany
    {
        return $this->hasMany(Session::class, 'helper_id', 'id')
            ->whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED]);
    }

    public function readinessChecks(): HasMany
    {
        return $this->hasMany(ReadinessCheck::class, 'helper_id', 'id');
    }

    public function latestReadiness()
    {
        return $this->hasOne(ReadinessCheck::class, 'helper_id', 'id')
            ->latestOfMany();
    }

    public function currentReadiness(): HasOne
    {
        return $this->hasOne(ReadinessCheck::class, 'helper_id', 'id')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('valid_until', '>', now())
                    ->orWhere(function ($query) {
                        $query->whereNull('valid_until')
                            ->where('assessment_date', '>=', now()->subHours(4));
                    });
            })
            ->latestOfMany('assessment_date');
    }

    public function helperSpecialties(): HasMany
    {
        return $this->hasMany(HelperSpecialty::class, 'helper_id', 'id');
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(HelperSchedule::class, 'helper_id', 'id')
            ->whereDate('date', now(config('app.schedule_timezone', 'Asia/Manila'))->toDateString())
            ->where('is_active', true);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(HelperSchedule::class, 'helper_id', 'id');
    }

    public function competencyHistory(): HasMany
    {
        return $this->hasMany(HelperCompetencyHistory::class, 'helper_id', 'id');
    }

    public function latestCompetency()
    {
        return $this->hasOne(HelperCompetencyHistory::class, 'helper_id', 'id')
            ->latestOfMany();
    }

    public function reports(): HasMany
    {
        return $this->hasManyThrough(
            SessionReport::class,
            Session::class,
            'helper_id',
            'session_id',
            'id',
            'id'
        );
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }

    /**
     * Helpers whose latest readiness check resulted in 'ready'.
     */
    public function scopeReady($query)
    {
        return $query->whereHas('latestReadiness', function ($q) {
            $q->ready();
        });
    }

    /**
     * Find the most suitable available helper for the given risk level:
     * online, passed their latest readiness check, competent enough,
     * and not at their concurrent session limit.
     */
    public static function findAvailableForRisk(?string $riskLevel, ?int $excludeHelperId = null): ?Helper
    {
        return app(\App\Services\HelperMatchingService::class)
            ->findBestMatchForRisk($riskLevel ?? 'low', $excludeHelperId);
    }

    public function getActiveSessionsCount(): int
    {
        return $this->activeSessions()->count();
    }

    public function hasCapacity(): bool
    {
        $limit = 1;
        $activeSessionCount = $this->assignmentBlockers()->count();
        $currentShiftSessions = $this->currentAssignedSessionsCount();

        return $activeSessionCount < $limit
            && $currentShiftSessions < \App\Support\ProgramRules::sessionsPerDuty();
    }

    public function getRemainingCapacity(): int
    {
        return max(0, \App\Support\ProgramRules::sessionsPerDuty() - $this->currentAssignedSessionsCount());
    }

    public static function canAddHelperToAdviser(int $adviserId): bool
    {
        return self::getRemainingSlotsForAdviser($adviserId) > 0;
    }

    public static function getRemainingSlotsForAdviser(int $adviserId): int
    {
        return max(0, \App\Support\ProgramRules::helpersPerAdviser() - self::where('adviser_id', $adviserId)->count());
    }

    public function isReady(): bool
    {
        return (bool) $this->readinessChecks()->latest('id')->first()?->isReady();
    }

    /**
     * The helper's most recent readiness check that is still active and valid.
     */
    public function getCurrentReadiness(): ?ReadinessCheck
    {
        $latest = $this->readinessChecks()->latest('id')->first();
        return $latest && $latest->is_active && $latest->isCurrentlyValid() ? $latest : null;
    }

    /**
     * Derived readiness state used to decide access:
     * 'ready', 'not_ready', or 'not_assessed'.
     */
    public function getReadinessStatus(): string
    {
        if (! $this->isReady()) {
            return $this->readinessChecks()->exists() ? 'not_ready' : 'not_assessed';
        }

        return 'ready';
    }

    public function isOnline(): bool
    {
        return $this->availability === 'available' || $this->status === 'available';
    }

    public function canAcceptSessions(): bool
    {
        return $this->isAvailable();
    }

    public function getAvailabilityLabelAttribute(): string
    {
        return ucfirst($this->status ?? 'offline');
    }

    public function queueRequests(): HasMany
    {
        return $this->hasMany(QueueRequest::class, 'assigned_helper_id', 'id');
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));
    }

    public function isAvailable(): bool
    {
        return app(\App\Services\HelperEligibilityService::class)->allows($this);
    }

    public function canHandleRiskLevel(?string $riskLevel): bool
    {
        $effectiveCompetency = max((int) $this->competency_risk_level, (int) $this->competency_level);

        return $effectiveCompetency >= $this->getRequiredCompetencyForRisk($riskLevel ?? 'low');
    }

    public function getRequiredCompetencyForRisk(string $riskLevel): int
    {
        return match ($riskLevel) {
            'emergency' => 4,
            'high' => 3,
            'moderate' => 2,
            default => 1,
        };
    }

    public function getCompetencyLevelFromScore(float $score): int
    {
        if ($score >= 4.50) {
            return 4;
        }
        if ($score >= 3.50) {
            return 3;
        }
        if ($score >= 2.50) {
            return 2;
        }

        return 1;
    }

    public function updateCompetency(HelperCompetencyHistory $evaluation): void
    {
        $score = (float) $evaluation->overall_score;
        $normalizedScore = $score > 5 ? $score / 20 : $score;

        $this->update([
            'competency_score' => $normalizedScore,
            'competency_level' => $this->getCompetencyLevelFromScore($normalizedScore),
            'competency_risk_level' => $this->getCompetencyLevelFromScore($normalizedScore),
        ]);
    }

    public function incrementShiftSessions(): void
    {
        $this->increment('current_shift_sessions');
        $this->increment('active_sessions_count');
        $this->increment('total_sessions_handled');
    }

    public function decrementShiftSessions(): void
    {
        $this->syncSessionCounters();
    }

    public function resetShiftSessions(): void
    {
        $this->update(['current_shift_sessions' => 0]);
    }

    public function syncSessionCounters(?int $activeSessionCount = null, ?int $currentShiftSessions = null): void
    {
        $this->update([
            'total_sessions_handled' => $this->sessions()->whereNotNull('start_time')->count(),
            'active_sessions_count' => $activeSessionCount ?? $this->activeSessions()->count(),
            'current_shift_sessions' => $currentShiftSessions ?? $this->currentAssignedSessionsCount(),
        ]);
    }

    /**
     * The two-session duty-shift limit counts sessions whose start_time falls
     * inside the helper's active shift window for today (schedule timezone),
     * falling back to the whole day when no official shift is scheduled.
     */
    public function currentAssignedSessionsCount(): int
    {
        $window = $this->currentDutyWindow();

        return $this->sessions()
            ->whereNotNull('start_time')
            ->whereBetween('start_time', [$window['start'], $window['end']])
            ->count();
    }

    /**
     * UTC bounds of the helper's current capacity window. With shift-based
     * duty this is the shift covering now, otherwise the next shift due today,
     * and only falls back to the whole day when no shift is scheduled.
     */
    public function currentDutyWindow(): array
    {
        $tz = config('app.schedule_timezone', 'Asia/Manila');
        $now = now($tz);

        $shift = HelperSchedule::coveringShiftFor($this->id, $now)
            ?? $this->schedules()
                ->forDate($now->toDateString())
                ->where('is_active', true)
                ->orderBy('id')
                ->get()
                ->first(fn (HelperSchedule $candidate) => $candidate->window()[0]->isFuture());

        if ($shift) {
            [$start, $end] = $shift->window();

            return ['start' => $start->copy()->utc(), 'end' => $end->copy()->utc()];
        }

        return [
            'start' => $now->copy()->startOfDay()->utc(),
            'end' => $now->copy()->addDay()->startOfDay()->utc(),
        ];
    }

    /**
     * How many sessions the helper has already taken inside a given shift.
     * Capacity is counted per shift, so a split shift allows a second block of
     * sessions rather than running out at the first.
     */
    public function assignedSessionsCountForShift(HelperSchedule $shift): int
    {
        [$start, $end] = $shift->window();

        return $this->sessions()
            ->whereNotNull('start_time')
            ->whereBetween('start_time', [$start->copy()->utc(), $end->copy()->utc()])
            ->count();
    }

    public function setAvailability(string $availability, ?string $reason = null): void
    {
        $previous = $this->availability ?? ($this->status === 'available' ? 'available' : 'unavailable');

        $updates = ['availability' => $availability];

        if ($availability === 'available') {
            $updates['status'] = 'available';
            $updates['available_since'] = now();
            $updates['break_started_at'] = null;
        } elseif ($availability === 'break') {
            $updates['status'] = 'offline';
            $updates['break_started_at'] = now();
            $updates['is_ready'] = false;
        } else {
            $updates['status'] = 'offline';
            $updates['available_since'] = null;
            $updates['is_ready'] = false;
        }

        if ($availability!=='available') $this->readinessChecks()->where('is_active',true)->update(['is_active'=>false]);
        $this->update($updates);
        \App\Services\SupportAudit::record('availability_changed',$this,['from'=>$previous,'to'=>$availability]);

        HelperAvailabilityLog::create([
            'helper_id' => $this->id,
            'previous_status' => $previous,
            'new_status' => $availability,
            'changed_at' => now(),
            'reason' => $reason,
            'changed_by' => auth()->id(),
        ]);
    }

    public function isBreakTimedOut(): bool
    {
        return $this->availability === 'break'
            && $this->break_started_at
            && $this->break_started_at->diffInMinutes(now()) >= \App\Support\ProgramRules::breakTimeoutMinutes();
    }

    public function getSpecialtyMatchScore(string $category): int
    {
        if ($category === '') {
            return 0;
        }

        $specialty = $this->helperSpecialties->firstWhere('category', $category)
            ?? $this->helperSpecialties()->where('category', $category)->first();

        if ($specialty) {
            return 100; // Exact adviser-recorded specialty match; this is not a competency rating.
        }

        foreach ($this->getRelatedSpecialties($category) as $relatedCategory) {
            if ($this->helperSpecialties->firstWhere('category', $relatedCategory)
                || $this->helperSpecialties()->where('category', $relatedCategory)->exists()) {
                return 75;
            }
        }

        return 0;
    }

    private function getRelatedSpecialties(string $category): array
    {
        return [
            'stress' => ['anxiety', 'academic'],
            'anxiety' => ['stress', 'health'],
            'academic' => ['stress', 'health'],
            'relationships' => ['family', 'stress'],
            'family' => ['relationships', 'stress'],
            'health' => ['anxiety', 'stress'],
            'depression' => ['anxiety', 'stress'],
            'grief' => ['depression', 'stress'],
            'trauma' => ['depression', 'anxiety'],
        ][$category] ?? [];
    }

    public function getLanguageMatchScore(string $preferredLanguage): int
    {
        $normalize=fn($value)=>match(strtolower(trim($value))) {'english'=>'en','tagalog','filipino'=>'tl','both','english/tagalog'=>'en-tl',default=>strtolower(trim($value))};
        $preferredLanguage=$normalize($preferredLanguage);
        if ($preferredLanguage === '') {
            return 100;
        }

        $languages = array_map($normalize,$this->languages ?: array_filter([$this->preferred_language]));

        if (in_array($preferredLanguage, $languages, true)) {
            return 100;
        }

        if ($preferredLanguage === 'en-tl' && (in_array('en', $languages, true) || in_array('tl', $languages, true))) {
            return 75;
        }

        return 0;
    }

    public function getExperienceScore(): int
    {
        $sessions = (int) ($this->total_sessions_handled ?: $this->completedSessions()->count());

        return match (true) {
            $sessions >= 50 => 100,
            $sessions >= 30 => 80,
            $sessions >= 15 => 60,
            $sessions >= 5 => 40,
            default => 20,
        };
    }

    public function getAvailabilityScore(): float
    {
        if (! $this->available_since) {
            return 0;
        }

        return (min($this->available_since->diffInMinutes(now()), 60) / 60) * 100;
    }

    public function calculateWorkloadScore(): float
    {
        $currentSessions = $this->currentAssignedSessionsCount();

        if ($currentSessions >= \App\Support\ProgramRules::sessionsPerDuty()) {
            return 0;
        }

        $score = ((\App\Support\ProgramRules::sessionsPerDuty() - $currentSessions) / \App\Support\ProgramRules::sessionsPerDuty()) * 100;

        return min($currentSessions === 0 ? $score + 20 : $score, 100);
    }

    public function calculateMatchingScore(string $riskLevel, ?string $concernCategory, ?string $language): float
    {
        return (((float) $this->competency_score / 5) * 100 * 0.30)
            + ($this->calculateWorkloadScore() * 0.20)
            + ($this->getSpecialtyMatchScore($concernCategory ?? '') * 0.15)
            + ($this->getLanguageMatchScore($language ?? '') * 0.15)
            + ($this->getAvailabilityScore() * 0.10)
            + ($this->getExperienceScore() * 0.10);
    }
}
