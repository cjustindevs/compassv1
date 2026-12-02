<?php

namespace App\Http\Controllers\Helper;

use App\Http\Controllers\Controller;
use App\Services\HelperEmailConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** First sign-in step for Helpers whose email is not confirmed yet. */
class HelperEmailConfirmController extends Controller
{
    public function __construct(private HelperEmailConfirmation $confirmation) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $this->confirmation->needsConfirmation($user)) {
            return redirect()->route('helper.dashboard');
        }
        // Send the first code automatically when the page opens.
        if (! $request->session()->has('email_code_status') && ! $request->session()->get('helper_email_code_sent')) {
            $result = $this->confirmation->send($user);
            $request->session()->put('helper_email_code_sent', $result['sent']);
            $request->session()->flash('email_code_status', $result['message']);
            $request->session()->flash('email_code_tone', $result['sent'] ? 'ok' : 'error');
        }

        return view('auth.helper-email-confirm', ['email' => $user->email]);
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $this->confirmation->needsConfirmation($user)) {
            return redirect()->route('helper.dashboard');
        }
        $key = 'helper-email-code-send:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return back()->with('email_code_status', 'Wait '.RateLimiter::availableIn($key).' seconds before sending another code.')->with('email_code_tone', 'error');
        }
        RateLimiter::hit($key, 60);
        $result = $this->confirmation->send($user);
        $request->session()->put('helper_email_code_sent', $result['sent']);

        return back()->with('email_code_status', $result['message'])->with('email_code_tone', $result['sent'] ? 'ok' : 'error');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $this->confirmation->needsConfirmation($user)) {
            return redirect()->route('helper.dashboard');
        }
        $data = $request->validate(['code' => 'required|string|max:10']);
        $result = $this->confirmation->confirm($user, preg_replace('/\D/', '', $data['code']));
        if ($result !== true) {
            return back()->withErrors(['code' => $result]);
        }
        $request->session()->forget('helper_email_code_sent');

        return redirect()->route('helper.dashboard')->with('success', 'Email confirmed. Welcome to COMPASS.');
    }
}
