<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\PsychologyProfessional;
use App\Services\AdviserEmergencyService;
use App\Services\AdviserScope;
use App\Services\ReferralManagementService;
use App\Services\SupportAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdviserEmergencyController extends Controller
{
    public function index(Request $request): View
    {
        $adviser = app(AdviserScope::class)->actor();
        $filters = $request->validate(['tab'=>'nullable|in:active,resolved','q'=>'nullable|string|max:100']);
        $tab = $filters['tab'] ?? 'active';
        $search = trim($filters['q'] ?? '');
        $baseQuery = EmergencyAlert::with(['session.seeker', 'session.helper.adviser', 'adviser', 'referral'])
            ->visibleForAdviser($adviser->id);
        $activeCount = (clone $baseQuery)->whereNotIn('status',['resolved','closed'])->count();
        $resolvedCount = (clone $baseQuery)->where('status','resolved')->count();
        $totalEmergencies = (clone $baseQuery)->count();
        if ($search !== '') $baseQuery->where(function ($q) use ($search) {
            if (ctype_digit(ltrim($search,'#'))) $q->orWhere('id',(int)ltrim($search,'#'));
            $term = '%'.mb_strtolower($search).'%';
            $q->orWhereHas('session.seeker',fn ($s) => $s->whereRaw('LOWER(generated_alias) LIKE ?',[$term]))
                ->orWhereHas('session.helper',fn ($h) => $h->whereRaw('LOWER(first_name) LIKE ?',[$term])->orWhereRaw('LOWER(last_name) LIKE ?',[$term]));
        });

        $openAlerts = (clone $baseQuery)->whereNotIn('status', ['resolved', 'closed'])->latest('triggered_at')->latest('id')->paginate(10, ['*'], 'open_page')->withQueryString();
        $resolvedAlerts = (clone $baseQuery)->where('status', 'resolved')->orderByRaw('CASE WHEN resolved_at IS NULL THEN 1 ELSE 0 END')->latest('resolved_at')->latest('id')->paginate(10, ['*'], 'resolved_page')->withQueryString();

        return view('adviser.emergencies', compact('openAlerts', 'resolvedAlerts', 'totalEmergencies','activeCount','resolvedCount','tab','search'));
    }

    public function show(int $id): View
    {
        $adviser = app(AdviserScope::class)->actor();
        $alert = EmergencyAlert::with(['session.seeker', 'session.helper', 'adviser'])->visibleForAdviser($adviser->id)->findOrFail($id);
        if ((int) $alert->adviser_id !== (int) $adviser->id && (int) $alert->session?->helper?->adviser_id !== (int) $adviser->id) {
            return view('adviser.emergency-coordination', compact('alert'));
        }
        $this->authorizeAlert($alert);
        $alert->load(['session.report', 'session.screeningResponses', 'session.concern', 'referral']);
        $professionals = PsychologyProfessional::where('is_available', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true)->where('role', 'professional'))
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->get();

        SupportAudit::record('emergency_documentation_viewed', $alert, ['purpose' => 'emergency_review']);

        $coordinators = app(\App\Services\EmergencyCoordinator::class)->candidates()->where('id', '!=', $alert->adviser_id ?? 0)
            ->orderBy('first_name')->orderBy('last_name')->get();
        // The coordination tools (record an action, guide the Helper, assign a Helper, timeline) sit on this page too.
        $coordination = app(\App\Http\Controllers\EmergencyCoordinationController::class)->data('emergency_alerts', $alert->id);

        return view('adviser.emergency-detail', compact('alert', 'professionals', 'coordinators') + $coordination);
    }

    public function transferCoordinator(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['adviser_id' => 'required|integer|exists:advisers,id',
            'expected_adviser_id' => 'present|nullable|integer', 'handoff_reason' => 'required|string|min:10|max:1000']);
        abort_unless(mb_strlen(trim($data['handoff_reason'])) >= 10, 422);
        app(\App\Services\EmergencyCoordinator::class)->transfer(EmergencyAlert::findOrFail($id), (int) $data['adviser_id'],
            isset($data['expected_adviser_id']) ? (int) $data['expected_adviser_id'] : null, trim($data['handoff_reason']));
        return redirect()->route('adviser.emergencies.show', $id)->with('success', 'Emergency coordinator updated. The new coordinator was notified.');
    }

    public function resolve(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'resolution_outcome' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\CaseResolution::OUTCOMES))],
            'resolution_notes' => 'required|string|max:1000',
        ], ['resolution_outcome.required' => 'Choose how the emergency ended.', 'resolution_outcome.in' => 'Choose how the emergency ended.']);

        $alert = EmergencyAlert::findOrFail($id);
        app(AdviserEmergencyService::class)->record($alert, 'resolved', $validated['resolution_notes'], $validated['resolution_outcome']);
        $open = $alert->fresh()->case_resolved_at ? null : $alert->fresh()->referral;

        return redirect()->route('adviser.emergencies')->with('success', $open
            ? 'Emergency resolved. The case is resolved when referral #'.$open->id.' finishes.'
            : 'Emergency resolved. The case is resolved.');
    }

    public function action(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:acknowledged,instruction,coordination,rejected', 'notes' => 'required|string|max:2000']);
        app(AdviserEmergencyService::class)->record(EmergencyAlert::findOrFail($id), $data['action'], $data['notes']);

        return back()->with('success', 'Emergency action recorded.');
    }

    private function authorizeAlert(EmergencyAlert $alert): void
    {
        app(AdviserScope::class)->emergency($alert);
        $adviserId = Auth::user()->adviser->id;
        $helperId = $alert->session?->helper_id;

        abort_unless($alert->adviser_id === $adviserId || ($helperId && $this->helperIds()->contains($helperId)), 403, 'You are not authorized to manage this emergency alert.');
    }

    /** The one emergency-to-referral action: the coordinator sends an urgent referral to the Professional they choose. */
    public function sendReferral(Request $request, int $id): RedirectResponse
    {
        $alert = EmergencyAlert::with('session.helper')->findOrFail($id);
        $this->authorizeAlert($alert);
        $data = $request->validate(['professional_id' => 'required|integer|exists:psychology_professionals,id', 'referral_reason' => 'required|string|min:10|max:2000'],
            ['referral_reason.min' => 'Give the reason in at least 10 characters. The Seeker reads it.', 'professional_id.required' => 'Choose the Professional.']);
        try {
            $referral = app(ReferralManagementService::class)->referFromEmergency($alert, Auth::user()->adviser, (int) $data['professional_id'], $data['referral_reason']);
        } catch (HttpExceptionInterface $exception) {
            if (! in_array($exception->getStatusCode(), [409, 422], true)) {
                throw $exception;
            }
            throw ValidationException::withMessages(['referral_reason' => $exception->getMessage() ?: 'The referral could not be sent. Refresh the page.']);
        }

        return back()->with('success', 'Referral #'.$referral->id.' sent. The Seeker was asked to agree and share contact details; it then goes straight to the Professional you chose.');
    }

    private function helperIds()
    {
        app(AdviserScope::class)->actor();

        return Helper::where('adviser_id', Auth::user()->adviser?->id)->pluck('id');
    }
}
