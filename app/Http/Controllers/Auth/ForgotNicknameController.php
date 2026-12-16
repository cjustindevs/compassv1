<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\NicknameReminder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ForgotNicknameController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-nickname');
    }

    public function store(Request $request, NicknameReminder $reminder): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Enter the private email you added to your COMPASS account.',
            'email.email' => 'Enter a full email address, for example name@gmail.com.',
        ]);
        $email = $request->string('email')->toString();

        // Demo mode on this computer: nothing is emailed, so the nickname is shown on the page.
        if (PasswordResetLinkController::showsDemoLink()) {
            return back()->with('status', NicknameReminder::STATUS)->with('demo_nickname', $reminder->nicknameFor($email) ?? false);
        }
        $reminder->send($email);

        return back()->with('status', NicknameReminder::STATUS);
    }
}
