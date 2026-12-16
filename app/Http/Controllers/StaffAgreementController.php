<?php

namespace App\Http\Controllers;

use App\Services\LoginSessionService;
use App\Services\StaffAgreement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class StaffAgreementController extends Controller
{
    public function show(Request $request, StaffAgreement $agreement): View|RedirectResponse
    {
        if (! $agreement->needsAcceptance($request->user())) return redirect()->route('dashboard');

        return view('auth.staff-agreement', ['html' => $agreement->html(), 'version' => $agreement->version(),
            'reason' => StaffAgreement::REASONS[$agreement->reason($request->user())]]);
    }

    public function accept(Request $request, StaffAgreement $agreement): RedirectResponse
    {
        $request->validate(['agree' => 'accepted', 'version' => 'nullable|string|max:64'], ['agree.accepted' => 'Tick the box to confirm you agree.']);
        if (! $agreement->accept($request->user(), $request, (string) $request->input('version'))) {
            return $this->changed();
        }

        // Straight to the page they were opening, or their own dashboard: /dashboard would redirect again and lose the notice.
        $home = \Illuminate\Support\Facades\Route::has($request->user()->role.'.dashboard') ? route($request->user()->role.'.dashboard') : route('dashboard');
        $intended = $request->session()->pull('url.intended');
        $target = ! $intended || rtrim($intended, '/') === rtrim(route('dashboard'), '/') ? $home : $intended;

        return redirect()->to($target)->with('success', 'You accepted the confidentiality agreement on '
            .now()->timezone('Asia/Manila')->format('M j, Y, g:i A').' (Philippine Time). You can read it anytime in Settings.');
    }

    /** Not agreeing is recorded, the Administrators are told, and the person is signed out. */
    public function decline(Request $request, StaffAgreement $agreement): RedirectResponse
    {
        $request->validate(['version' => 'nullable|string|max:64']);
        $user = $request->user();
        if (! $agreement->needsAcceptance($user)) return redirect()->route('dashboard');
        if (! $agreement->decline($user, $request, (string) $request->input('version'))) {
            return $this->changed();
        }
        app(LoginSessionService::class)->revoke($user, $request->session()->getId());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You did not accept the confidentiality agreement, so you were signed out. '
            .'Your account is still active. You will be asked again the next time you sign in; contact your COMPASS Administrator if you have questions.');
    }

    /** Read the agreement again, with the person's own decisions. */
    public function view(Request $request, StaffAgreement $agreement): View
    {
        abort_unless(in_array($request->user()->role, StaffAgreement::ROLES, true), 403);

        return view('staff-agreement.view', ['html' => $agreement->html(), 'history' => $agreement->history($request->user())]);
    }

    private function changed(): RedirectResponse
    {
        return redirect()->route('staff-agreement.show')
            ->with('info', 'The agreement changed while you were reading it. Read the new version and accept it to continue.');
    }
}
