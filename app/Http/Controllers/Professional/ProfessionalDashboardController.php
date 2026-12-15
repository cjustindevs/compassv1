<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Services\AnalyticsPeriod;
use App\Services\ProfessionalAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfessionalDashboardController extends Controller
{
    public function index(Request $request, ProfessionalAnalytics $reporting)
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        $professionalId = $professional->id;
        $period = AnalyticsPeriod::fromRequest($request);
        $analyticsDates = $period->dates();
        try {
            $analytics = $reporting->data($professionalId, $period);
        } catch (\Throwable $exception) {
            report($exception);
            $analytics = null;
        }

        $avgResponseHours = $analytics['response_hours'] ?? null;
        $today = app(\App\Services\ProfessionalToday::class)->for($professional);

        $indicators = app(\App\Services\DashboardIndicators::class)->professional($request->user(), $analytics);
        return view('professional.dashboard', $today + compact('professional', 'indicators', 'avgResponseHours', 'analytics', 'analyticsDates'));
    }

    public function getStats()
    {
        $professional = Auth::user()->psychologyProfessional;

        if (! $professional) {
            return response()->json(['pending' => 0, 'active' => 0, 'completed' => 0]);
        }

        $professionalId = $professional->id;
        $base = app(ProfessionalAnalytics::class)->base($professionalId);

        return response()->json([
            'pending' => (clone $base)
                ->whereHas('session', fn ($q) => $q->whereNull('archived_at'))
                ->where('status', Referral::STATUS_PENDING_PROFESSIONAL)->count(),
            'active' => (clone $base)
                ->whereHas('session', fn ($q) => $q->whereNull('archived_at'))
                ->whereIn('status', Referral::ACTIVE_STATUSES)->count(),
            // Completed by the Professional (completed_at) or, for older referrals, confirmed by the Adviser.
            'completed' => (clone $base)
                ->whereIn('status', Referral::COMPLETED_STATUSES)->whereNotNull(\Illuminate\Support\Facades\DB::raw(ProfessionalAnalytics::COMPLETED_DATE))->count(),
            'awaiting_review' => (clone $base)
                ->whereHas('session', fn ($q) => $q->whereNull('archived_at'))->whereIn('status', Referral::ACTIVE_STATUSES)->get()
                ->filter(fn ($referral) => $referral->hasPendingCompletion())->count(),
        ]);
    }

}
