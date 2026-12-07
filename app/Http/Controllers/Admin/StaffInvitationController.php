<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffInvitation;
use App\Services\StaffInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffInvitationController extends Controller
{
    public function __construct(private StaffInvitationService $invitations) {}

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validateWithBag('invite', [
            'email' => 'required|email:rfc|max:255',
            'role' => ['required', Rule::in(StaffInvitation::ROLES)],
            'expires_in' => ['required', 'integer', Rule::in(array_keys(StaffInvitation::EXPIRY_OPTIONS))],
        ], [
            'role.required' => 'Choose the role for this person.',
            'role.in' => 'Invitations are for Advisers, Psychology Professionals and Administrators.',
        ]);
        try {
            $result = $this->invitations->invite($request->user(), $data['email'], $data['role'], (int) $data['expires_in'], $request);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e->errorBag('invite');
        }

        return $this->afterSend($result, 'Invitation sent to '.$data['email'].'.');
    }

    public function resend(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $result = $this->invitations->resend($request->user(), $invitation, $request);

        return $this->afterSend($result, 'A new invitation link was sent to '.$invitation->email.'. The old link no longer works.');
    }

    public function revoke(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $done = $this->invitations->revoke($request->user(), $invitation, $request);

        return redirect()->route('admin.users', ['tab' => 'invitations'])
            ->with($done ? 'success' : 'error', $done ? 'Invitation for '.$invitation->email.' revoked. The link no longer works.' : 'This invitation was already used or revoked.');
    }

    /**
     * When the email could not be sent (or in local demo mode, where no email is sent) the
     * Administrator sees the one-time link once, so they can pass it on directly.
     */
    private function afterSend(array $result, string $sentMessage): RedirectResponse
    {
        $redirect = redirect()->route('admin.users', ['tab' => 'invitations']);
        if ($result['delivered']) {
            return $redirect->with('success', $sentMessage);
        }
        return $redirect->with('invitation_link', [
            'email' => $result['invitation']->email,
            'link' => $result['link'],
            'reason' => $result['reason'],
        ]);
    }
}
