<?php

namespace App\Services;

use App\Events\ReferralApproved;
use App\Events\ReferralConsentUpdated;
use App\Events\ReferralCreated;
use App\Models\Adviser;
use App\Models\AuditLog;
use App\Models\EmergencyAlert;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Traits\BroadcastsSafely;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReferralManagementService
{
    use BroadcastsSafely;

    private const OPEN_STATUSES = [
        'status' => [Referral::STATUS_PENDING_ADVISER, Referral::STATUS_PENDING_ADVISER_ASSIGNMENT, Referral::STATUS_PENDING_CONSENT, Referral::STATUS_CONSENT_REQUESTED, Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE, Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS],
    ];

    /**
     * The only statuses a Helper recommendation may safely overwrite. Anything
     * further along has already been actioned by an Adviser, the seeker or a
     * professional, so re-submitting must not roll the case back.
     */
    private const SUPERSEDABLE_STATUSES = [
        Referral::STATUS_PENDING_ADVISER,
        Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,
    ];

    /** Backward-compatible route name; recommendations now go to the adviser first. */
    public function requestConsent(Session $session, array $summary): Referral
    {
        abort_unless(Auth::user()?->is_active && Auth::user()->role === 'helper' && Auth::user()->helper?->id === $session->helper_id, 403);

        return DB::transaction(function () use ($session, $summary) {
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->canRecommendReferral(), 409, 'A referral needs a live or concluded conversation. Exchange messages or connect a voice call first.');

            return $this->createReferral($session, $session->seeker, ['reason' => $summary['summary'] ?? '', 'recommendation_form' => $summary['recommendation_form'] ?? null]);
        }, 3);
    }

    public function decideConsentRequest(Referral $referral, bool $accepted): Referral
    {
        return $this->processConsent($referral, $accepted);
    }

    /**
     * Apply a helper's reason/priority to an existing referral and hand it to the adviser.
     *
     * Serves two callers: the legacy consent-first path (referral is parked in
     * `consent_requested`) and the revise-and-resubmit path, where an adviser
     * asked for clarification and the helper updates the recommendation.
     */
    public function submitAfterConsent(Referral $referral, array $data): Referral
    {
        $referral = Referral::lockForUpdate()->findOrFail($referral->id);
        $resubmission = in_array($referral->status, [
            Referral::STATUS_PENDING_ADVISER,
            Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,
        ], true);

        abort_if(
            ! $resubmission && $referral->status !== Referral::STATUS_CONSENT_REQUESTED,
            409,
            'This referral is no longer awaiting submission.'
        );

        if ($resubmission) {
            // A resubmission must answer an outstanding clarification request.
            abort_unless(
                $referral->clarification_requested_at && ! $referral->clarification_received_at,
                409,
                'This referral can only be resubmitted after the adviser has requested clarification.'
            );
        }

        return DB::transaction(function () use ($referral, $data, $resubmission) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            abort_if(
                ! $resubmission && $referral->status !== Referral::STATUS_CONSENT_REQUESTED,
                409,
                'This referral has already been submitted.'
            );

            $adviserId = $resubmission ? $this->resolveAdviserId($referral->session) : $referral->adviser_id;

            $referral->forceFill([
                'referral_reason' => $data['referral_reason'],
                'priority_level' => $this->normalisePriority($data['priority_level'] ?? $referral->priority_level),
                'adviser_id' => $adviserId,
                'status' => $adviserId
                    ? Referral::STATUS_PENDING_ADVISER
                    : Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,
            ])->save();

            if ($adviserId) {
                SupportAudit::record('referral_submitted', $referral, ['status' => Referral::STATUS_PENDING_ADVISER]);
                $this->notifyAdviser($referral);
            } else {
                SupportAudit::record('referral_submitted', $referral, ['status' => Referral::STATUS_PENDING_ADVISER_ASSIGNMENT]);
                $this->notifyUnassignedAdviser($referral);
            }

            return $referral->refresh();
        }, 3);
    }

    public function createReferral(Session $session, HelpSeeker $seeker, array $data): Referral
    {
        $this->validateReferralCriteria($session, $data);

        if (! Schema::hasColumn('referrals', 'recommendation_form')
            || ! Schema::hasTable('supervision_record_versions')) {
            Log::error('Referral submission unavailable: required database migrations are missing.', [
                'component' => 'referral_schema',
            ]);
            throw ValidationException::withMessages([
                'summary' => 'Referral submission is temporarily unavailable while the system update is completed. Your referral has not been submitted. Please contact support.',
            ]);
        }

        $reason = $data['reason'] ?? $data['referral_reason'];
        $emergency = $session->emergencyAlerts()->whereNotIn('status', ['resolved', 'closed'])->latest('id')->first();
        // The Helper's "Recommended urgency" sets the referral's priority; an open emergency case makes it Urgent.
        $priority = $this->normalisePriority($emergency ? 'urgent'
            : ($data['urgency'] ?? $data['recommendation_form']['recommended_urgency'] ?? $data['priority_level'] ?? $session->risk_level));

        return DB::transaction(function () use ($session, $seeker, $reason, $priority, $data, $emergency) {
            HelpSeeker::whereKey($seeker->id)->lockForUpdate()->firstOrFail();
            // Recommendations belong to a session. Another session's open referral
            // must not block this submission; the Seeker lock serializes retries.
            $adviserId = $this->resolveAdviserId($session);
            $status = $adviserId
                ? Referral::STATUS_PENDING_ADVISER
                : Referral::STATUS_PENDING_ADVISER_ASSIGNMENT;

            // Screenings pre-create a referral row without a helper, so reuse
            // that row and attach the helper rather than creating a duplicate.
            $referral = $this->findSupersedableReferralForSession($session);

            if (! $referral && $this->findOpenReferralForSession($session)) {
                abort(409, 'This session already has an open referral that has progressed past adviser review. Continue with that referral instead of starting a new recommendation.');
            }

            if ($referral && $referral->referral_reason === $reason
                && $referral->priority_level === $priority && $referral->helper_id === $session->helper_id
                && $referral->adviser_id === $adviserId && $referral->status === $status
                && $referral->recommendation_form === ($data['recommendation_form'] ?? $referral->recommendation_form)) {
                return $referral;
            }
            if ($referral) {
                app(SupervisionVersions::class)->record($referral, 'Recommendation before Helper revision');
            }

            $referral ??= new Referral([
                'session_id' => $session->id,
                'help_seeker_consent' => false,
                'identity_disclosed' => false,
                'referral_date' => now(),
            ]);

            $referral->forceFill([
                'recommendation_form' => $data['recommendation_form'] ?? $referral->recommendation_form,
                'session_id' => $session->id,
                'helper_id' => $session->helper_id,
                'adviser_id' => $adviserId,
                'priority_level' => $priority,
                'referral_reason' => $reason,
                'status' => $status,
            ])->save();
            if ($emergency) {
                $emergency->update(['referral_id' => $referral->id]);
            }

            SupportAudit::record('referral_proposed', $referral);
            app(SupervisionVersions::class)->record($referral, 'Helper recommendation submitted');
            $this->broadcastSafely(new ReferralCreated($referral));

            if ($adviserId) {
                $this->notifyAdviser($referral);
            } else {
                $this->notifyUnassignedAdviser($referral);
            }

            return $referral->refresh();
        }, 3);
    }

    public function clarify(Referral $referral, string $text, bool $response = false, ?string $revisedReason = null): void
    {
        DB::transaction(function () use ($referral, $text, $response, $revisedReason) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            $actor = Auth::user();
            if ($response) {
                abort_unless($actor?->is_active && $actor->role === 'helper' && $actor->helper?->id === $referral->helper_id, 403);
            } else {
                app(AdviserScope::class)->referral($referral);
            }
            abort_unless(
                in_array($referral->status, [Referral::STATUS_PENDING_ADVISER, Referral::STATUS_CONSENT_REQUESTED], true)
                && ! $referral->reviewed_at && ! $referral->approved_at && ! $referral->professional_id
                && ! $referral->accepted_at && ! $referral->completed_at && ! $referral->closed_date && ! $referral->declined_at,
                409,
                'Only an unreviewed referral awaiting Adviser review can be returned for revision.'
            );
            abort_unless(strlen(trim($text)) >= 10 && mb_strlen($text) <= 2000, 422);
            if ($response) {
                abort_unless($referral->clarification_requested_at && ! $referral->clarification_received_at, 409, 'There is no outstanding clarification request for this referral.');
                app(SupervisionVersions::class)->record($referral, 'Recommendation before clarification response');
                $referral->forceFill(['status' => Referral::STATUS_PENDING_ADVISER, 'clarification_response' => $text, 'clarification_received_at' => now()])->save();
                if ($revisedReason !== null) {
                    abort_unless(trim($revisedReason) !== '' && mb_strlen($revisedReason) <= 1000, 422, 'A revised referral reason cannot be empty.');
                    $referral->forceFill(['referral_reason' => trim($revisedReason)])->save();
                    app(SupervisionVersions::class)->record($referral, 'Helper revised the referral recommendation');
                }
            } else {
                // A clarification needs a Helper who can receive it; without one
                // the request would block the referral forever.
                abort_unless($referral->helper_id, 409, 'This referral has no assigned Helper to clarify with. Approve or decline it instead.');
                abort_if($referral->clarification_requested_at && ! $referral->clarification_received_at, 409,
                    'This referral is already awaiting the Helper\'s revision. Open the referral to view your comments.');
                if ($referral->status === Referral::STATUS_CONSENT_REQUESTED) {
                    // The queue still supports these pre-approval legacy rows.
                    // Preserve their history, then use the existing revision workflow.
                    app(SupervisionVersions::class)->record($referral, 'Legacy recommendation before Adviser revision');
                }
                $referral->forceFill(['status' => Referral::STATUS_PENDING_ADVISER, 'clarification_question' => $text, 'clarification_requested_at' => now(), 'clarification_received_at' => null, 'clarification_response' => null])->save();
            }
            app(SupervisionVersions::class)->record($referral, $response ? 'Helper clarification submitted' : 'Adviser requested clarification');
            SupportAudit::record($response ? 'referral_clarification_received' : 'referral_clarification_requested', $referral);
            $this->notifyUser($response ? $referral->adviser?->user_account_id : $referral->helper?->user_account_id,
                'Referral clarification', 'A referral clarification requires your attention.',
                $response ? '/adviser/referral/'.$referral->id : '/helper/referral/status/'.$referral->id, 'referral');
        }, 3);
    }

    /**
     * Panel comment (Dec 15): the Adviser coordinating an emergency can send the referral directly,
     * without waiting for a Helper recommendation. It is approved by that Adviser with the chosen
     * Professional; the Seeker still decides and shares contact details, then it goes to the Professional.
     */
    public function referFromEmergency(\App\Models\EmergencyAlert $alert, Adviser $adviser, int $professionalId, string $reason): Referral
    {
        return DB::transaction(function () use ($alert, $adviser, $professionalId, $reason) {
            $alert = \App\Models\EmergencyAlert::lockForUpdate()->findOrFail($alert->id);
            abort_if(in_array($alert->status, ['resolved', 'closed'], true) || $alert->archived_at, 409, 'This emergency has concluded.');
            $session = Session::with('seeker')->find($alert->session_id);
            abort_unless($session && $session->seeker, 409, 'This emergency has no Seeker session to refer.');
            HelpSeeker::whereKey($session->seeker->id)->lockForUpdate()->firstOrFail();
            $professional = $this->availableProfessional($professionalId);
            abort_unless($professional, 422, 'Select an active, available Professional who is not at their maximum caseload.');

            $referral = $this->findSupersedableReferralForSession($session);
            if (! $referral && ($open = $this->findOpenReferralForSession($session))) {
                abort(409, 'This session already has referral #'.$open->id.'. Open it to continue.');
            }
            $referral ??= new Referral(['session_id' => $session->id, 'identity_disclosed' => false, 'referral_date' => now()]);
            $referral->forceFill([
                'session_id' => $session->id, 'helper_id' => $session->helper_id, 'adviser_id' => $adviser->id,
                'priority_level' => Referral::PRIORITY_HIGH, 'referral_reason' => trim($reason),
                'reviewed_at' => now(), 'review_notes' => 'Sent directly by the emergency coordinator.',
                'professional_id' => null, 'planned_professional_id' => $professional->id, 'approved_at' => now(),
                'status' => Referral::STATUS_PENDING_CONSENT, 'help_seeker_consent' => false,
                'consent_requested_at' => now(), 'consent_obtained_at' => null,
            ])->save();
            $alert->update(['referral_id' => $referral->id]);
            DB::table('emergency_review_actions')->insert(['emergency_alert_id' => $alert->id, 'actor_id' => Auth::id(), 'action' => 'referral_sent', 'notes' => trim($reason), 'created_at' => now()]);

            $this->notifySeekerPostApprovalConsent($referral);
            if ($referral->helper?->user_account_id) {
                $this->notifyHelper($referral, 'Referral sent by the emergency coordinator', 'The Adviser coordinating the emergency sent a referral. The Seeker must decide whether to proceed.');
            }
            SupportAudit::record('referral_sent_by_emergency_coordinator', $referral, ['emergency_alert_id' => $alert->id, 'planned_professional_id' => $professional->id]);
            app(SupervisionVersions::class)->record($referral, 'Emergency coordinator sent the referral directly');

            return $referral->refresh();
        }, 3);
    }

    public function reviewReferral(Referral $referral, Adviser $adviser, array $data): Referral
    {
        return DB::transaction(function () use ($referral, $adviser, $data) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);

            return $this->recordReview($referral, $adviser, $data);
        }, 3);
    }

    /**
     * Complete a missing Adviser assignment so the recommendation can be
     * reviewed. Restricted to Moderators/Administrators because it overrides
     * the normal supervision chain.
     */
    public function assignAdviserToReferral(Referral $referral, Adviser $adviser): Referral
    {
        $actor = Auth::user();
        abort_unless($actor?->is_active && in_array($actor->role, ['moderator', 'admin'], true), 403);

        return DB::transaction(function () use ($referral, $adviser) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            abort_unless(
                $referral->status === Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,
                409,
                'This referral is not awaiting an Adviser assignment.'
            );
            abort_unless($adviser->user?->is_active && $adviser->user->role === 'adviser', 422, 'The selected Adviser is not active.');

            $referral->forceFill([
                'adviser_id' => $adviser->id,
                'status' => Referral::STATUS_PENDING_ADVISER,
            ])->save();

            SupportAudit::record('referral_adviser_assigned', $referral, [
                'adviser_id' => $adviser->id,
                'assigned_by' => Auth::id(),
            ]);
            $this->notifyAdviser($referral);

            return $referral->refresh();
        }, 3);
    }

    private function recordReview(Referral $referral, Adviser $adviser, array $data): Referral
    {
        $this->validateAdviserAuthorization($adviser, $referral);
        abort_unless(in_array($referral->status, [Referral::STATUS_PENDING_ADVISER, Referral::STATUS_CONSENT_REQUESTED], true) && ! $referral->reviewed_at, 409, 'This referral has already been reviewed.');

        abort_unless(array_key_exists('approved', $data), 422);
        $approved = (bool) $data['approved'];
        abort_if($approved && $referral->clarification_requested_at && ! $referral->clarification_received_at, 409, 'The Helper must respond to the clarification request before approval.');
        abort_unless(trim((string) ($approved ? ($data['notes'] ?? '') : ($data['decline_reason'] ?? ''))) !== '', 422, 'A review reason is required.');
        abort_if(! empty($data['consent_obtained']) || ! empty($data['professional_id']), 422, 'Approval cannot assert consent or assign a professional.');
        // Approving can name the Professional who will see the Seeker. Nothing reaches them until
        // the Seeker agrees and shares contact details (deliverToPlannedProfessional).
        $planned = null;
        if ($approved && ! empty($data['planned_professional_id'])) {
            $planned = $this->availableProfessional((int) $data['planned_professional_id']);
            abort_unless($planned, 422, 'Select an active, available professional.');
        }

        // Approval requires a fresh decision about the approved recommendation.
        $consentAlreadyGiven = false;

        $referral->forceFill([
            'adviser_id' => $adviser->id,
            'reviewed_at' => now(),
            'review_notes' => $data['notes'] ?? null,
        ]);

        if ($approved) {
            $referral->forceFill([
                'professional_id' => null,
                'planned_professional_id' => $planned?->id,
                'approved_at' => now(),
                'status' => $consentAlreadyGiven ? Referral::STATUS_PENDING_PROFESSIONAL : Referral::STATUS_PENDING_CONSENT,
                'help_seeker_consent' => $consentAlreadyGiven,
                'consent_requested_at' => $consentAlreadyGiven ? $referral->consent_requested_at : now(),
                'consent_obtained_at' => $consentAlreadyGiven ? ($referral->consent_obtained_at ?? now()) : null,
            ])->save();

            if ($consentAlreadyGiven) {
                $this->notifySeekerProvideIdentity($referral);
            } else {
                $this->notifySeekerPostApprovalConsent($referral);
            }

            if ($referral->helper?->user_account_id) {
                $this->notifyHelper($referral, 'Referral approved', 'The adviser approved the recommendation. The seeker must decide whether to proceed.');
                $this->broadcastSafely(new ReferralApproved($referral, $referral->helper->user_account_id));
            }
        } else {
            $referral->forceFill([
                'status' => Referral::STATUS_DECLINED,
                'declined_at' => now(),
                'decline_reason' => $data['decline_reason'] ?? null,
                'closed_date' => now(),
            ])->save();

            $this->notifyHelper($referral, 'Referral declined', 'Your referral was declined by the adviser.');
            $this->notifySeeker($referral, 'Referral update', 'Your referral will not proceed at this time.');
        }

        SupportAudit::record($approved ? 'referral_approved' : 'referral_rejected', $referral, ['from' => Referral::STATUS_PENDING_ADVISER, 'to' => $referral->status, 'purpose' => 'referral_review']
            + ($planned ? ['planned_professional_id' => $planned->id] : []));
        app(SupervisionVersions::class)->record($referral, $approved ? 'Adviser approved referral review' : 'Adviser rejected referral review');

        return $referral->refresh();
    }

    public function processConsent(Referral $referral, bool $consentGiven): Referral
    {
        return DB::transaction(function () use ($referral, $consentGiven) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);

            return $this->recordConsent($referral, $consentGiven);
        });
    }

    private function recordConsent(Referral $referral, bool $consentGiven): Referral
    {
        Gate::authorize('update', $referral);
        abort_unless($referral->approved_at && $referral->status === Referral::STATUS_PENDING_CONSENT, 409, 'Adviser approval is required before consent.');
        app(ConsentService::class)->decide(Auth::user(), 'referral', $consentGiven ? 'accepted' : 'declined', $referral->session_id, $referral->id, 'referral');
        if ($consentGiven) {
            $referral->forceFill([
                'help_seeker_consent' => true,
                'consent_obtained_at' => now(),
                'status' => Referral::STATUS_PENDING_PROFESSIONAL,
            ])->save();

            $this->notifySeekerProvideIdentity($referral);
        } else {
            $referral->forceFill([
                'help_seeker_consent' => false,
                'consent_declined_at' => now(),
                'status' => Referral::STATUS_CLOSED,
                'closure_notes' => 'Help seeker declined referral consent.',
                'closed_date' => now(),
            ])->save();

            $this->notifySeekerReferralDeclined($referral);
            if ($this->exceedsPeerSupportScope($referral)) {
                $this->initiateSafetyProtocol($referral);
            }
        }

        $this->notifyHelper($referral, 'Referral consent updated', 'The seeker recorded a referral decision.');
        $this->notifyUser($referral->adviser?->user_account_id, 'Referral consent updated', 'The seeker recorded a referral decision.', '/adviser/referral/'.$referral->id, 'referral');
        $this->broadcastSafely(new ReferralConsentUpdated($referral, $consentGiven));

        return $referral->refresh();
    }

    public function forwardToProfessional(Referral $referral): Referral
    {
        return DB::transaction(function () use ($referral) {
            $referral = Referral::whereKey($referral->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($referral->status, [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE], true), 409);
            if ($referral->professional_id && $referral->professional_notified_at) {
                return $referral;
            }
            abort_unless($referral->approved_at && $referral->help_seeker_consent, 409);
            abort_unless(app(IdentityVaultService::class)->hasCurrentSubmission($referral), 409, 'Complete identity submission before professional coordination.');
            $professional = $referral->professional ?: $this->getAvailableProfessional($referral);

            if (! $professional) {
                $referral->forceFill(['status' => Referral::STATUS_NO_PROFESSIONAL_AVAILABLE])->save();
                $this->escalateNoProfessional($referral);

                return $referral->refresh();
            }

            $referral->forceFill([
                'professional_id' => $professional->id,
                'status' => Referral::STATUS_PENDING_PROFESSIONAL,
                'professional_notified_at' => now(),
            ])->save();

            $urgent = $this->linkEmergencyHandoff($referral);
            $this->notifyUser($professional->user_account_id, ($urgent || $referral->isUrgent()) ? 'Urgent referral assigned' : 'New referral assigned', 'A referral is pending your review.', '/professional/referral/'.$referral->id, $urgent ? 'emergency' : 'referral', $urgent ? EmergencyAlert::where('referral_id', $referral->id)->whereNotIn('status', ['resolved', 'closed'])->latest('id')->value('id') : null);

            SupportAudit::record('referral_forwarded', $referral, ['professional_id' => $professional->id]);

            return $referral->refresh();
        }, 3);
    }

    private function availableProfessional(int $id): ?PsychologyProfessional
    {
        $professional = PsychologyProfessional::whereKey($id)->where('is_available', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true)->where('role', 'professional'))->first();

        // A Professional at their maximum caseload takes no new referrals.
        return $professional && ! $professional->isFull() ? $professional : null;
    }

    /**
     * The Seeker shared contact details: send the referral to the Professional the Adviser chose at
     * approval, with no extra Adviser step. Returns that Professional, or null when the Adviser still
     * has to choose (none was chosen, or the chosen one is no longer available; the Adviser is told).
     */
    public function deliverToPlannedProfessional(Referral $referral): ?PsychologyProfessional
    {
        $professional = DB::transaction(function () use ($referral) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            if (! $referral->planned_professional_id || $referral->professional_id || ! $referral->approved_at || ! $referral->help_seeker_consent
                || ! in_array($referral->status, [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE], true)) {
                return null;
            }
            $professional = $this->availableProfessional($referral->planned_professional_id);
            if (! $professional) {
                $this->notifyUser($referral->adviser?->user_account_id, 'Choose another Professional', 'Referral #'.$referral->id.': the Seeker shared contact details, but the Professional you chose is no longer available. Choose another Professional to send it.', '/adviser/referral/'.$referral->id, 'referral');

                return null;
            }
            $referral->forceFill(['professional_id' => $professional->id, 'identity_disclosed' => false,
                'status' => Referral::STATUS_PENDING_PROFESSIONAL, 'professional_notified_at' => now()])->save();
            SupportAudit::record('referral_professional_assigned', $referral, ['previous_professional_id' => null, 'professional_id' => $professional->id,
                'reason' => 'Chosen by the Adviser at approval; sent when the Seeker shared contact details']);
            $urgent = $this->linkEmergencyHandoff($referral);
            $this->notifyUser($professional->user_account_id, ($urgent || $referral->isUrgent()) ? 'Urgent referral assigned' : 'New referral for you', 'A Seeker agreed to a referral to you and shared contact details. Accept it and set the first appointment.', '/professional/referral/'.$referral->id, $urgent ? 'emergency' : 'referral', $urgent ? EmergencyAlert::where('referral_id', $referral->id)->whereNotIn('status', ['resolved', 'closed'])->latest('id')->value('id') : null);
            $this->notifyUser($referral->adviser?->user_account_id, 'Referral sent to the Professional', 'Referral #'.$referral->id.' was sent to '.$professional->full_name.' with the Seeker\'s contact details.', '/adviser/referral/'.$referral->id, 'referral');
            $this->notifyHelper($referral, 'A professional was assigned to your referral', 'A psychology professional has been assigned to referral #'.$referral->id.'. Their next steps are shared with your adviser.');

            return $professional;
        }, 3);

        if ($professional) {
            // The Seeker's identity-disclosure consent authorizes this release; it is recorded in the vault's own log.
            app(IdentityVaultService::class)->releaseOnSeekerSubmission($referral->fresh());
        }

        return $professional;
    }

    public function assignProfessional(Referral $referral, int $professionalId, string $reason): Referral
    {
        return DB::transaction(function () use ($referral, $professionalId, $reason) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            app(AdviserScope::class)->referral($referral);
            abort_unless(trim($reason) !== '' && mb_strlen($reason) <= 1000, 422);
            abort_unless($referral->approved_at && $referral->help_seeker_consent && in_array($referral->status, [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE], true), 409);
            abort_unless(app(IdentityVaultService::class)->hasCurrentSubmission($referral), 409, 'Complete identity submission before professional coordination.');
            $professional = PsychologyProfessional::whereKey($professionalId)->where('is_available', true)
                ->whereHas('user', fn ($query) => $query->where('is_active', true)->where('role', 'professional'))->first();
            abort_unless($professional, 422, 'Select an active, available professional.');
            abort_if($professional->isFull(), 422, $professional->full_name.' is at their maximum caseload. Choose another Professional.');
            $previous = $referral->professional_id;
            abort_if($previous === $professionalId, 409, 'This professional is already assigned.');
            $previousUser = $referral->professional?->user_account_id;
            $referral->update(['professional_id' => $professionalId, 'identity_disclosed' => false, 'status' => Referral::STATUS_PENDING_PROFESSIONAL, 'professional_notified_at' => now()]);
            $referral->unsetRelation('professional');
            if ($previousUser) {
                $this->notifyUser($previousUser, 'Referral assignment transferred', 'Your pending assignment was transferred to another Professional. No further action is required from you.', '/professional/referrals', 'update');
            }
            SupportAudit::record('referral_professional_assigned', $referral, ['previous_professional_id' => $previous, 'professional_id' => $professionalId, 'reason' => $reason]);
            $urgent = $this->linkEmergencyHandoff($referral);
            $this->notifyUser($professional->user_account_id, ($urgent || $referral->isUrgent()) ? 'Urgent referral assigned' : 'Referral assigned', 'A referral is pending your review.', '/professional/referral/'.$referral->id, $urgent ? 'emergency' : 'referral', $urgent ? EmergencyAlert::where('referral_id', $referral->id)->whereNotIn('status', ['resolved', 'closed'])->latest('id')->value('id') : null);
            $this->notifySeeker($referral, 'A professional was assigned to your referral', 'Open Referral decisions to see your assigned professional. An appointment will appear there once the professional accepts and schedules it.');
            $this->notifyHelper(
                $referral,
                'A professional was assigned to your referral',
                'A psychology professional has been assigned to referral #'.$referral->id.'. Their next steps are shared with your adviser.'
            );

            return $referral;
        }, 3);
    }

    public function declineProfessional(Referral $referral, string $reason): void
    {
        DB::transaction(function () use ($referral, $reason) {
            $referral = Referral::lockForUpdate()->findOrFail($referral->id);
            abort_unless(Auth::user()?->is_active && Auth::user()?->role === 'professional' && Auth::user()?->psychologyProfessional?->id === $referral->professional_id && $referral->professional_id, 403);
            abort_unless($referral->approved_at && $referral->help_seeker_consent && $referral->status === Referral::STATUS_PENDING_PROFESSIONAL, 409);
            abort_unless(trim($reason) !== '' && mb_strlen($reason) <= 500, 422);
            $previous = $referral->professional_id;
            app(SupervisionVersions::class)->record($referral, 'Before professional declined assignment');
            $referral->update(['professional_id' => null, 'identity_disclosed' => false, 'status' => Referral::STATUS_NO_PROFESSIONAL_AVAILABLE, 'decline_reason' => $reason]);
            app(SupervisionVersions::class)->record($referral, 'Professional declined assignment; Adviser coordination required');
            SupportAudit::record('professional_assignment_declined', $referral, ['previous_professional_id' => $previous]);
            $this->notifyUser($referral->adviser?->user_account_id, 'Professional assignment declined', 'A referral requires a new professional assignment.', '/adviser/referral/'.$referral->id, 'referral');
            $this->notifySeeker(
                $referral,
                'Your referral is being re-arranged',
                'The professional assigned to your referral could not take it on. Your adviser is arranging another professional, so nothing is needed from you right now.'
            );
            $this->notifyHelper(
                $referral,
                'Referral needs a new professional',
                'The assigned professional could not accept referral #'.$referral->id.'. Your adviser is arranging another professional.'
            );
        }, 3);
    }

    public function acceptReferral(Referral $referral, PsychologyProfessional $professional, array $appointment = []): Referral
    {
        $appointment = Validator::make($appointment, [
            'starts_at' => 'required|date_format:Y-m-d\\TH:i', 'ends_at' => 'required|date_format:Y-m-d\\TH:i',
            'meeting_format' => 'required|in:in_person,video,phone', 'meeting_details' => 'required|string|max:2000',
        ])->validate();

        return DB::transaction(function () use ($referral, $professional, $appointment) {
            PsychologyProfessional::whereKey($professional->id)->lockForUpdate()->firstOrFail();
            $accepted = $this->recordAcceptance(Referral::lockForUpdate()->findOrFail($referral->id), $professional);
            app(ReferralAppointmentService::class)->schedule($accepted, $appointment);

            return $accepted;
        }, 3);
    }

    private function recordAcceptance(Referral $referral, PsychologyProfessional $professional): Referral
    {
        abort_unless(Auth::user()?->role === 'professional' && Auth::user()?->is_active && Auth::user()?->psychologyProfessional?->id === $professional->id && $referral->professional_id === $professional->id && $referral->approved_at && $referral->help_seeker_consent, 403);
        // Two clicks at once: the second one finds the referral already accepted.
        abort_unless($referral->status === Referral::STATUS_PENDING_PROFESSIONAL, 409, $referral->status === Referral::STATUS_IN_PROGRESS ? 'You already accepted this referral. Its case is open.' : 'This referral is no longer waiting for you, so nothing was changed.');
        // Panel comment (Dec 15): accepting starts the case; there is no separate "Start case" step.
        $referral->forceFill([
            'professional_id' => $professional->id,
            'status' => Referral::STATUS_IN_PROGRESS,
            'accepted_at' => now(),
        ])->save();

        $this->transferResponsibility($referral, $professional);

        // The seeker is the person the referral exists for, so they are told
        // directly that a professional has taken their case on.
        $this->notifySeeker(
            $referral,
            'A professional has accepted your referral',
            'A psychology Professional accepted your referral and set your first appointment. See Referrals and appointments for the time and how to join.'
        );

        return $referral->refresh();
    }

    public function updateReferralOutcome(Referral $referral, array $data): Referral
    {
        if (in_array($data['status'] ?? null, [Referral::STATUS_COMPLETED, Referral::STATUS_CLOSED], true)) {
            app(ReferralCompletionService::class)->submit($referral, $data);

            return $referral->refresh();
        }

        return DB::transaction(fn () => $this->recordOutcome(Referral::lockForUpdate()->findOrFail($referral->id), $data), 3);
    }

    private function recordOutcome(Referral $referral, array $data): Referral
    {
        abort_unless(Auth::user()?->role === 'professional' && Auth::user()?->is_active && Auth::user()?->psychologyProfessional?->id === $referral->professional_id && $referral->professional_id, 403);
        $referral->refresh();
        abort_unless($referral->approved_at && $referral->help_seeker_consent && in_array($referral->status, [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS]), 409);
        abort_if($referral->hasPendingCompletion(), 409, 'Awaiting Adviser completion review.');
        $status = $data['status'] ?? $referral->status;
        abort_if($referral->status === Referral::STATUS_IN_PROGRESS && $status === Referral::STATUS_ACCEPTED, 409, 'A case cannot return to the accepted state.');
        abort_unless(in_array($status, [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS]), 422);

        $referral->forceFill([
            'status' => $status,
            'outcome' => $data['outcome'] ?? $referral->outcome,
            'follow_up_required' => (bool) ($data['follow_up_required'] ?? $referral->follow_up_required),
            'follow_up_notes' => $data['follow_up_notes'] ?? $referral->follow_up_notes,
            'completed_at' => $status === Referral::STATUS_COMPLETED ? now() : $referral->completed_at,
            'closed_date' => in_array($status, [Referral::STATUS_CLOSED, Referral::STATUS_COMPLETED], true) ? now() : $referral->closed_date,
        ])->save();

        return $referral->refresh();
    }

    private function validateReferralCriteria(Session $session, array $data): void
    {
        if (! $session->helper_id) {
            throw new \InvalidArgumentException('Referral requires a helper-assigned session.');
        }

        if (empty($data['reason']) && empty($data['referral_reason'])) {
            throw new \InvalidArgumentException('Referral reason is required.');
        }
    }

    /** An open referral already raised against this specific session. */
    private function findOpenReferralForSession(Session $session): ?Referral
    {
        return Referral::where('session_id', $session->id)
            ->whereIn('status', self::OPEN_STATUSES['status'])
            ->first();
    }

    /**
     * An open referral for this session that a Helper recommendation may still
     * update in place, i.e. one that has not yet left adviser review.
     */
    private function findSupersedableReferralForSession(Session $session): ?Referral
    {
        return Referral::where('session_id', $session->id)
            ->whereIn('status', self::SUPERSEDABLE_STATUSES)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Resolve the Adviser who supervises the helper, falling back to the
     * session's reviewer. Returns null when nobody can be resolved, which the
     * caller records as a pending assignment rather than dropping the referral.
     */
    private function resolveAdviserId(?Session $session): ?int
    {
        if (! $session) {
            return null;
        }

        $adviserId = Adviser::whereKey($session->helper?->adviser_id)
            ->whereHas('user', fn ($q) => $q->where('role', 'adviser')->where('is_active', true))->value('id');

        return $adviserId
            ?? Adviser::whereKey($session->review_adviser_id)
                ->whereHas('user', fn ($q) => $q->where('role', 'adviser')->where('is_active', true))->value('id');
    }

    /**
     * Referral priority must never be null: sessions can carry a null risk_level
     * and the column is NOT NULL, so fall back to the lowest priority.
     */
    private function normalisePriority(mixed $value): string
    {
        return Referral::normalisePriority($value);
    }

    /**
     * Escalate a referral that no Adviser can own. Only the case number, reason
     * category and session are exposed; no seeker identity is included.
     */
    private function notifyUnassignedAdviser(Referral $referral): void
    {
        $link = '/moderator/referrals/unassigned';

        foreach (User::whereIn('role', ['moderator', 'admin'])->where('is_active', true)->get() as $recipient) {
            $this->notifyUser(
                $recipient->id,
                'Referral awaiting Adviser assignment',
                'Referral #'.$referral->id.' was raised by a Helper with no assigned Adviser. Assign an Adviser so the recommendation can be reviewed.',
                $link,
                'referral'
            );
        }
    }

    private function validateAdviserAuthorization(Adviser $adviser, Referral $referral): void
    {
        $actor = app(AdviserScope::class)->actor();
        abort_unless($actor->id === $adviser->id, 403);
        app(AdviserScope::class)->referral($referral);
    }

    private function getAvailableProfessional(Referral $referral): ?PsychologyProfessional
    {
        return PsychologyProfessional::where('is_available', true)->whereHas('user', fn ($q) => $q->where('is_active', true))->oldest()->get()
            ->first(fn (PsychologyProfessional $professional) => ! $professional->isFull());
    }

    private function exceedsPeerSupportScope(Referral $referral): bool
    {
        return $referral->isUrgent();
    }

    private function initiateSafetyProtocol(Referral $referral): void
    {
        AuditLog::create([
            'user_account_id' => Auth::id(),
            'action' => 'referral_consent_declined_safety_protocol',
            'module' => 'referrals',
            'description' => 'Referral #'.$referral->id.' exceeded peer-support scope after consent was declined.',
        ]);

        if ($referral->adviser?->user_account_id) {
            $this->notifyUser($referral->adviser->user_account_id, 'Referral consent declined', 'Safety monitoring is required for referral #'.$referral->id.'.', '/adviser/referral/'.$referral->id, 'referral');
        }
    }

    private function notifySeekerPostApprovalConsent(Referral $referral): void
    {
        $seekerUserId = $referral->session?->seeker?->user_account_id;
        // Panel comment (Dec 15): the notice carries the Helper's reason, so the Seeker knows why before opening it.
        $reason = trim((string) $referral->referral_reason);
        $this->notifyUser($seekerUserId, 'A referral is waiting for your decision',
            'A COMPASS Adviser approved a referral for you.'.($reason !== '' ? ' Reason: '.\Illuminate\Support\Str::limit($reason, 200) : '').' Open it to agree or decline.',
            '/seeker/referrals', 'referral');
    }

    private function notifySeekerProvideIdentity(Referral $referral): void
    {
        $seekerUserId = $referral->session?->seeker?->user_account_id;
        $this->notifyUser($seekerUserId, 'Referral approved — provide contact details',
            'A COMPASS Adviser approved the referral and you agreed. One more step: share your contact details. A Professional can only be arranged after you do.',
            '/referrals/'.$referral->id.'/identity', 'referral');
    }

    private function notifySeekerReferralDeclined(Referral $referral): void
    {
        $this->notifyUser($referral->session?->seeker?->user_account_id, 'Referral declined',
            'Your decision is respected. You are not alone — rest, self-care tools, and crisis hotlines are always available to you.',
            '/selfhelp', 'referral');
    }

    private function notifySeekerConsentRequested(Referral $referral): void
    {
        $seekerUserId = $referral->session?->seeker?->user_account_id;
        $this->notifyUser($seekerUserId, 'Referral consent requested', 'Your helper recommended a professional referral. Please review it in the chat window.', '/session/chat', 'referral');
    }

    private function transferResponsibility(Referral $referral, PsychologyProfessional $professional): void
    {
        AuditLog::create([
            'user_account_id' => Auth::id(),
            'action' => 'referral_responsibility_transferred',
            'module' => 'referrals',
            'description' => 'Referral #'.$referral->id.' accepted by professional #'.$professional->id.'.',
        ]);
    }

    private function linkEmergencyHandoff(Referral $referral): bool
    {
        $alerts = EmergencyAlert::where('session_id', $referral->session_id)->whereNotIn('status', ['resolved', 'closed'])->get();
        foreach ($alerts as $alert) {
            $alert->update(['referral_id' => $referral->id, 'professional_referred' => true, 'professional_referred_at' => now()]);
        }

        return $alerts->isNotEmpty();
    }

    private function notifyAdviser(Referral $referral): void
    {
        if ($referral->adviser?->user_account_id) {
            $this->notifyUser($referral->adviser->user_account_id, $referral->isUrgent() ? 'Urgent referral request' : 'New referral request', 'A helper submitted referral #'.$referral->id.($referral->isUrgent() ? ', marked Urgent,' : '').' for review.', '/adviser/referral/'.$referral->id, 'referral');
        }
    }

    private function notifyHelper(Referral $referral, string $title, string $message): void
    {
        $this->notifyUser($referral->helper?->user_account_id, $title, $message, '/helper/cases', 'referral');
    }

    private function notifySeeker(Referral $referral, string $title, string $message): void
    {
        $this->notifyUser($referral->session?->seeker?->user_account_id, $title, $message, '/session/chat', 'referral');
    }

    private function escalateNoProfessional(Referral $referral): void
    {
        $this->notifyUser($referral->adviser?->user_account_id, 'No professional available',
            'An authorized referral needs professional assignment.', '/adviser/referral/'.$referral->id, 'referral');
    }

    private function notifyUser(?int $userId, string $title, string $message, string $link, string $type, ?int $emergencyAlertId = null): void
    {
        if (! $userId) {
            return;
        }

        Notification::create([
            'emergency_alert_id' => $emergencyAlertId,
            'user_account_id' => $userId,
            'title' => $title,
            'message' => $message,
            'notification_type' => $type,
            'type_icon' => $type === 'emergency' ? 'SOS' : 'REF',
            'link' => $link,
        ]);
    }
}
