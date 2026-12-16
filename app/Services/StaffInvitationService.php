<?php

namespace App\Services;

use App\Models\Adviser;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\StaffInvitation;
use App\Models\SystemAdministrator;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff invitation workflow: an Administrator invites an Adviser, Psychology Professional or
 * Administrator by email; the person opens the single-use link, sets their name and password,
 * and the account is active right away. An Adviser may invite Psychology Professionals: they
 * also give their license number, and the account waits for an Administrator to approve it.
 * Every step is written to the audit log.
 */
class StaffInvitationService
{
    public const PROFILE_MODELS = [
        'adviser' => Adviser::class,
        'professional' => PsychologyProfessional::class,
        'admin' => SystemAdministrator::class,
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @return array{invitation: StaffInvitation, link: string, delivered: bool, reason: ?string}
     */
    public function invite(User $admin, string $email, string $role, int $hours, ?Request $request = null): array
    {
        $email = Str::lower(trim($email));
        [$invitation, $token] = DB::transaction(function () use ($admin, $email, $role, $hours) {
            $actor = $this->assertCanInvite($admin, $role);
            if ($this->emailHasAccount($email)) {
                throw ValidationException::withMessages(['email' => 'This email already has a COMPASS account. Find it in the User directory.']);
            }
            $open = StaffInvitation::open()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->get();
            if ($open->contains(fn (StaffInvitation $i) => $i->isUsable())) {
                throw ValidationException::withMessages(['email' => 'An invitation for this email is still waiting. Resend or revoke it under Pending invitations.']);
            }
            // Expired links for the same address are closed so only the new one shows.
            foreach ($open as $old) {
                $old->update(['revoked_at' => now(), 'revoked_by' => $admin->id]);
            }
            $token = Str::random(64);
            $invitation = StaffInvitation::create([
                'email' => $email, 'role' => $role, 'token_hash' => StaffInvitation::hashToken($token),
                'valid_hours' => $hours, 'expires_at' => now()->addHours($hours), 'invited_by' => $admin->id,
                'requires_approval' => $actor->role !== 'admin',
            ]);

            return [$invitation, $token];
        });

        $link = $this->link($token);
        $reason = $this->deliver($invitation, $link);
        $this->audit->record($admin, 'staff_invitation_sent', 'users',
            'Invitation sent: '.$invitation->roleLabel().' ('.$email.')'.($reason ? ' - email not delivered: '.$reason : ''), $request, $invitation);
        if ($role === 'admin') {
            $this->tellOtherAdmins($admin, 'Administrator invitation sent',
                $admin->name.' invited '.$email.' to become an Administrator. If this was not expected, revoke it under Users > Pending invitations.');
        }

        return ['invitation' => $invitation->fresh(), 'link' => $link, 'delivered' => $reason === null, 'reason' => $reason];
    }

    /**
     * A new link replaces the old one (the old link stops working) and the time limit starts again.
     *
     * @return array{invitation: StaffInvitation, link: string, delivered: bool, reason: ?string}
     */
    public function resend(User $admin, StaffInvitation $invitation, ?Request $request = null): array
    {
        [$invitation, $token] = DB::transaction(function () use ($admin, $invitation) {
            $invitation = StaffInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $this->assertCanManage($admin, $invitation);
            if ($invitation->accepted_at || $invitation->revoked_at) {
                throw ValidationException::withMessages(['invitation' => 'This invitation was already '.($invitation->accepted_at ? 'used' : 'revoked').'.']);
            }
            if ($this->emailHasAccount($invitation->email)) {
                throw ValidationException::withMessages(['invitation' => 'This email already has a COMPASS account.']);
            }
            $token = Str::random(64);
            // An Adviser's invitation keeps its Adviser when an Administrator resends it, so it still needs approval and shows who asked.
            $invitation->update(['token_hash' => StaffInvitation::hashToken($token), 'expires_at' => now()->addHours($invitation->valid_hours),
                'invited_by' => $invitation->requires_approval ? $invitation->invited_by : $admin->id, 'sent_at' => null, 'delivery_failure' => null]);

            return [$invitation, $token];
        });

        $link = $this->link($token);
        $reason = $this->deliver($invitation, $link);
        $this->audit->record($admin, 'staff_invitation_resent', 'users',
            'Invitation resent: '.$invitation->roleLabel().' ('.$invitation->email.')'.($reason ? ' - email not delivered: '.$reason : ''), $request, $invitation);

        return ['invitation' => $invitation->fresh(), 'link' => $link, 'delivered' => $reason === null, 'reason' => $reason];
    }

    public function revoke(User $admin, StaffInvitation $invitation, ?Request $request = null): bool
    {
        return DB::transaction(function () use ($admin, $invitation, $request) {
            $invitation = StaffInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $this->assertCanManage($admin, $invitation);
            if ($invitation->accepted_at || $invitation->revoked_at) {
                return false;
            }
            $invitation->update(['revoked_at' => now(), 'revoked_by' => $admin->id]);
            $this->audit->record($admin, 'staff_invitation_revoked', 'users',
                'Invitation revoked: '.$invitation->roleLabel().' ('.$invitation->email.')', $request, $invitation);

            return true;
        });
    }

    /**
     * Why a link cannot be used, or null when it can. Links stop working when the Administrator
     * or Adviser who sent them is deactivated, so a removed staff member cannot leave working invitations.
     */
    public function problem(?StaffInvitation $invitation): ?string
    {
        if (! $invitation) {
            return 'missing';
        }
        $status = $invitation->status();
        if ($status !== 'pending') {
            return $status;
        }
        $inviter = $invitation->inviter;

        return $inviter && $inviter->is_active && $this->mayInvite($inviter, $invitation->role) ? null : 'inviter_inactive';
    }

    /**
     * @param  array{first_name: string, last_name: string, password: string, license_number?: ?string}  $data
     */
    public function accept(StaffInvitation $invitation, array $data, ?Request $request = null): User
    {
        try {
            return DB::transaction(function () use ($invitation, $data, $request) {
                $invitation = StaffInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
                if ($this->problem($invitation) !== null) {
                    throw ValidationException::withMessages(['invitation' => 'This invitation link can no longer be used. Ask an Administrator to send a new one.']);
                }
                $email = Str::lower($invitation->email);
                if ($this->emailHasAccount($email)) {
                    throw ValidationException::withMessages(['invitation' => 'This email already has a COMPASS account. Sign in, or use Forgot password.']);
                }
                $first = trim($data['first_name']);
                $last = trim($data['last_name']);
                $pending = (bool) $invitation->requires_approval;
                $user = User::create([
                    'name' => $first.' '.$last, 'email' => $email, 'password' => $data['password'], 'role' => $invitation->role,
                    // The link went to this address, so opening it confirms the email.
                    'is_active' => ! $pending, 'email_verified_at' => now(),
                    'approval_status' => $pending ? 'pending' : 'approved',
                    'approved_by' => $pending ? null : $invitation->invited_by, 'approved_at' => $pending ? null : now(),
                ]);
                $license = trim((string) ($data['license_number'] ?? '')) ?: null;
                (self::PROFILE_MODELS[$invitation->role])::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email]
                    + ($invitation->role === 'professional' && $license ? ['license_number' => $license] : []));
                $invitation->update(['accepted_at' => now(), 'user_id' => $user->id]);

                $role = $invitation->roleLabel();
                if ($pending) {
                    $adviser = $invitation->inviter;
                    if ($adviser) {
                        Notification::create(['user_account_id' => $adviser->id, 'notification_type' => 'system', 'title' => 'Invitation accepted',
                            'message' => $user->name.' finished registering as '.$role.'. An Administrator checks their license before they can sign in.',
                            'link' => '/adviser/professionals']);
                    }
                    foreach (User::where('role', 'admin')->where('is_active', true)->pluck('id') as $adminId) {
                        Notification::create(['user_account_id' => $adminId, 'notification_type' => 'system', 'title' => 'Professional waiting for approval',
                            'message' => 'Adviser '.($adviser?->name ?? 'unknown').' invited a Professional. Check their license and approve.',
                            'link' => '/admin/users?status=pending']);
                    }
                    $this->audit->record($user, 'staff_invitation_accepted', 'users', 'Invitation accepted: '.$role.' ('.$email.'), waiting for Administrator approval', $request, $invitation);

                    return $user;
                }
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your '.$role.' account is ready.', 'link' => '/dashboard']);
                $recipients = $invitation->role === 'admin'
                    ? User::where('role', 'admin')->where('is_active', true)->whereKeyNot($user->id)->pluck('id')
                    : collect([$invitation->invited_by])->filter();
                foreach ($recipients as $adminId) {
                    Notification::create(['user_account_id' => $adminId, 'notification_type' => 'system',
                        'title' => $invitation->role === 'admin' ? 'New Administrator joined' : 'Invitation accepted',
                        'message' => $user->name.' finished registering as '.$role.'.', 'link' => '/admin/users?role='.$invitation->role]);
                }
                $this->audit->record($user, 'staff_invitation_accepted', 'users', 'Invitation accepted: '.$role.' ('.$email.')', $request, $invitation);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['invitation' => 'This email already has a COMPASS account. Sign in, or use Forgot password.']);
        }
    }

