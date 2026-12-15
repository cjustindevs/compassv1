<?php

namespace App\Http\Controllers;

use App\Services\StaffAgreement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffAgreementController extends Controller
{
    public function show(Request $request, StaffAgreement $agreement): View|RedirectResponse
    {
        if (! $agreement->needsAcceptance($request->user())) return redirect()->route('dashboard');

        return view('auth.staff-agreement', ['text' => $agreement->text(), 'version' => $agreement->version()]);
    }

    public function accept(Request $request, StaffAgreement $agreement): RedirectResponse
    {
        $request->validate(['agree' => 'accepted', 'version' => 'nullable|string|max:64'], ['agree.accepted' => 'Tick the box to confirm you agree.']);
        if (! $agreement->accept($request->user(), $request, (string) $request->input('version'))) {
            return redirect()->route('staff-agreement.show')
                ->with('info', 'The agreement changed while you were reading it. Read the new version and accept it to continue.');
        }

        return redirect()->intended(route('dashboard'));
    }
}
