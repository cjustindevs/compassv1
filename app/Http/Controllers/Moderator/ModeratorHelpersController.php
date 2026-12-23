<?php

namespace App\Http\Controllers\Moderator;

use App\Http\Controllers\Controller;
use App\Models\Helper;
use App\Models\Moderator;
use App\Models\ModeratorGuidanceNote;
use App\Models\ModeratorPairing;
use App\Models\Session;
use App\Models\SessionReport;
use App\Services\AdviserEvaluationService;
use App\Services\HelperEligibilityService;
use App\Services\ModeratorDuties;
use App\Services\ModeratorEvaluations;
use App\Services\ModeratorPairings;
use App\Services\SupportAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel, Dec 23: My Helpers. A Moderator sees the Helpers paired with them (at most 10 for the semester),
 * pairs Helpers with Moderators, keeps private guidance notes, and evaluates their Helpers' sessions.
 */
class ModeratorHelpersController extends Controller
{
    private function moderator(Request $request): Moderator
    {
        abort_unless($request->user()?->role === 'moderator' && $request->user()->is_active, 403);

        return $request->user()->moderator ?? abort(403, 'No Moderator profile is linked to this account.');
    }

    public function index(Request $request): View
    {
        $moderator = $this->moderator($request);
        app(ModeratorPairings::class)->endStale();
        $pairings = ModeratorPairing::current()->where('moderator_id', $moderator->id)->with('helper.user', 'helper.adviser')->orderBy('id')->get();
        $helperIds = $pairings->pluck('helper_id');
        $live = Session::whereIn('helper_id', $helperIds)->where('session_status', Session::STATUS_ACTIVE)->get()->keyBy('helper_id');
        $eligibility = app(HelperEligibilityService::class);
        $competency = app(\App\Services\CompetencySummary::class)->forHelpers($helperIds);
        $cards = $pairings->map(fn (ModeratorPairing $pairing) => [
            'pairing' => $pairing,
            'competency' => $competency->get($pairing->helper_id),
            'helper' => $pairing->helper,
            'live' => $live->get($pairing->helper_id),
            'available' => $pairing->helper ? $eligibility->allows($pairing->helper) : false,
            'notes' => ModeratorGuidanceNote::where('moderator_id', $moderator->id)->where('helper_id', $pairing->helper_id)->latest('id')->limit(5)->get(),
        ]);
        $unpaired = Helper::with('user')->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->whereNotIn('id', ModeratorPairing::current()->select('helper_id'))->orderBy('first_name')->get();
        $moderators = Moderator::with('user')->whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('first_name')->get()
            ->map(fn (Moderator $m) => $m->setAttribute('paired_count', ModeratorPairing::current()->where('moderator_id', $m->id)->count()));
        $allPairings = ModeratorPairing::current()->with('helper', 'moderator')->orderBy('moderator_id')->get();
        $evaluations = app(ModeratorEvaluations::class)->pendingFor($moderator);
        $onDuty = app(ModeratorDuties::class)->onDuty();
        $semesterEnd = config('analytics.semester_end');

        return view('moderator.helpers', compact('moderator', 'cards', 'unpaired', 'moderators', 'allPairings', 'evaluations', 'onDuty', 'semesterEnd'));
    }

    public function pair(Request $request): RedirectResponse
    {
        $this->moderator($request);
        $data = $request->validate([
            'helper_id' => 'required|integer|exists:helpers,id',
            'moderator_id' => 'required|integer|exists:moderators,id',
            'semester' => 'required|string|max:60',
            'ends_on' => 'required|date|after_or_equal:today',
        ], ['ends_on.after_or_equal' => 'The semester end date cannot be in the past.', 'semester.required' => 'Name the semester, for example 2nd Semester 2026–2027.']);
        $pairing = app(ModeratorPairings::class)->pair(Helper::with('user')->findOrFail($data['helper_id']), Moderator::with('user')->findOrFail($data['moderator_id']), $data['semester'], $data['ends_on']);

        return back()->with('success', $pairing->helper->full_name.' is paired with '.$pairing->moderator->full_name.' until '.$pairing->ends_on->format('M d, Y').'.');
    }

    public function endPairing(Request $request, ModeratorPairing $pairing): RedirectResponse
    {
        $this->moderator($request);
        $data = $request->validate(['reason' => 'required|string|min:5|max:200']);
        app(ModeratorPairings::class)->end($pairing, $data['reason']);

        return back()->with('success', 'Pairing ended.');
    }

    /** A private guidance note: only the Moderator who wrote it reads it. */
    public function storeNote(Request $request, Helper $helper): RedirectResponse
    {
        $moderator = $this->moderator($request);
        abort_unless(app(ModeratorPairings::class)->isPaired($moderator, $helper->id), 403, 'You can keep notes only about Helpers paired with you.');
        $data = $request->validate(['body' => 'required|string|min:5|max:2000', 'session_id' => 'nullable|integer|exists:counseling_sessions,id']);
        $sessionId = isset($data['session_id']) && Session::whereKey($data['session_id'])->where('helper_id', $helper->id)->exists() ? (int) $data['session_id'] : null;
        $note = ModeratorGuidanceNote::create(['moderator_id' => $moderator->id, 'helper_id' => $helper->id, 'session_id' => $sessionId, 'body' => trim($data['body'])]);
        SupportAudit::record('moderator_guidance_note_saved', $note, ['helper_id' => $helper->id]);

        return back()->with('success', 'Guidance note saved. Only you can read it.');
    }

    public function evaluate(Request $request, SessionReport $report): View|RedirectResponse
    {
        $moderator = $this->moderator($request);
        $report->load('session.helper', 'session.seeker', 'session.concern');
        if (! app(ModeratorEvaluations::class)->canEvaluate($report, $moderator)) {
            return redirect()->route('moderator.my-helpers')->with('info', 'This session can no longer be evaluated by you. It was evaluated, or your duty ended and the Adviser evaluates it.');
        }
        SupportAudit::record('session_documentation_viewed', $report, ['purpose' => 'moderator_evaluation']);
        $due = app(ModeratorEvaluations::class)->dueAt($report);

        return view('moderator.evaluate', compact('report', 'due'));
    }

    public function storeEvaluation(Request $request, SessionReport $report): RedirectResponse
    {
        $moderator = $this->moderator($request);
        $data = $request->validate([
            'active_listening' => 'required|integer|min:1|max:5', 'empathy' => 'required|integer|min:1|max:5',
            'respect_professionalism' => 'required|integer|min:1|max:5', 'ethical_practices' => 'required|integer|min:1|max:5',
            'referral_accuracy' => 'required|integer|min:1|max:5',
            'strengths' => 'nullable|string|max:1000', 'improvement_areas' => 'nullable|string|max:1000', 'recommendations' => 'nullable|string|max:1000',
            'recommended_action' => 'required|string|max:255',
        ], ['*.required' => 'Rate every skill from 1 to 5.', 'recommended_action.required' => 'Choose the recommended action.']);
        $service = app(AdviserEvaluationService::class);
        try {
            $service->save($report, $data, $moderator);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if (! in_array($e->getStatusCode(), [403, 409], true)) {
                throw $e;
            }

            return redirect()->route('moderator.my-helpers')->with('info', $e->getMessage());
        }

        return redirect()->route('moderator.my-helpers')->with($service->lastSaveWasUnchanged ? 'info' : 'success',
            $service->lastSaveWasUnchanged ? 'This session was already evaluated, so nothing was changed.' : 'Evaluation saved. The Helper and their Adviser can see it.');
    }
}
