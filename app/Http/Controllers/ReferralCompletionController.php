<?php

namespace App\Http\Controllers;

use App\Models\Adviser;
use App\Models\Referral;
use App\Models\ReferralCompletionReview;
use App\Services\ReferralCompletionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReferralCompletionController extends Controller
{
    public function submit(Request $request, Referral $referral, ReferralCompletionService $service)
    {
        $this->transition(fn () => $service->submit($referral, $request->only(['outcome', 'follow_up_required', 'follow_up_notes', 'next_support', 'next_support_service'])));

        return back()->with('success', 'Referral completed and closed. The Adviser was notified and can reopen it within '.ReferralCompletionService::REOPEN_DAYS.' days if more support is needed. Any emergency is resolved separately.');
    }

    public function review(Request $request, ReferralCompletionReview $review, ReferralCompletionService $service)
    {
        $this->transition(fn () => $service->review($review, $request->only(['decision', 'review_notes', 'appointments_action', 'appointments_reason'])));

        return back()->with('success', $request->input('decision') === 'confirmed' ? 'Referral completion recorded. Any linked emergency is resolved separately.' : 'Sent back to the Professional for further support. They have been notified.');
    }

    public function assign(Request $request, Referral $referral, ReferralCompletionService $service)
    {
        $data = $request->validate(['adviser_id' => 'required|integer|exists:advisers,id']);
        $this->transition(fn () => $service->assignReviewer($referral, Adviser::findOrFail($data['adviser_id'])));

        return back()->with('success', 'Completion reviewer assigned and notified.');
    }

    private function transition(callable $action): void
    {
        try {
            $action();
        } catch (HttpExceptionInterface $e) {
            if (! in_array($e->getStatusCode(), [409, 422], true)) {
                throw $e;
            }throw ValidationException::withMessages(['completion' => $e->getMessage() ?: 'Refresh the case before trying this action again.']);
        }
    }
}
