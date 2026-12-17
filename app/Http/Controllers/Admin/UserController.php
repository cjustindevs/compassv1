<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\StaffInvitation;
use App\Models\SystemAdministrator;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\StaffMailService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'role' => 'nullable|in:'.implode(',', array_keys(User::ROLE_LABELS)),
            'status' => 'nullable|in:active,inactive,pending',
            'tab' => 'nullable|in:directory,invitations',
        ]);
        $users = User::query()
            ->with(['staffMails' => fn ($q) => $q->where('event_key', 'like', 'account-created-%')->orderByDesc('id')])
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($q) => $q
                ->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereRaw('LOWER(email) LIKE ?', ['%'.Str::lower(trim($search)).'%'])))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $status === 'pending' ? $q->where('approval_status', 'pending') : $q->where('is_active', $status === 'active'))
            ->latest()
            ->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (User $user) => $this->toDirectoryUser($user));

        return view('admin.users.index', [
            'admin' => $request->user(),
            'users' => $users,
            'roleOptions' => User::ROLE_LABELS,
            'filters' => $filters,
            // Choices for "who takes over" when an Adviser is deactivated.
            'activeAdvisers' => Adviser::whereHas('user', fn ($q) => $q->where('role', 'adviser')->where('is_active', true))->withCount('helpers')->orderBy('first_name')->get(),
            // Requests sent through the old public sign-up page, kept until each is decided.
            'pendingRequests' => $pending = User::where('approval_status', 'pending')->oldest()->oldest('id')->get(),
            // Professionals invited by an Adviser: who invited them and the license to check.
            'pendingInvitations' => StaffInvitation::whereIn('user_id', $pending->pluck('id'))->where('requires_approval', true)->with('inviter:id,name')->get()->keyBy('user_id'),
            'pendingLicenses' => \App\Models\PsychologyProfessional::whereIn('user_account_id', $pending->pluck('id'))->pluck('license_number', 'user_account_id'),
            'tab' => ($filters['tab'] ?? null) === 'invitations' ? 'invitations' : 'directory',
            // Not yet used or revoked. Expired ones stay listed so they can be resent.
            'invitations' => StaffInvitation::open()->with('inviter:id,name')->orderBy('expires_at')->get(),
            'invitationRoles' => array_intersect_key(User::ROLE_LABELS, array_flip(StaffInvitation::ROLES)),
            'userSummary' => [
                'registered' => User::count(),
                'unverified' => User::whereNull('email_verified_at')->count(),
            ],
        ]);
    }

    public function store(StoreUserRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validated();
        $fingerprint = hash('sha256', json_encode(Arr::only($validated, ['first_name', 'last_name', 'email', 'role', 'account_status'])));

        try {
            DB::transaction(function () use ($auditLogger, $request, $validated, $fingerprint): void {
                $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->is_active && $actor->role === 'admin', 403);
                $token = $validated['creation_token'] ?? null;
                if ($token) {
                    $receipt = DB::table('account_creation_receipts')->where('id', $token)->first();
                    if ($receipt) {
                        abort_unless((int) $receipt->admin_id === (int) $actor->id, 409);
                        if (! hash_equals($receipt->fingerprint, $fingerprint)) {
                            throw ValidationException::withMessages(['email' => 'This form was already used. Close it and start a new account form.']);
                        }

                        return;
                    }
                }
                if (User::whereRaw('LOWER(email) = ?', [$validated['email']])->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email already belongs to an account. Open that account in the directory.']);
                }
                $profileTable = match ($validated['role']) {
                    'helper' => 'helpers','adviser' => 'advisers','moderator' => 'moderators','professional' => 'psychology_professionals','admin' => 'system_administrators'
                };
                if ($validated['role'] === 'helper' && Helper::studentIdTaken((string) $validated['student_id'])) {
                    throw ValidationException::withMessages(['student_id' => 'This Student ID already has a Helper account.']);
                }
                if (DB::table($profileTable)->whereRaw('LOWER(email) = ?', [$validated['email']])->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email is linked to an existing staff profile. Review its account link before creating another account.']);
                }
                $user = User::create([
                    'name' => trim($validated['first_name'].' '.$validated['last_name']),
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                    'role' => $validated['role'],
                    'is_active' => $validated['account_status'] === 'active',
                    // Helpers confirm their email with an emailed code at first sign-in.
                    'email_verified_at' => $validated['account_status'] === 'active' && $validated['role'] !== 'helper' ? now() : null,
                ]);

                $profile = ['user_account_id' => $user->id, 'first_name' => $validated['first_name'], 'last_name' => $validated['last_name'], 'email' => $user->email];
                $model = match ($user->role) {
                    'adviser' => Adviser::class, 'helper' => Helper::class,
                    'moderator' => Moderator::class, 'professional' => PsychologyProfessional::class,
                    'admin' => SystemAdministrator::class, default => null,
                };
                if ($model) {
                    $model::create($profile + ($user->role === 'helper' ? ['student_id' => Helper::normalizeStudentId((string) $validated['student_id'])] : []));
                } else {
                    $alias = 'Seeker'.Str::upper(Str::random(12));
                    $user->update(['name' => $alias]);
                    HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => $alias, 'pseudo_id' => (string) Str::uuid(), 'account_created' => now()]);
                }

                $role = User::ROLE_LABELS[$user->role] ?? Str::headline($user->role);
                if ($token) {
                    DB::table('account_creation_receipts')->insert(['id' => $token, 'admin_id' => $actor->id, 'user_id' => $user->id, 'fingerprint' => $fingerprint, 'created_at' => now()]);
                }
                app(StaffMailService::class)->enqueue($user, 'account-created-'.$user->id, 'COMPASS - Account created',
                    'Your '.$role.' account has been created. '.($user->is_active ? 'You can sign in to COMPASS.' : 'Your account is pending activation by an administrator.'));
                // QA: the new user is notified in the app too, not only by email.
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your '.$role.' account was created by the administrator.'.($user->role === 'helper' ? ' An Adviser will be assigned to verify you before you can take sessions.' : ''),
                    'link' => '/dashboard']);
                if ($user->role === 'helper') {
                    foreach (User::where('role', 'moderator')->where('is_active', true)->get() as $moderator) {
                        Notification::create(['user_account_id' => $moderator->id, 'title' => 'New Helper needs assignment', 'message' => 'A new Helper account needs an Adviser assignment.', 'notification_type' => 'assignment', 'link' => '/moderator/manage']);
                    }
                }

                $auditLogger->record(
                    $request->user(),
                    AuditLogger::USER_CREATED,
                    'users',
                    $role.': '.$user->name,
                    $request
                );
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'An account or profile was already created for these details. Check the directory before submitting again.']);
        }

        return redirect()->route('admin.users')->with(
            'success',
            'User account created. Staff email is queued separately; its status appears in the directory. Passwords can be reset through Forgot Password.'
        );
    }

    /**
     * Staff sign-up requests (Adviser, Psychology Professional, Administrator). Any active
     * Administrator may approve or reject; every decision is audited, and when a new
     * Administrator is approved every other active Administrator is told, so a mistaken
     * approval is noticed and can be undone by deactivating the account.
     */
    public function approve(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin' && $request->user()->is_active, 403);
        $approved = DB::transaction(function () use ($request, $user, $auditLogger) {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->role === 'admin', 403);
            $user = User::lockForUpdate()->findOrFail($user->id);
            if ($user->approval_status !== 'pending') {
                return false;
            }
            $user->update(['approval_status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'is_active' => true]);
            $role = User::ROLE_LABELS[$user->role] ?? Str::headline($user->role);
            Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                'message' => 'Your '.$role.' account request was approved.', 'link' => '/dashboard']);
            app(StaffMailService::class)->enqueue($user, 'staff-approved-'.$user->id, 'COMPASS - Account approved',
                'Your '.$role.' account request was approved. You can now sign in to COMPASS with the email and password you chose.');
            if ($user->role === 'admin') {
                foreach (User::where('role', 'admin')->where('is_active', true)->whereKeyNot([$actor->id, $user->id])->pluck('id') as $adminId) {
                    Notification::create(['user_account_id' => $adminId, 'notification_type' => 'system', 'title' => 'New Administrator approved',
                        'message' => $actor->name.' approved Administrator access for '.$user->name.'. If this was not expected, deactivate the account in Users.',
                        'link' => '/admin/users?role=admin']);
                }
            }
            $this->tellInvitingAdviser($user, 'Professional approved', $actor->name.' approved '.$user->name.'\'s '.$role.' account. They can sign in now.');
            $auditLogger->record($actor, 'account_request_approved', 'users', 'Account request approved: '.$role, $request, $user);

            return true;
        });

        return back()->with($approved ? 'success' : 'error', $approved ? 'Request approved. '.$user->name.' can sign in now.' : 'This request was already handled.');
    }

    /** An Adviser who invited this person is told what the Administrator decided. */
    private function tellInvitingAdviser(User $user, string $title, string $message): void
    {
        $invitation = StaffInvitation::where('user_id', $user->id)->where('requires_approval', true)->with('inviter')->latest('id')->first();
        if ($invitation?->inviter && $invitation->inviter->role === 'adviser') {
            Notification::create(['user_account_id' => $invitation->inviter->id, 'notification_type' => 'system', 'title' => $title,
                'message' => $message, 'link' => '/adviser/professionals']);
        }
    }

    public function reject(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin' && $request->user()->is_active, 403);
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $rejected = DB::transaction(function () use ($request, $user, $auditLogger, $data) {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->role === 'admin', 403);
            $user = User::lockForUpdate()->findOrFail($user->id);
            if ($user->approval_status !== 'pending') {
                return false;
            }
            $note = trim((string) ($data['reason'] ?? '')) ?: null;
            $user->update(['approval_status' => 'rejected', 'approved_by' => $actor->id, 'approved_at' => now(), 'is_active' => false, 'approval_note' => $note]);
            $role = User::ROLE_LABELS[$user->role] ?? Str::headline($user->role);
            app(StaffMailService::class)->enqueue($user, 'staff-rejected-'.$user->id, 'COMPASS - Account request',
                'Your request for a '.$role.' account was not approved.'.($note ? ' Note from the Administrator: '.$note : '').' Contact the COMPASS Administrator if you think this is a mistake.');
            $this->tellInvitingAdviser($user, 'Professional not approved', $actor->name.' did not approve '.$user->name.'\'s '.$role.' account.'.($note ? ' Note: '.$note : ''));
            $auditLogger->record($actor, 'account_request_rejected', 'users', 'Account request rejected: '.$role, $request, $user);

            return true;
        });

        return back()->with($rejected ? 'success' : 'error', $rejected ? 'Request rejected. The account cannot sign in.' : 'This request was already handled.');
    }

    /**
     * @return array<string, mixed>
     */
    public function deactivate(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin' && $request->user()->is_active, 403);
        abort_if($request->user()->id === $user->id, 403, 'You cannot deactivate your own account.');
        $request->validate(['confirm_deactivation' => 'required|accepted', 'replacement_adviser_id' => 'nullable|integer']);
        $handedOver = null;
        $professionalCases = 0;
        $seekerClosed = null;
        DB::transaction(function () use ($user, $request, $auditLogger, &$handedOver, &$professionalCases, &$seekerClosed) {
            // Lock administrators in a consistent order so concurrent requests
            // cannot remove the final active administrator or act as an inactive one.
            $administrators = User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            abort_unless($administrators->firstWhere('id', $request->user()->id)?->is_active, 403);
            $user = User::lockForUpdate()->findOrFail($user->id);
            if (! $user->is_active) {
                return;
            }
            if ($user->role === 'admin' && $administrators->where('is_active', true)->count() <= 1) {
                throw ValidationException::withMessages(['account' => 'The last active administrator cannot be deactivated.']);
            }
            if ($helper = $user->helper) {
                $helper = Helper::lockForUpdate()->findOrFail($helper->id);
                $pendingDocumentation = $helper->sessions()->whereNotNull('start_time')->whereIn('session_status', ['completed', 'evaluated', 'cancelled', 'no_show'])->where(fn ($q) => $q->whereNull('documentation_status')->orWhere('documentation_status', '!=', 'submitted'))->exists();
                $pendingReferral = Referral::where('helper_id', $helper->id)->whereNotIn('status', ['completed', 'closed', 'cancelled', 'declined', 'withdrawal_review', 'withdrawn'])->exists();
                $pendingEmergency = EmergencyAlert::whereHas('session', fn ($q) => $q->where('helper_id', $helper->id))->whereNotIn('status', ['resolved', 'closed'])->exists();
                if ($helper->activeSessions()->exists() || $pendingDocumentation || $pendingReferral || $pendingEmergency) {
                    throw ValidationException::withMessages(['account' => 'This Helper has an active assignment or pending documentation, referral, or emergency obligation. Complete or authorize a handoff before deactivation.']);
                }
            }
            // Adviser resignation: their Helpers and open referrals move to the chosen Adviser first.
            if ($user->role === 'adviser' && ($adviser = $user->adviser)) {
                $openReferrals = Referral::where('adviser_id', $adviser->id)->whereNotIn('status', ['completed', 'closed', 'declined', 'cancelled', 'withdrawal_review', 'withdrawn'])->exists();
                $pendingReviews = \App\Models\Session::where('review_adviser_id', $adviser->id)->where('requires_adviser_review', true)->where('session_status', '!=', 'cancelled')->exists();
                $openEmergencies = EmergencyAlert::where('adviser_id', $adviser->id)->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)->whereNull('archived_at')->exists();
                if (Helper::where('adviser_id', $adviser->id)->exists() || $openReferrals || $pendingReviews || $openEmergencies) {
                    $replacement = Adviser::find((int) $request->input('replacement_adviser_id'));
                    if (! $replacement || $replacement->id === $adviser->id) {
                        throw ValidationException::withMessages(['replacement_adviser_id' => 'Choose the Adviser who will take over '.$user->name.'\'s Helpers, open referrals, screening reviews and emergencies.']);
                    }
                    $handedOver = app(\App\Services\AdviserAssignmentService::class)->handOver($adviser, $replacement, 'Adviser account deactivated by an Administrator')
                        + ['to' => $replacement->full_name];
                }
            }
            // A Professional can be removed at once (for example for misconduct); their open
            // referrals are not stranded silently: each responsible Adviser is told what to do.
            if ($user->role === 'professional' && ($professional = $user->psychologyProfessional)) {
                $professionalCases = $this->releaseProfessionalCases($professional, $user);
            }
            if ($user->role === 'seeker' && ($seeker = $user->helpSeeker)) {
                $seekerClosed = $this->closeSeekerWork($seeker, $user);
            }
            $user->update(['is_active' => false]);
            $auditLogger->record($request->user(), 'account_deactivated', 'users', 'Account deactivated: '.$user->name, $request, $user);
        });

        if ($seekerClosed && ($seekerClosed[0] || $seekerClosed[1])) {
            return back()->with('success', 'Account deactivated.'
                .($seekerClosed[0] ? ' '.$seekerClosed[0].' open '.($seekerClosed[0] === 1 ? 'request was' : 'requests were').' withdrawn.' : '')
                .($seekerClosed[1] ? ' The Adviser'.($seekerClosed[1] === 1 ? ' of 1 open referral was' : 's of '.$seekerClosed[1].' open referrals were').' notified.' : ''));
        }

        if ($professionalCases > 0) {
            return back()->with('success', 'Account deactivated. '.$professionalCases.' open '.($professionalCases === 1 ? 'referral needs' : 'referrals need')
                .' another Professional; '.($professionalCases === 1 ? 'its Adviser was' : 'their Advisers were').' notified to transfer or reassign '.($professionalCases === 1 ? 'it' : 'them').'.');
        }

        if (! $handedOver) {
            return back()->with('success', 'Account deactivated.');
        }
        $moved = array_values(array_filter([
            $handedOver[0] ? $handedOver[0].' '.($handedOver[0] === 1 ? 'Helper' : 'Helpers') : null,
            $handedOver[1] ? $handedOver[1].' open '.($handedOver[1] === 1 ? 'referral' : 'referrals') : null,
            $handedOver[2] ? $handedOver[2].' screening '.($handedOver[2] === 1 ? 'review' : 'reviews') : null,
            $handedOver[3] ? $handedOver[3].' open '.($handedOver[3] === 1 ? 'emergency' : 'emergencies') : null,
        ]));
        $last = array_pop($moved);

        return back()->with('success', 'Account deactivated. '.($moved ? implode(', ', $moved).' and ' : '').$last.' moved to '.$handedOver['to'].'.');
    }

    /**
     * A Seeker's account is closed: a live chat or open emergency must end first; a request that has not
     * started is withdrawn (a recommended Helper is told); the Adviser and Professional of each open referral
     * are told the Seeker can no longer respond. Returns [requests withdrawn, referrals flagged].
     */
    private function closeSeekerWork(HelpSeeker $seeker, User $user): array
    {
        $open = \App\Models\Session::where('seeker_id', $seeker->id)->whereNotIn('session_status', ['completed', 'evaluated', 'cancelled', 'no_show'])->lockForUpdate()->get();
        $emergency = EmergencyAlert::where('seeker_id', $seeker->id)->whereNotIn('status', \App\Services\ModeratorEmergencyCases::TERMINAL)->whereNull('archived_at')->exists();
        if ($emergency || $open->contains(fn ($session) => $session->isActive())) {
            throw ValidationException::withMessages(['account' => 'This Seeker is in a live session or has an open emergency. Deactivate the account after the session ends and the emergency is concluded.']);
        }
        foreach ($open as $session) {
            app(\App\Services\SeekerWorkflowService::class)->cancel($user, $session, false, true);
        }
        $referrals = Referral::whereHas('session', fn ($query) => $query->where('seeker_id', $seeker->id))
            ->whereNotIn('status', [Referral::STATUS_COMPLETED, Referral::STATUS_CLOSED, Referral::STATUS_DECLINED, Referral::STATUS_WITHDRAWAL_REVIEW, Referral::STATUS_WITHDRAWN])->lockForUpdate()->get();
        foreach ($referrals as $referral) {
            if ($adviserUser = $referral->adviser?->user_account_id) {
                Notification::create(['user_account_id' => $adviserUser, 'title' => 'Referral Seeker deactivated', 'notification_type' => 'referral',
                    'message' => 'Referral #'.$referral->id.': the Seeker\'s account was deactivated, so they can no longer answer consent requests or appointments. Review the referral and close it if it cannot continue.',
                    'link' => '/adviser/referral/'.$referral->id]);
            }
            if ($professionalUser = $referral->professional?->user_account_id) {
                Notification::create(['user_account_id' => $professionalUser, 'title' => 'Referral Seeker deactivated', 'notification_type' => 'referral',
                    'message' => 'The Seeker\'s account was deactivated. Hold upcoming appointments until the Adviser confirms whether this referral continues.',
                    'link' => '/professional/referral/'.$referral->id]);
            }
            \App\Services\SupportAudit::record('referral_seeker_deactivated', $referral, ['adviser_id' => $referral->adviser_id, 'professional_id' => $referral->professional_id]);
        }

        return [$open->count(), $referrals->count()];
    }

    /** Referrals a Professional is responsible for, or is being asked to take over, that are still open. */
    private function professionalOpenReferrals(PsychologyProfessional $professional)
    {
        $transferIds = DB::table('referral_professional_transfers')->where('to_professional_id', $professional->id)->where('status', 'pending')->pluck('referral_id');

        return Referral::where(fn ($query) => $query
            ->where(fn ($q) => $q->where('professional_id', $professional->id)
                ->whereIn('status', [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS]))
            ->orWhereIn('id', $transferIds));
    }

    /**
     * On deactivation: transfers waiting on this Professional are cancelled, and the Adviser of every
     * open referral is asked to choose or transfer to another Professional. Returns the number of referrals.
     */
    private function releaseProfessionalCases(PsychologyProfessional $professional, User $user): int
    {
        $referrals = $this->professionalOpenReferrals($professional)->with('adviser.user')->lockForUpdate()->get();
        DB::table('referral_professional_transfers')->where('to_professional_id', $professional->id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'responded_at' => now(), 'updated_at' => now()]);
        foreach ($referrals as $referral) {
            $own = $referral->professional_id === $professional->id;
            $message = ! $own
                ? 'The Professional you asked to take over this case was deactivated, so the transfer was cancelled. Choose another Professional.'
                : ($referral->status === Referral::STATUS_PENDING_PROFESSIONAL
                    ? 'The Professional assigned to this referral was deactivated before accepting it. Choose another Professional.'
                    : 'The Professional handling this case was deactivated. Transfer it to another Professional and check its upcoming appointments.');
            if ($referral->adviser?->user?->is_active && $referral->adviser->user->role === 'adviser') {
                Notification::create(['user_account_id' => $referral->adviser->user_account_id, 'notification_type' => 'referral', 'type_icon' => 'fa-user-xmark',
                    'title' => 'Referral needs another Professional', 'message' => $message, 'link' => '/adviser/referral/'.$referral->id]);
            }
            \App\Services\SupportAudit::record('referral_professional_deactivated', $referral, ['professional_id' => $professional->id, 'deactivated_user_id' => $user->id, 'transfer_cancelled' => ! $own]);
        }

        return $referrals->count();
    }

    private function toDirectoryUser(User $user): array
    {
        $status = match ($user->approval_status) {
            'pending' => 'pending',
            'rejected' => 'rejected',
            default => $user->is_active ? 'active' : 'inactive',
        };
        $mail = $user->staffMails->first();
        $recipientChanged = $mail && ($mail->payload['email'] ?? '') !== $user->email;

        return [
            'id' => (string) $user->id,
            'openCases' => $user->role === 'professional' && $user->is_active && $user->psychologyProfessional
                ? $this->professionalOpenReferrals($user->psychologyProfessional)->count() : 0,
            'name' => $user->name,
            'email' => $user->email,
            'welcomeEmail' => ! $mail ? null : ['status' => $recipientChanged ? 'Account email address changed; delivery can be queued again' : ($mail->sent_at ? 'Accepted by email provider' : ($mail->failure_code ? 'Delivery issue: '.str_replace('_', ' ', $mail->failure_code) : 'Email queued')),
                'retryable' => ($recipientChanged || (! $mail->sent_at && $mail->failure_code)) && ! preg_match('/\.(local|test|invalid|example)$/i', $user->email)],
            'role' => $user->role,
            'roleLabel' => User::ROLE_LABELS[$user->role] ?? Str::headline($user->role),
            'status' => $status,
            'statusLabel' => ['pending' => 'Pending approval', 'rejected' => 'Not approved'][$status] ?? Str::headline($status),
            'joined' => $user->created_at?->timezone('Asia/Manila')->format('M Y') ?? '—',
            'avatarUrl' => $user->avatar_path ? asset($user->avatar_path) : null,
            'initials' => $user->initials(),
        ];
    }

    public function edit(User $user): View
    {
        $profile = $user->role === 'seeker' ? $user->helpSeeker : DB::table($this->profileTable($user))->where('user_account_id', $user->id)->first();

        return view('admin.users.edit', ['admin' => auth()->user(), 'account' => $user, 'profile' => $profile]);
    }

    public function update(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        if ($user->role !== 'seeker' && is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $rules = ['role' => 'prohibited', 'is_active' => 'prohibited', 'password' => 'prohibited'];
        if ($user->role === 'seeker') {
            $rules += ['age' => 'nullable|integer|between:1,120', 'gender' => 'nullable|in:male,female,non-binary,prefer-not-to-say,other,prefer_not_to_say'];
        } else {
            $rules += ['first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)]];
        }
        $helper = $user->role === 'helper' ? Helper::where('user_account_id', $user->id)->first() : null;
        if ($helper) {
            // Helpers made before Student IDs were required may still have none.
            $rules['student_id'] = [$helper->student_id ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'];
        }
        $data = $request->validate($rules, ['student_id.required' => "Enter the Helper's Student ID."]);
        if ($helper && filled($data['student_id'] ?? null) && Helper::studentIdTaken((string) $data['student_id'], $helper->id)) {
            throw ValidationException::withMessages(['student_id' => 'This Student ID already has a Helper account.']);
        }
        DB::transaction(function () use ($user, $data, $request, $auditLogger) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            if ($user->role === 'seeker') {
                $user->helpSeeker()->update($data);
            } else {
                $email = mb_strtolower(trim($data['email']));
                $user->update(['name' => trim($data['first_name']).' '.trim($data['last_name']), 'email' => $email,
                    'email_verified_at' => $email === $user->email ? $user->email_verified_at : null]);
                DB::table($this->profileTable($user))->where('user_account_id', $user->id)->update(['first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']), 'email' => $email]
                    + (array_key_exists('student_id', $data) ? ['student_id' => filled($data['student_id']) ? Helper::normalizeStudentId((string) $data['student_id']) : null] : []));
            }
            $auditLogger->record($request->user(), 'account_profile_updated', 'users', 'Profile updated; role and account status unchanged.', $request, $user);
        });

        return back()->with('success', 'Profile updated.');
    }

    public function reactivate(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        $request->validate(['confirm_reactivation' => 'required|accepted']);
        DB::transaction(function () use ($request, $user, $auditLogger) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            if ($user->is_active) {
                return;
            }
            if (in_array($user->approval_status, ['pending', 'rejected'], true)) {
                throw ValidationException::withMessages(['account' => 'This account request was never approved. Use Approve in Account requests instead of reactivating it.']);
            }
            $user->update(['is_active' => true]);
            $auditLogger->record($request->user(), 'account_reactivated', 'users', 'Account access restored; operational eligibility is evaluated separately.', $request, $user);
        });

        return back()->with('success', 'Account reactivated. Helper duty and readiness requirements still apply.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $request->validate(['confirm_reset' => 'required|accepted']);
        if ($user->role === 'seeker') {
            return back()->with('error', 'Seekers reset passwords through their private recovery email, which Admins cannot see.');
        }
        try {
            $result = Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Password-reset delivery failed. The password was not changed.');
        }

        return back()->with($result === Password::RESET_LINK_SENT ? 'success' : 'error', __($result));
    }

    public function retryWelcomeEmail(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        $request->validate(['confirm_email_retry' => 'required|accepted']);
        abort_unless(in_array($user->role, ['helper', 'moderator', 'adviser', 'professional'], true), 422);
        DB::transaction(function () use ($request, $user, $auditLogger) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $mail = $user->staffMails()->where('event_key', 'like', 'account-created-%')->latest('id')->lockForUpdate()->firstOrFail();
            if (preg_match('/\.(local|test|invalid|example)$/i', $user->email)) {
                throw ValidationException::withMessages(['email' => 'Use a deliverable staff email before requesting another delivery.']);
            }
            if ($mail->sent_at && ($mail->payload['email'] ?? '') === $user->email) {
                throw ValidationException::withMessages(['email' => 'The provider already accepted this account email. Check its delivery status and the recipient spam folder.']);
            }
            if (($mail->payload['email'] ?? '') !== $user->email) {
                app(StaffMailService::class)->enqueue($user, 'account-created-'.$user->id.'-'.substr(hash('sha256', $user->email), 0, 16), 'COMPASS - Account created', 'Your COMPASS staff account has been created. Sign in or use Forgot Password if you need a reset link.');
            } else {
                $mail->update(['attempts' => 0, 'failure_code' => null, 'available_at' => now()]);
            }
            $auditLogger->record($request->user(), 'account_email_retry_requested', 'users', 'Staff account email retry queued.', $request, $user);
        });

        return back()->with('success', 'Account email queued for delivery. The account itself was not recreated.');
    }

    private function profileTable(User $user): string
    {
        return match ($user->role) {
            'helper' => 'helpers','adviser' => 'advisers','moderator' => 'moderators','professional' => 'psychology_professionals','admin' => 'system_administrators',default => abort(422)
        };
    }
}
