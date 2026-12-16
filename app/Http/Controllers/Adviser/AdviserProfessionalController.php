<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\PsychologyProfessional;
use App\Models\StaffInvitation;
use App\Services\StaffInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Professionals (Adviser): the Psychology Professionals Seekers are referred to, with their
 * hours and caseload. An Adviser may invite a Professional by email; the account waits for an
 * Administrator to check the license and approve it.
 */
class AdviserProfessionalController extends Controller
{
    /** Advisers choose a shorter time limit than Administrators: 24, 48 or 72 hours. */
    public const EXPIRY_OPTIONS = [24 => '24 hours', 48 => '48 hours', 72 => '72 hours'];

    public function __construct(private StaffInvitationService $invitations) {}

    public function index(Request $request): View
    {
        $this->authorizeAdviser($request);
        $professionals = PsychologyProfessional::with('user:id,is_active,approval_status')
            ->orderBy('first_name')->orderBy('last_name')->paginate(15)->withQueryString();

        return view('adviser.professionals', [
            'professionals' => $professionals,
            'invitations' => StaffInvitation::open()->where('role', 'professional')->where('invited_by', $request->user()->id)->orderBy('expires_at')->get(),
            'expiryOptions' => self::EXPIRY_OPTIONS,
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $this->authorizeAdviser($request);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validateWithBag('invite', [
            'email' => 'required|email:rfc|max:255',
            'expires_in' => ['required', 'integer', Rule::in(array_keys(self::EXPIRY_OPTIONS))],
        ], ['email.required' => 'Enter the Professional\'s email address.']);
        try {
            $result = $this->invitations->invite($request->user(), $data['email'], 'professional', (int) $data['expires_in'], $request);
        } catch (ValidationException $e) {
            throw $e->errorBag('invite');
        }

        return $this->afterSend($result, 'Invitation sent to '.$data['email'].'. After they register, an Administrator checks their license and approves the account.');
    }

    public function resend(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $this->authorizeAdviser($request);
        $result = $this->invitations->resend($request->user(), $invitation, $request);

        return $this->afterSend($result, 'A new invitation link was sent to '.$invitation->email.'. The old link no longer works.');
    }

    public function revoke(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $this->authorizeAdviser($request);
        $done = $this->invitations->revoke($request->user(), $invitation, $request);

        return redirect()->route('adviser.professionals')
            ->with($done ? 'success' : 'error', $done ? 'Invitation for '.$invitation->email.' revoked. The link no longer works.' : 'This invitation was already used or revoked.');
    }

    private function authorizeAdviser(Request $request): void
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);
    }

    /** When the email could not be sent (or in local demo mode) the Adviser sees the one-time link once. */
    private function afterSend(array $result, string $sentMessage): RedirectResponse
    {
        $redirect = redirect()->route('adviser.professionals');
        if ($result['delivered']) {
            return $redirect->with('success', $sentMessage);
        }

        return $redirect->with('invitation_link', ['email' => $result['invitation']->email, 'link' => $result['link']]);
    }
}
