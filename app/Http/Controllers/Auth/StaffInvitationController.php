<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\StaffInvitation;
use App\Services\StaffInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

/**
 * The page a staff member reaches from their invitation email. Email and role come from the
 * invitation and cannot be changed; the person sets their name and password.
 */
class StaffInvitationController extends Controller
{
    public function __construct(private StaffInvitationService $invitations) {}

    public function show(Request $request, string $token): Response
    {
        $invitation = StaffInvitation::findByToken($token);

        return $this->page([
            'invitation' => $invitation,
            'problem' => $this->invitations->problem($invitation),
            'token' => $token,
            'signedInAs' => $request->user()?->email,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse|Response
    {
        $invitation = StaffInvitation::findByToken($token);
        if ($problem = $this->invitations->problem($invitation)) {
            return $this->page(['invitation' => $invitation, 'problem' => $problem, 'token' => $token, 'signedInAs' => null], 410);
        }
        if ($request->user()) {
            return redirect()->route('staff.invitation.show', ['token' => $token]);
        }
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'license_number' => [$invitation->requires_approval ? 'required' : 'nullable', 'string', 'max:60'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['license_number.required' => 'Enter your professional license number. An Administrator checks it before your account is approved.']);
        $this->invitations->accept($invitation, $data, $request);

        return redirect()->route('login')->withInput(['email' => $invitation->email])
            ->with('status', $invitation->requires_approval
                ? 'Your account request is waiting for an Administrator to approve it. We will email you once it is approved.'
                : 'Your account is ready. Sign in with your email and the password you just set.');
    }

    private function page(array $data, int $status = 200): Response
    {
        // The token is in the address, so it must not leak to other sites or be cached.
        return response()->view('auth.staff-invitation', $data, $status)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }
}
