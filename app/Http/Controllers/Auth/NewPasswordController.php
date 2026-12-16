<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\LoginSessionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        $user = $request->user();

        return view('auth.reset-password', ['request' => $request, 'signedIn' => $user ? [
            'name' => $user->role === 'seeker' ? ($user->helpSeeker?->generated_alias ?: Str::before($user->email, '@')) : $user->name,
            'role' => User::ROLE_LABELS[$user->role] ?? Str::headline($user->role),
        ] : null]);
    }

    /** Signs out whoever is signed in on this browser, then reopens the same reset link. */
    public function signOut(Request $request, string $token): RedirectResponse
    {
        if ($user = $request->user()) {
            app(LoginSessionService::class)->revoke($user, $request->session()->getId());
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('password.reset', array_filter(['token' => $token, 'email' => $request->string('email')->toString() ?: null]));
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()) {
            // Someone is signed in on this browser: they sign out first (the reset page offers it).
            return redirect()->route('password.reset', array_filter(['token' => (string) $request->input('token'), 'email' => $request->string('email')->toString() ?: null]));
        }
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                    // The reset link was emailed to this address, so using it proves the person owns it.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                event(new PasswordReset($user));
                // A Moderator added by an Adviser becomes active once they set their own password.
                if ($user->role === 'moderator') {
                    \App\Models\Moderator::where('user_account_id', $user->id)->where('status', \App\Models\Moderator::AWAITING_ACTIVATION)->update(['status' => 'available']);
                }
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
