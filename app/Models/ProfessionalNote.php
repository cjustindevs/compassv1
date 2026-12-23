<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfessionalNote extends Model
{
    protected $table = 'professional_notes';

    protected $fillable = [
        'referral_id',
        'professional_id',
        'session_id',
        'intervention_type',
        'intervention_other',
        'notes',
        'follow_up_plan',
        'follow_up_date',
        'shared_with_adviser',
    ];

    protected $casts = [
        'follow_up_date' => 'date',
        'shared_with_adviser' => 'boolean',
    ];

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class, 'referral_id', 'id');
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(PsychologyProfessional::class, 'professional_id', 'id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id', 'id');
    }

    /** Types a Professional chooses when writing a note; 'other' asks them to name it. */
    public const NOTE_TYPES = [
        'initial_assessment', 'individual_therapy', 'group_therapy', 'counseling_session', 'crisis_intervention',
        'psychoeducation', 'family_therapy', 'telehealth_session', 'other',
    ];

    public const NOTE_LABELS = [
        'initial_assessment' => 'Initial Assessment',
        'individual_therapy' => 'Individual Therapy',
        'group_therapy' => 'Group Therapy',
        'counseling_session' => 'Counseling Session',
        'crisis_intervention' => 'Crisis Intervention',
        'psychoeducation' => 'Psychoeducation',
        'family_therapy' => 'Family Therapy',
        'telehealth_session' => 'Telehealth Session',
        'safety_concern' => 'Safety concern',
        'handoff_request' => 'Hand-off request',
    ];

    public function getInterventionTypeLabelAttribute(): string
    {
        if ($this->intervention_type === 'other') {
            return 'Other: '.($this->intervention_other ?: 'not named');
        }

        return self::NOTE_LABELS[$this->intervention_type] ?? ucfirst(str_replace('_', ' ', (string) $this->intervention_type));
    }
}
