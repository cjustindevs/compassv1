<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Services\ReferralWithdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Seeker-withdrawn referrals: the safety review for emergency referrals, and the minimal history record. */
class ReferralWithdrawalController extends Controller
{
    public function __construct(private ReferralWithdrawal $withdrawals) {}

    /** The Professional's view of one withdrawn referral they were assigned. */
    public function professionalShow(int $referral)
    {
        $professional = Auth::user()->psychologyProfessional;
        abort_unless($professional, 403);
        $referral = Referral::with('session.seeker:id,generated_alias')->withdrawn()
            ->where('professional_id', $professional->id)->findOrFail($referral);

        return view('referral-withdrawals.show', [
            'referral' => $referral,
            'canReview' => $referral->awaitingWithdrawalReview() && $this->withdrawals->canReview(Auth::user(), $referral),
            'reviewAction' => route('professional.withdrawals.review', $referral->id),
            'backUrl' => route('professional.referrals', ['tab' => 'completed']),
        ]);
    }

    public function professionalReview(Request $request, int $referral)
    {
        $professional = Auth::user()->psychologyProfessional;
        abort_unless($professional, 403);
        $referral = Referral::withdrawn()->where('professional_id', $professional->id)->findOrFail($referral);

        return $this->record($request, $referral, route('professional.withdrawals.show', $referral->id));
    }

    /** Moderators: safety reviews waiting, then the minimal history of withdrawn referrals. */
    public function moderatorIndex()
    {
        return view('referral-withdrawals.moderator', [
            'pending' => Referral::with('session.seeker:id,generated_alias', 'professional:id,first_name,last_name')
                ->where('status', Referral::STATUS_WITHDRAWAL_REVIEW)->orderBy('withdrawn_at')->get(),
            'history' => Referral::where('status', Referral::STATUS_WITHDRAWN)
                ->select(['id', 'status', 'referral_date', 'created_at', 'withdrawn_at', 'withdrawal_reviewed_at'])
                ->orderByDesc('withdrawn_at')->paginate(20),
        ]);
    }

    public function moderatorReview(Request $request, int $referral)
    {
        return $this->record($request, Referral::withdrawn()->findOrFail($referral), route('moderator.referral-withdrawals'));
    }

    private function record(Request $request, Referral $referral, string $back)
    {
        $data = $request->validate([
            'outcome' => 'required|in:'.implode(',', array_keys(ReferralWithdrawal::OUTCOMES)),
            'notes' => 'required|string|min:20|max:2000',
        ], [
            'outcome.required' => 'Choose the outcome of the safety assessment.',
            'notes.required' => 'Describe the safety assessment.',
            'notes.min' => 'Describe the safety assessment in at least 20 characters.',
        ]);
        $problem = $this->withdrawals->recordSafetyReview($referral, Auth::user(), $data['outcome'], $data['notes']);
        if ($problem) {
            return redirect($back)->with('error', $problem);
        }

        return redirect($back)->with('success', $data['outcome'] === ReferralWithdrawal::OUTCOME_CONCERN
            ? 'Safety review recorded. An emergency case was opened and the emergency responders were alerted. Referral #'.$referral->id.' is now Withdrawn by Seeker.'
            : 'Safety review recorded. Referral #'.$referral->id.' is now Withdrawn by Seeker.');
    }
}
