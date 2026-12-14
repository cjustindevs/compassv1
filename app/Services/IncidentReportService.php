<?php

namespace App\Services;

use App\Events\IncidentReported;
use App\Events\IncidentResolved;
use App\Models\Adviser;
use App\Models\IncidentReport;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncidentReportService
{
    public const CATEGORIES = [
        'emergency_risk_disclosure',
        'suicidal_ideation',
        'threat_to_others',
        'abuse_disclosure',
        'breach_of_confidentiality',
        'inappropriate_user_behavior',
        'harassment',
        'technical_issue',
        'unauthorized_access',
        'helper_ethical_concern',
        'referral_process_concern',
        'emergency_flag',
    ];

    public function createIncidentReport(array $data): IncidentReport
    {
        $actor=Auth::user(); abort_unless($actor && $actor->is_active && in_array($actor->role,['helper','adviser','moderator']),403);
        if (!empty($data['session_id'])) {
            $session=\App\Models\Session::findOrFail($data['session_id']);
            abort_unless(($actor->role==='helper' && $actor->helper?->id===$session->helper_id) || ($actor->role==='adviser' && $actor->adviser?->id===$session->helper?->adviser_id) || $actor->role==='moderator',403);
        }
        $this->validateIncidentData($data);

        $incident = IncidentReport::create([
            'session_id' => $data['session_id'] ?? null,
            'user_account_id' => Auth::id(),
            'moderator_id' => $data['moderator_id'] ?? null,
            'incident_category' => $data['category'] ?? $data['incident_category'],
            'description' => $data['description'],
            'immediate_action' => $data['immediate_action'] ?? null,
            'risk_level' => $data['risk_level'] ?? 'moderate',
            'recommendation' => $data['recommendation'] ?? null,
            'comments' => $data['comments'] ?? null,
            'status' => 'open',
            'reported_at' => now(),
            'is_confidential' => $data['is_confidential'] ?? true,
        ]);

        $this->notifyIncident($incident);
        event(new IncidentReported($incident));

        return $incident;
    }

    public function reviewIncident(IncidentReport $incident, array $data): IncidentReport
    {
        return DB::transaction(function () use ($incident, $data) {
            $incident = IncidentReport::lockForUpdate()->findOrFail($incident->id);
            $this->authorizeHandler($incident);
            $this->requireOpen($incident);
            $incident->forceFill([
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_comments' => $data['comments'] ?? null,
                'status' => 'under_review',
            ])->save();

            return $incident->refresh();
        });
    }

    public function escalateIncident(IncidentReport $incident, array $data): IncidentReport
    {
        abort_unless(Auth::user()?->role === 'adviser' && Auth::user()?->is_active,403);
        $incident = DB::transaction(function () use ($incident, $data) {
            $incident = IncidentReport::lockForUpdate()->findOrFail($incident->id);
            $this->authorizeHandler($incident);
            $this->requireOpen($incident);
            // Incidents are escalated only to active staff who handle them, never to a Seeker or Helper.
            $recipient = User::whereKey($data['escalated_to'] ?? 0)->where('is_active', true)->whereIn('role', ['moderator', 'adviser'])->first();
            if (! $recipient) {
                throw ValidationException::withMessages(['escalated_to' => 'Choose an active Moderator or Adviser.']);
            }
            $incident->forceFill([
                'status' => 'escalated',
                'escalated_at' => now(),
                'escalated_to' => $recipient->id,
                'escalation_reason' => $data['reason'] ?? null,
            ])->save();

            return $incident;
        });

        $this->notifyUser($incident->escalated_to, 'Incident escalated', 'Incident #' . $incident->id . ' was escalated to you.',
            User::find($incident->escalated_to)?->role === 'adviser' ? '/adviser/dashboard' : '/moderator/emergency', 'incident');

        return $incident->refresh();
    }

    public function resolveIncident(IncidentReport $incident, array $data): IncidentReport
    {
        abort_unless(in_array(Auth::user()?->role,['adviser','moderator']) && Auth::user()?->is_active,403);
        $incident = DB::transaction(function () use ($incident, $data) {
            $incident = IncidentReport::lockForUpdate()->findOrFail($incident->id);
            abort_if($incident->risk_level === 'emergency' || in_array($incident->incident_category,['emergency_flag','classification_emergency']),403,'Use the dedicated Adviser emergency review.');
            $this->authorizeHandler($incident);
            $this->requireOpen($incident);
            $incident->forceFill([
                'status' => 'resolved',
                'resolved_at' => now(),
                'resolved_by' => Auth::id(),
                'resolution_summary' => $data['resolution_summary'] ?? null,
                'corrective_actions' => $data['corrective_actions'] ?? null,
            ])->save();

            return $incident;
        });

        $this->notifyResolution($incident);
        event(new IncidentResolved($incident));

        return $incident->refresh();
    }

    public function closeIncident(IncidentReport $incident, array $data): IncidentReport
    {
        abort_unless(in_array(Auth::user()?->role,['adviser','moderator']) && Auth::user()?->is_active,403);

        return DB::transaction(function () use ($incident, $data) {
            $incident = IncidentReport::lockForUpdate()->findOrFail($incident->id);
            abort_if($incident->risk_level === 'emergency' || in_array($incident->incident_category,['emergency_flag','classification_emergency']),403,'Use the dedicated Adviser emergency review.');
            $this->authorizeHandler($incident);
            abort_if($incident->status === 'closed', 409, 'This incident is already closed.');
            $incident->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => Auth::id(),
                'closure_notes' => $data['closure_notes'] ?? null,
            ])->save();

            return $incident->refresh();
        });
    }

    private function validateIncidentData(array $data): void
    {
        $category = $data['category'] ?? $data['incident_category'] ?? null;

        if (! $category || empty($data['description'])) {
            throw new \InvalidArgumentException('Incident category and description are required.');
        }

        if (! in_array($category, self::CATEGORIES, true)) {
            throw new \InvalidArgumentException('Invalid incident category.');
        }
    }

    /**
     * Moderators handle any incident. An Adviser handles an incident about a session only when that
     * session is within their supervision; general incidents (no session) are open to any Adviser.
     */
    private function authorizeHandler(IncidentReport $incident): void
    {
        $actor = Auth::user();
        abort_unless($actor?->is_active && in_array($actor->role, ['moderator', 'adviser'], true), 403);
        if ($actor->role === 'adviser' && $incident->session_id && ($session = \App\Models\Session::find($incident->session_id))) {
            app(\App\Services\AdviserScope::class)->session($session);
        }
    }

    /** Review, escalation and resolution apply only to an incident that is still open. */
    private function requireOpen(IncidentReport $incident): void
    {
        abort_unless(in_array($incident->status, ['open', 'under_review', 'escalated'], true), 409, 'This incident is already '.$incident->status.'.');
    }

    private function notifyIncident(IncidentReport $incident): void
    {
        foreach (Moderator::pluck('user_account_id') as $userId) {
            $this->notifyUser($userId, 'Incident reported', 'Incident #' . $incident->id . ' requires review.', '/moderator/emergency', 'incident');
        }

        if (in_array($incident->risk_level, ['high', 'emergency'], true)) {
            foreach (Adviser::pluck('user_account_id') as $userId) {
                $this->notifyUser($userId, 'High-risk incident reported', 'Incident #' . $incident->id . ' requires adviser review.', '/adviser/dashboard', 'incident');
            }
        }
    }

    private function notifyResolution(IncidentReport $incident): void
    {
        $this->notifyUser($incident->user_account_id, 'Incident resolved', 'Incident #' . $incident->id . ' has been resolved.', '/notifications', 'incident');

        if ($incident->reviewed_by) {
            $this->notifyUser($incident->reviewed_by, 'Incident resolved', 'Incident #' . $incident->id . ' has been resolved.', '/moderator/emergency', 'incident');
        }
    }

    private function notifyUser(?int $userId, string $title, string $message, string $link, string $type): void
    {
        if (! $userId) {
            return;
        }

        Notification::create([
            'user_account_id' => $userId,
            'title' => $title,
            'message' => $message,
            'notification_type' => $type,
            'type_icon' => 'IR',
            'link' => $link,
        ]);
    }
}
