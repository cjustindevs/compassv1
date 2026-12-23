<?php

namespace App\Services;

use App\Models\EmergencyAlert;
use App\Models\Notification;
use App\Models\Referral;
use Illuminate\Support\Carbon;

/**
 * Panel, Dec 23: an emergency case has one resolution. The coordinator records how the emergency ended
 * (one outcome). The whole case is resolved once the emergency is resolved and its urgent referral, if
 * any, has finished. The case timeline follows it from the first report to that point.
 */
class CaseResolution
{
    public const OUTCOMES = [
        'seeker_safe' => 'Seeker safe',
        'referred' => 'Referred to a Professional',
        'hospital_911' => 'Hospital or 911',
        'not_reached' => 'Could not reach',
    ];

    /** A referral in one of these has finished: nothing more will happen on it. */
    public const FINISHED_REFERRAL = [Referral::STATUS_COMPLETED, Referral::STATUS_CLOSED, Referral::STATUS_DECLINED, Referral::STATUS_WITHDRAWN];

    public static function outcomeLabel(?string $outcome): ?string
    {
        return $outcome ? (self::OUTCOMES[$outcome] ?? null) : null;
    }

    /** Mark every finished case on this session resolved. Safe to call repeatedly; the first call wins. */
    public function syncSession(?int $sessionId): void
    {
        if (! $sessionId) {
            return;
        }
        EmergencyAlert::where('session_id', $sessionId)->whereIn('status', ['resolved', 'closed'])->whereNull('case_resolved_at')
            ->get()->each(fn (EmergencyAlert $alert) => $this->sync($alert));
    }

    public function sync(EmergencyAlert $alert): void
    {
        if (! in_array($alert->status, ['resolved', 'closed'], true) || $alert->case_resolved_at) {
            return;
        }
        $referral = $alert->referral_id ? Referral::find($alert->referral_id) : null;
        if ($referral && ! in_array($referral->status, self::FINISHED_REFERRAL, true)) {
            return;
        }
        // Conditional update: two requests finishing the case together resolve it once.
        $won = EmergencyAlert::whereKey($alert->id)->whereNull('case_resolved_at')->update(['case_resolved_at' => now()]) === 1;
        if (! $won) {
            return;
        }
        $alert->case_resolved_at = now();
        SupportAudit::record('emergency_case_resolved', $alert, ['outcome' => $alert->resolution_outcome, 'referral_id' => $referral?->id]);
        $seekerUserId = $alert->session?->seeker?->user_account_id;
        if ($seekerUserId) {
            Notification::create([
                'user_account_id' => $seekerUserId,
                'notification_type' => 'referral',
                'title' => 'Your urgent case is resolved',
                'message' => 'The care team has finished following up on your urgent case. Your chats, referrals and self-help tools stay available. If you are in danger, call 911 or the NCMH crisis line 1553.',
                'link' => '/seeker/referrals',
            ]);
        }
    }

    /**
     * The case timeline: the emergency steps, then the urgent referral's steps, then the resolution.
     * Each step is ['label' => string, 'at' => ?Carbon, 'pending' => bool].
     */
    public function referralSteps(?EmergencyAlert $alert): array
    {
        if (! $alert) {
            return [];
        }
        $referral = $alert->referral_id ? Referral::find($alert->referral_id) : null;
        $steps = [];
        if ($referral) {
            $finished = in_array($referral->status, self::FINISHED_REFERRAL, true);
            $steps[] = ['label' => 'Urgent referral #'.$referral->id.' sent', 'at' => $referral->created_at];
            $steps[] = ['label' => 'Seeker agreed to the referral', 'at' => $referral->consent_obtained_at, 'pending' => ! $referral->consent_obtained_at && ! $finished];
            $steps[] = ['label' => 'Professional accepted', 'at' => $referral->accepted_at, 'pending' => $referral->professional_id && ! $referral->accepted_at && ! $finished];
            $steps[] = ['label' => 'Referral finished'.($finished ? ': '.Referral::statusLabel($referral->status) : ''),
                'at' => $finished ? ($referral->completed_at ?? $referral->withdrawn_at ?? $referral->declined_at ?? $referral->updated_at) : null];
        } else {
            $steps[] = ['label' => 'Referred to a Professional', 'at' => null];
        }
        $outcome = self::outcomeLabel($alert->resolution_outcome);
        $steps[] = ['label' => 'Emergency resolved'.($outcome ? ': '.$outcome : ''), 'at' => $alert->resolved_at];
        $steps[] = ['label' => 'Case resolved', 'at' => $alert->case_resolved_at ? Carbon::parse($alert->case_resolved_at) : null,
            'pending' => $alert->resolved_at && ! $alert->case_resolved_at];

        return array_map(fn ($step) => $step + ['pending' => false], $steps);
    }
}