    public function link(string $token): string
    {
        return route('staff.invitation.show', ['token' => $token]);
    }

    public function emailHasAccount(string $email): bool
    {
        $email = Str::lower(trim($email));
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return true;
        }
        foreach (self::PROFILE_MODELS as $model) {
            if (DB::table((new $model)->getTable())->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Sends the email now (not through the outbox) and records the result. Returns why it failed, or null. */
    private function deliver(StaffInvitation $invitation, string $link): ?string
    {
        $reason = null;
        if (app()->environment('local') && app(OtpMailConfiguration::class)->demoEnabled()) {
            // Local demo: nothing is emailed; the Administrator is shown the link instead.
            $reason = 'demo_mode';
        } elseif (preg_match('/\.(local|test|invalid|example)$/i', $invitation->email) === 1) {
            $reason = 'non_deliverable_address';
        } else {
            try {
                $html = view('emails.staff-invitation', [
                    'role' => $invitation->roleLabel(), 'link' => $link,
                    'expires' => $invitation->expires_at->timezone('Asia/Manila')->format('M j, Y g:i A').' (Philippine time)',
                ])->render();
                $subject = 'COMPASS - You are invited to join as '.$invitation->roleLabel();
                $mail = app(OtpMailConfiguration::class);
                if ($mail->usesResendApi()) {
                    app(ResendOtpMail::class)->sendHtml($invitation->email, $subject, $html, 'staff-invitation', 'staff-invitation-'.$invitation->id.'-'.$invitation->token_hash);
                } else {
                    if (! $mail->canDeliver((string) config('mail.default'))) {
                        throw new MailDeliveryFailure('non_delivering_mailer');
                    }
                    Mail::html($html, fn ($m) => $m->to($invitation->email)->subject($subject));
                }
            } catch (\Throwable $e) {
                $reason = $e instanceof MailDeliveryFailure ? $e->reason : 'delivery_failed';
                Log::warning('Staff invitation email not delivered.', ['invitation_id' => $invitation->id, 'reason' => $reason]);
            }
        }
        $invitation->update(['sent_at' => $reason ? null : now(), 'delivery_failure' => $reason, 'send_count' => $invitation->send_count + 1]);

        return $reason;
    }

    /** Administrators invite any staff role; Advisers invite Psychology Professionals only. */
    public function mayInvite(User $actor, string $role): bool
    {
        return $actor->role === 'admin' || ($actor->role === 'adviser' && $role === 'professional');
    }

    private function assertCanInvite(User $actor, string $role): User
    {
        $fresh = User::whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($fresh && $fresh->is_active && $this->mayInvite($fresh, $role), 403);

        return $fresh;
    }

    /** Administrators manage every invitation; an Adviser only the Professional invitations they sent. */
    private function assertCanManage(User $actor, StaffInvitation $invitation): void
    {
        $fresh = $this->assertCanInvite($actor, $invitation->role);
        abort_unless($fresh->role === 'admin' || (int) $invitation->invited_by === (int) $fresh->id, 403);
    }

    private function tellOtherAdmins(User $admin, string $title, string $message): void
    {
        foreach (User::where('role', 'admin')->where('is_active', true)->whereKeyNot($admin->id)->pluck('id') as $adminId) {
            Notification::create(['user_account_id' => $adminId, 'notification_type' => 'system', 'title' => $title,
                'message' => $message, 'link' => '/admin/users?tab=invitations']);
        }
    }
}
