<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Services\AdviserScope;
use App\Services\ReferralManagementService;
use App\Traits\BroadcastsSafely;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdviserReferralController extends Controller
{
    use BroadcastsSafely;

    /**
     * Show the referral queue
     */
    private function referralId($reference): int
    {
        if (ctype_digit((string) $reference) && strlen((string) $reference) < 20) {
            return (int) $reference;
        }
        try {
            $value = Crypt::decryptString(hex2bin($reference));
            abort_unless(ctype_digit($value), 404);

            return (int) $value;
        } catch (\Throwable $e) {
            abort(404);
        }
    }

    public function index()
    {
        $adviserId = app(AdviserScope::class)->actor()->id;

        // Completions to check: reports still waiting on the old confirm step, and referrals a Professional
        // completed (closed) that the Adviser can still reopen.
        $completionPending = Referral::where('adviser_id', $adviserId)->where('help_seeker_consent', true)
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('status', Referral::ACTIVE_STATUSES)->whereHas('completionReviews', fn ($q) => $q->where('review_status', 'pending')))
                ->orWhere(fn ($q) => $q->where('status', Referral::STATUS_COMPLETED)->where('completed_at', '>=', now()->subDays(\App\Services\ReferralCompletionService::REOPEN_DAYS))
                    ->whereHas('completionReviews', fn ($q) => $q->where('review_status', \App\Services\ReferralCompletionService::CLOSED))))
            ->latest('id')->get();

        // Get pending referrals (awaiting adviser review)
        $pendingReferrals = Referral::with(['session.seeker:id,id,generated_alias', 'helper:id,id,first_name,last_name', 'helper.user:id,id,name'])
            ->whereIn('status', [Referral::STATUS_PENDING_ADVISER, Referral::STATUS_CONSENT_REQUESTED])
            ->forAdviser($adviserId)
            ->urgentFirst()
            ->latest('created_at')->latest('id')
            ->paginate(15, ['*'], 'pending_page')->withQueryString();

        // Get approved referrals (awaiting professional)
        $approvedReferrals = Referral::with(['session.seeker:id,id,generated_alias', 'helper:id,id,first_name,last_name', 'professional:id,id,first_name,last_name'])
            ->whereIn('status', [Referral::STATUS_PENDING_CONSENT, Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE, Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS])
            ->forAdviser($adviserId)
            ->latest('created_at')->latest('id')
            ->paginate(15, ['*'], 'approved_page')->withQueryString();

        // Get completed referrals
        $completedReferrals = Referral::with(['session.seeker:id,id,generated_alias', 'helper:id,id,first_name,last_name', 'professional:id,id,first_name,last_name'])
            ->whereIn('status', [Referral::STATUS_COMPLETED, Referral::STATUS_CLOSED, Referral::STATUS_DECLINED])
            ->forAdviser($adviserId)
            ->orderBy('updated_at', 'desc')
            ->paginate(15, ['*'], 'completed_page')->withQueryString();

        // Withdrawn by the Seeker: only the referral ID and dates are listed.
        $withdrawnReferrals = Referral::withdrawn()->forAdviser($adviserId)
            ->select(['id', 'status', 'referral_date', 'created_at', 'withdrawn_at', 'withdrawal_reviewed_at'])
            ->orderByDesc('withdrawn_at')
            ->paginate(15, ['*'], 'withdrawn_page')->withQueryString();

        // Get statistics
        $totalPending = $pendingReferrals->total();
        $totalApproved = $approvedReferrals->total();
        $emergencyCount = Referral::whereIn('status', [Referral::STATUS_PENDING_ADVISER, Referral::STATUS_CONSENT_REQUESTED])
            ->forAdviser($adviserId)->urgent()->count();

        // Get professionals list for assignment
        $professionals = PsychologyProfessional::with('user')->whereHas('user', fn ($q) => $q->approved())->limit(50)->get();

        return view('adviser.referrals', compact(
            'pendingReferrals',
            'approvedReferrals',
            'completedReferrals',
            'withdrawnReferrals',
            'totalPending',
            'totalApproved',
            'emergencyCount',
            'professionals',
            'completionPending'
        ));
    }

    /**
     * Show referral detail
     */
    public function show($id)
    {
        $referral = Referral::with([
            'session',
            'session.seeker',
            'session.helper',
            'session.concern',
            'helper',
            'helper.user',
            'adviser',
            'professional',
        ])->findOrFail($this->referralId($id));

        if ($referral->isWithdrawn()) {
            // Withdrawn by the Seeker: only the minimal record, also for the Adviser coordinating an emergency on the session.
            $adviserId = app(AdviserScope::class)->actor()->id;
            abort_unless(Referral::whereKey($referral->id)->forAdviser($adviserId)->exists()
                || $referral->session?->emergencyAlerts()->where('adviser_id', $adviserId)->exists(), 403);
        } else {
            $this->authorizeReferral($referral);
        }
        if (ctype_digit((string) $id) && strlen((string) $id) < 20) {
            return redirect()->route('adviser.referral.show', $referral->case_reference);
        }
        if ($referral->isWithdrawn()) {
            return view('referral-withdrawals.show', ['referral' => $referral, 'canReview' => false, 'reviewAction' => null,
                'backUrl' => route('adviser.referrals')]);
        }

        // Get the session report if exists
        $sessionReport = $referral->session->report ?? null;

        // Panel, Dec 23: available Professionals who are online now are listed first, then by name.
        $onlineSince = now()->subMinutes(\App\Services\ReferralMessages::ONLINE_MINUTES);
        $available = PsychologyProfessional::with('user')->where('is_available', true)->whereHas('user', fn ($q) => $q->where('is_active', true)->where('role', 'professional'))->get()
            ->sortBy([fn ($a, $b) => (int) ($b->user?->last_seen_at?->gte($onlineSince) ?? false) <=> (int) ($a->user?->last_seen_at?->gte($onlineSince) ?? false),
                fn ($a, $b) => strcmp((string) $a->full_name, (string) $b->full_name)])->values();
        // Professionals at their maximum caseload are left out of every choice on this page.
        $professionals = $available->reject(fn ($professional) => $professional->isFull())->values();
        $fullProfessionals = $available->count() - $professionals->count();

        return view('adviser.referral-detail', compact('referral', 'sessionReport', 'professionals', 'fullProfessionals'));
    }

    /**
     * Approve a referral
     */
    public function approve(Request $request, $id)
    {
        $referral = Referral::findOrFail($this->referralId($id));
        $this->authorizeReferral($referral);
        $data = $request->validate(['review_notes' => 'required|string|max:1000', 'planned_professional_id' => 'nullable|integer|exists:psychology_professionals,id',
            'professional_id' => 'prohibited', 'consent_obtained' => 'prohibited']);
        $this->transition(fn () => app(ReferralManagementService::class)->reviewReferral($referral, Auth::user()->adviser,
            ['approved' => true, 'notes' => $data['review_notes'], 'planned_professional_id' => $data['planned_professional_id'] ?? null]), 'review_notes');

        return redirect()->route('adviser.referrals')->with('success', ! empty($data['planned_professional_id'])
            ? 'Referral approved. When the Seeker agrees and shares contact details, it goes to the Professional you chose automatically.'
            : 'Referral approved. The Seeker decides next; choose a Professional once they share contact details.');
    }

    /**
     * Reject a referral
     */
    public function reject(Request $request, $id)
    {
        $referral = Referral::findOrFail($this->referralId($id));
        $this->authorizeReferral($referral);
        $data = $request->validate(['rejection_reason' => 'required|string|min:10|max:1000']);
        $this->transition(fn () => app(ReferralManagementService::class)->clarify($referral, $data['rejection_reason']), 'rejection_reason');

        return redirect()->route('adviser.referrals')->with('info', 'Returned to the Helper with your comments. Approval stays pending until you review the revision.');
    }

    /** Final rejection is separate from returning a recommendation for revision. */
    public function decline(Request $request, $id)
    {
        $referral = Referral::findOrFail($this->referralId($id));
        $this->authorizeReferral($referral);
        $data = $request->validate(['rejection_reason'=>'required|string|min:10|max:1000']);
        $this->transition(fn () => app(ReferralManagementService::class)->reviewReferral($referral, Auth::user()->adviser,
            ['approved'=>false, 'decline_reason'=>$data['rejection_reason']]), 'rejection_reason');

        return redirect()->route('adviser.referrals')->with('success', 'Referral rejected. The Helper and Seeker were notified. Any emergency remains a separate review.');
    }

    /**
     * Request more information
     */
    public function requestInfo(Request $request, $id)
    {
        $referral = Referral::findOrFail($this->referralId($id));

        $this->authorizeReferral($referral);

        $request->validate([
            'info_request' => 'required|string|min:10|max:2000',
        ]);

        $this->transition(fn () => app(ReferralManagementService::class)->clarify($referral, $request->info_request), 'info_request');

        return redirect()->route('adviser.referrals')
            ->with('info', 'Additional information requested from helper.');
    }

    /**
     * Assign a professional to a referral
     */
    public function assignProfessional(Request $request, $id)
    {
        $referral = Referral::findOrFail($this->referralId($id));
        $this->authorizeReferral($referral);
        $data = $request->validate(['professional_id' => 'required|integer|exists:psychology_professionals,id', 'reason' => 'required|string|max:1000']);
        $this->transition(fn () => app(ReferralManagementService::class)->assignProfessional($referral, (int) $data['professional_id'], $data['reason']), 'professional_id');

        return back()->with('success', 'Professional assigned and an in-system notification sent. Identity release remains a separate action.');
    }

    /** The Seeker agreed but has not shared contact details yet; a Professional cannot be assigned until they do. */
    public function remindContact($id)
    {
        $referral = Referral::findOrFail($this->referralId($id));
        $this->authorizeReferral($referral);
        abort_unless($referral->approved_at && $referral->help_seeker_consent && in_array($referral->status, [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_NO_PROFESSIONAL_AVAILABLE], true), 409, 'This referral is not waiting for the Seeker\'s contact details.');
        if (app(\App\Services\IdentityVaultService::class)->hasCurrentSubmission($referral)) {
            return back()->with('error', 'The Seeker has already shared their contact details.');
        }
        $seekerUserId = $referral->session?->seeker?->user_account_id;
        abort_unless($seekerUserId, 409, 'This Seeker account is no longer available.');
        $title = 'Share your contact details to continue your referral';
        if (\App\Models\Notification::withoutGlobalScopes()->where('user_account_id', $seekerUserId)->where('title', $title)->where('created_at', '>=', now()->subHour())->exists()) {
            return back()->with('error', 'A reminder was already sent in the last hour.');
        }
        \App\Models\Notification::create(['user_account_id' => $seekerUserId, 'title' => $title,
            'message' => 'You agreed to referral #'.$referral->id.'. A COMPASS Adviser can arrange your Professional once you share how they can reach you. Open Referrals and choose Provide contact details.',
            'notification_type' => 'referral', 'link' => '/seeker/referrals']);
        \App\Services\SupportAudit::record('referral_contact_reminder_sent', $referral);

        return back()->with('success', 'Reminder sent. The Seeker will see it in their notifications.');
    }

    private function transition(callable $action, string $field): void
    {
        try {
            $action();
        } catch (HttpExceptionInterface $exception) {
            // Browser forms should explain unmet workflow prerequisites on the page.
            // Keep authorization failures and unexpected server errors unchanged.
            if (! in_array($exception->getStatusCode(), [409, 422], true)) {
                throw $exception;
            }
            throw ValidationException::withMessages([
                $field => $exception->getMessage() ?: 'This referral has changed. Refresh its status before trying again.',
            ]);
        }
    }

    private function authorizeReferral(Referral $referral): void
    {
        app(AdviserScope::class)->referral($referral);
    }
}
