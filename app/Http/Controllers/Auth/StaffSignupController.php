<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Adviser;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\SystemAdministrator;
use App\Models\User;
use App\Services\StaffMailService;
use App\Services\SupportAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * QA: Advisers, Psychology Professionals and Administrators can make their own accounts.
 * Staff are told to sign up through the institution's own channels; COMPASS confirms the email
 * with a code and keeps the account pending (unable to sign in) until an active Administrator
 * approves it. The Administrator can still create any account directly.
 */
class StaffSignupController extends Controller
{
    public const PROFILE_MODELS = [
        'adviser' => Adviser::class,
        'professional' => PsychologyProfessional::class,
        'admin' => SystemAdministrator::class,
    ];

    public function create(): View
    {
        return view('auth.staff-register', [
            'roles' => array_intersect_key(User::ROLE_LABELS, array_flip(User::SELF_SIGNUP_ROLES)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'role' => ['required', Rule::in(User::SELF_SIGNUP_ROLES)],
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email:rfc|max:255',
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'role.required' => 'Choose the role you are requesting.',
            'role.in' => 'Choose Adviser, Psychology Professional or Administrator.',
        ]);

        $verifiedEmail = $request->session()->get('registration_verified_email');
        if (! $verifiedEmail || $request->session()->get('registration_verified_until', 0) <= now()->timestamp) {
            throw ValidationException::withMessages(['email' => 'Confirm your email with the 6-digit code first. A confirmed code stays valid for 10 minutes.']);
        }
        if (! hash_equals(Str::lower(trim((string) $verifiedEmail)), $data['email'])) {
            throw ValidationException::withMessages(['email' => 'This is not the email you confirmed. Send a code to this address first.']);
        }

        $model = self::PROFILE_MODELS[$data['role']];
        $profileTable = (new $model)->getTable();
        if (User::whereRaw('LOWER(email) = ?', [$data['email']])->exists()
            || DB::table($profileTable)->whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has a COMPASS account. Sign in, or use Forgot password.']);
        }

        try {
            $user = DB::transaction(function () use ($data, $model) {
                $user = User::create([
                    'name' => trim($data['first_name']).' '.trim($data['last_name']),
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => $data['role'],
                    // Cannot sign in until an Administrator approves the request.
                    'is_active' => false,
                    'email_verified_at' => now(),
                    'approval_status' => 'pending',
                ]);
                $model::create(['user_account_id' => $user->id, 'first_name' => trim($data['first_name']),
                    'last_name' => trim($data['last_name']), 'email' => $user->email]);
                SupportAudit::record('staff_signup_requested', $user, ['role' => $user->role]);
                $role = User::ROLE_LABELS[$user->role];
                foreach (User::where('role', 'admin')->where('is_active', true)->pluck('id') as $adminId) {
                    Notification::create(['user_account_id' => $adminId, 'notification_type' => 'system',
                        'title' => $user->role === 'admin' ? 'New Administrator access request' : 'New account request',
                        'message' => $user->name.' asked for a '.$role.' account. Approve or reject it in Users.',
                        'link' => '/admin/users?status=pending']);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'This email already has a COMPASS account. Sign in, or use Forgot password.']);
        }

        try {
            app(StaffMailService::class)->enqueue($user, 'staff-signup-'.$user->id, 'COMPASS - Account request received',
                'We received your request for a '.User::ROLE_LABELS[$user->role].' account. You can sign in once a COMPASS Administrator approves it. We will email you when that happens.');
        } catch (\Throwable $e) {
            report($e);
        }
        $request->session()->forget(['registration_otp', 'registration_verified_until', 'registration_verified_at', 'registration_verified_email']);

        return redirect()->route('staff.register.sent')->with('staff_request_role', User::ROLE_LABELS[$user->role]);
    }

    public function sent(Request $request): View
    {
        return view('auth.staff-register-sent', ['role' => $request->session()->get('staff_request_role')]);
    }
}
