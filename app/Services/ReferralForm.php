<?php

namespace App\Services;

class ReferralForm
{
    public const VERSION = 'referral-v5';

    /** Labels for every version's fields, in reading order; older referrals keep their own fields. */
    public const FIELDS = [
        'indicators' => 'Reason indicators',
        'indicator_other' => 'Other reason',
        'adviser_notes' => 'Notes for the Adviser',
        'session_summary' => 'Session summary',
        'observations' => 'Relevant observations',
        'actions_taken' => 'Actions already taken',
        'receiving_office' => 'Suggested Professional or office',
        'referral_explained' => 'Referral explained',
        'recommended_urgency' => 'Recommended urgency',
        'helper_remarks' => 'Helper remarks',
    ];

    public const INDICATORS = [
        'Concern exceeds the scope of peer support',
        'Persistent or worsening emotional distress',
        'Significant difficulty in daily functioning',
        'Possible self-harm or safety concern',
        'Possible harm to another person',
        'Requires psychological assessment',
        'Requires professional counseling or intervention',
        'Help seeker requested professional assistance',
        'Other',
    ];
}
