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

        return view('auth.staff-agreement', ['text' => $agreement->text()]);
    }

    public function accept(Request $request, StaffAgreement $agreement): RedirectResponse
    {
        $request->validate(['agree' => 'accepted'], ['agree.accepted' => 'Tick the box to confirm you agree.']);
        $agreement->accept($request->user(), $request);

        return redirect()->intended(route('dashboard'));
    }
}
