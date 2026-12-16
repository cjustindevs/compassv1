<x-admin.layout
    title="User Management"
    page-title="Users"
    page-subtitle="Account directory and access"
    active-nav="users"
    search-placeholder="Search user accounts..."
    :search-query="$filters['q'] ?? ''"
    :search-action="route('admin.users')"
    :admin="$admin"
>
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}">COMPASS</a>
        <span aria-hidden="true">/</span>
        <span>Admin</span>
        <span aria-hidden="true">/</span>
        <strong aria-current="page">Users</strong>
    </nav>

    <header class="users-page-heading">
        <div>
            <h1>User management</h1>
            <p>
                {{ number_format($userSummary['registered']) }} registered {{ Str::plural('user', $userSummary['registered']) }}
                <span aria-hidden="true">·</span>
                {{ number_format($userSummary['unverified']) }} {{ Str::plural('account', $userSummary['unverified']) }} awaiting email verification
            </p>
        </div>

        <div class="users-page-actions">
            <button class="admin-button admin-button-secondary" type="button" data-dialog-open="invite-staff-dialog">
                <x-admin.icon name="send" :size="18" />
                Invite staff
            </button>
            <button class="admin-button admin-button-primary" type="button" data-dialog-open="create-user-dialog">
                <x-admin.icon name="user-plus" :size="18" />
                Create user
            </button>
        </div>
    </header>

    @foreach(['q','role','status'] as $filter) @error($filter)<div class="admin-flash" role="alert">{{ $message }}</div>@enderror @endforeach
    @error('confirm_deactivation')<div class="admin-flash" role="alert">{{ $message }}</div>@enderror
    @error('account')<div class="admin-flash" role="alert">{{ $message }}</div>@enderror
    @if (session('error'))<div class="admin-flash" role="alert">{{ session('error') }}</div>@endif
    @if (session('success'))
        <div class="admin-flash admin-flash-success" role="status">

            {{ session('success') }}
        </div>
    @endif

    @if (is_array($oneTime = session('invitation_link')))
        @php
            $why = match ($oneTime['reason'] ?? '') {
                'demo_mode' => 'Demo mode is on, so no email was sent.',
                'non_deliverable_address' => 'This address uses a test domain that cannot receive email.',
                'configuration_missing' => 'Email sending is not set up on this server.',
                default => 'The email service did not accept the message.',
            };
        @endphp
        <div class="admin-flash admin-flash-info invitation-link-notice" role="status">
            <div>
                <strong>{{ $why }}</strong>
                <p>Give this one-time link to {{ $oneTime['email'] }} yourself. It is shown only now. You can also try Resend later.</p>
                <div class="invitation-link-copy">
                    <input id="invitation-link-value" type="text" value="{{ $oneTime['link'] }}" readonly aria-label="One-time invitation link">
                    <button class="admin-button admin-button-secondary" type="button" data-copy-invitation>
                        <x-admin.icon name="copy" :size="16" /> Copy link
                    </button>
                </div>
            </div>
        </div>
    @endif

    <div class="admin-flash admin-flash-info" data-users-feedback role="status" hidden></div>

    @if ($pendingRequests->isNotEmpty())
    <section class="directory-card account-requests" aria-labelledby="requests-title">
        <header class="directory-header">
            <div>
                <h2 id="requests-title">Account requests</h2>
                <p class="selection-summary">{{ $pendingRequests->count() }} waiting. They cannot sign in until you approve them. Check each one against the staff you asked to sign up.</p>
            </div>
        </header>
        <ul class="account-request-list">
            @foreach ($pendingRequests as $pending)
                <li class="account-request" data-account-request>
                    <div class="account-request-who">
                        <strong>{{ $pending->name }} @if ($pending->role === 'admin')<span class="account-request-flag">Administrator access</span>@endif</strong>
                        @php $invitedBy = $pendingInvitations[$pending->id] ?? null; @endphp
                        <small>{{ $pending->email }} ({{ $invitedBy ? 'confirmed through the invitation email' : 'confirmed with a code' }})</small>
                        <small>{{ \App\Models\User::ROLE_LABELS[$pending->role] ?? $pending->role }} · requested {{ $pending->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</small>
                        @if ($invitedBy)
                            <small>Invited by Adviser {{ $invitedBy->inviter?->name ?? '(account removed)' }}</small>
                        @endif
                        @if ($pending->role === 'professional')
                            <small>License number: <strong>{{ $pendingLicenses[$pending->id] ?? 'Not given' }}</strong></small>
                        @endif
                    </div>
                    <div class="account-request-actions">
                        <form method="POST" action="{{ route('admin.users.approve', $pending) }}" data-single-submit>@csrf<button class="admin-button admin-button-primary" type="submit" aria-label="Approve {{ $pending->name }}">Approve</button></form>
                        <details class="account-request-reject">
                            <summary class="admin-button admin-button-danger-outline" aria-label="Reject {{ $pending->name }}">Reject</summary>
                            <form method="POST" action="{{ route('admin.users.reject', $pending) }}" data-single-submit>
                                @csrf
                                <label for="reject-reason-{{ $pending->id }}">Reason (optional, emailed to them)</label>
                                <textarea id="reject-reason-{{ $pending->id }}" name="reason" rows="2" maxlength="500"></textarea>
                                <button class="admin-button admin-button-danger-outline" type="submit">Reject request</button>
                            </form>
                        </details>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
    @endif

    <nav class="admin-role-tabs users-tabs" aria-label="User management views">
        <a href="{{ route('admin.users') }}" @if ($tab === 'directory') aria-current="page" @endif>User directory</a>
        <a href="{{ route('admin.users', ['tab' => 'invitations']) }}" @if ($tab === 'invitations') aria-current="page" @endif>
            Pending invitations <span class="users-tab-count">{{ $invitations->count() }}</span>
        </a>
    </nav>

    @if ($tab === 'invitations')
    <section class="directory-card" aria-labelledby="invitations-title" data-invitations>
        <header class="directory-header">
            <div>
                <h2 id="invitations-title">Pending invitations</h2>
                <p class="selection-summary">Invitations not used yet. Each link works once. Resending makes a new link and stops the old one.</p>
            </div>
        </header>
        @if ($invitations->isEmpty())
            <div class="directory-empty-state invitation-empty">
                <span aria-hidden="true"><x-admin.icon name="send" :size="20" /></span>
                <strong>No pending invitations</strong>
                <p>Use Invite staff to send an Adviser, Psychology Professional or Administrator a registration link.</p>
            </div>
        @else
        <div class="user-table-shell" tabindex="0" role="region" aria-label="Pending invitations">
            <table class="user-directory-table invitation-table">
                <thead>
                    <tr>
                        <th scope="col">Email</th>
                        <th scope="col">Role</th>
                        <th scope="col">Email status</th>
                        <th scope="col">Expires</th>
                        <th class="actions-column" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invitations as $invitation)
                        @php $expired = $invitation->status() === 'expired'; @endphp
                        <tr data-invitation-row>
                            <td>
                                <span class="directory-user-copy">
                                    <strong>{{ $invitation->email }}</strong>
                                    <small>Invited by {{ $invitation->inviter?->name ?? 'a former Administrator' }}</small>
                                </span>
                            </td>
                            <td><x-admin.user-role-badge :label="$invitation->roleLabel()" /></td>
                            <td>
                                @if ($invitation->sent_at)
                                    <span class="invitation-state is-sent">Sent {{ $invitation->sent_at->timezone('Asia/Manila')->format('M j, g:i A') }}</span>
                                @elseif ($invitation->delivery_failure === 'demo_mode')
                                    <span class="invitation-state is-failed">Link shown on screen (demo)</span>
                                @else
                                    <span class="invitation-state is-failed">Not delivered</span>
                                @endif
                            </td>
                            <td>
                                @if ($expired)
                                    <span class="invitation-state is-expired">Expired</span>
                                @else
                                    {{ $invitation->expires_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                                @endif
                            </td>
                            <td class="actions-column">
                                <div class="directory-row-actions">
                                    <form method="POST" action="{{ route('admin.invitations.resend', $invitation) }}" data-single-submit>
                                        @csrf
                                        <button class="admin-button admin-button-secondary" type="submit" aria-label="Resend invitation to {{ $invitation->email }}">
                                            <x-admin.icon name="refresh" :size="16" /> Resend
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.invitations.revoke', $invitation) }}" data-single-submit data-confirm-revoke="Revoke the invitation for {{ $invitation->email }}? The link stops working.">
                                        @csrf
                                        <button class="admin-button admin-button-danger-outline" type="submit" aria-label="Revoke invitation for {{ $invitation->email }}">Revoke</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
    @else
    <section class="directory-card" aria-labelledby="directory-title" data-user-directory data-server-directory>
        <header class="directory-header">
            <div>
                <h2 id="directory-title">Directory</h2>
                <p class="selection-summary" data-selection-summary aria-live="polite">No users selected</p>
            </div>

            <form method="GET" action="{{ route('admin.users') }}" class="directory-controls">
                <label class="directory-search" for="directory-search">
                    <x-admin.icon name="search" :size="18" />
                    <span class="sr-only">Search directory</span>
                    <input id="directory-search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" type="search" placeholder="Name or email..." autocomplete="off" data-directory-search>
                </label>

                <label class="role-filter" for="directory-role-filter">
                    <span class="sr-only">Filter by role</span>
                    <select id="directory-role-filter" name="role" data-role-filter>
                        <option value="">All roles</option>
                        @foreach ($roleOptions as $role => $label)
                            <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-admin.icon name="chevron-down" :size="15" />
                </label>
                <label class="role-filter"><span class="sr-only">Account status</span><select id="directory-status-filter" name="status"><option value="">All account statuses</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option><option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pending approval</option></select></label>
                <button class="admin-button admin-button-primary" type="submit">Search</button>
                <a class="admin-text-link" href="{{ route('admin.users') }}">Reset</a>
            </form>
        </header>

        <div class="user-table-shell" tabindex="0" role="region" aria-label="User accounts">
            <table class="user-directory-table">
                <thead>
                    <tr>
                        <th class="checkbox-column" scope="col">
                            <input type="checkbox" data-select-all aria-label="Select all displayed users">
                        </th>
                        <th scope="col">Name</th>
                        <th scope="col">Role</th>
                        <th scope="col">Account status</th>
                        <th scope="col">Joined</th>
                        <th class="actions-column" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody data-directory-body>
                    @foreach ($users as $user)
                        <tr
                            data-directory-row
                            data-user-id="{{ $user['id'] }}"
                            data-user-name="{{ Str::lower($user['name']) }}"
                            data-user-email="{{ Str::lower($user['email']) }}"
                            data-user-role="{{ $user['role'] }}"
                        >
                            <td class="checkbox-column">
                                <input
                                    type="checkbox"
                                    value="{{ $user['id'] }}"
                                    data-user-checkbox
                                    aria-label="Select {{ $user['name'] }}"
                                >
                            </td>
                            <td>
                                <div class="directory-user">
                                    <span class="directory-avatar" aria-hidden="true">
                                        @if ($user['avatarUrl'])
                                            <img src="{{ $user['avatarUrl'] }}" alt="">
                                        @else
                                            {{ $user['initials'] }}
                                        @endif
                                    </span>
                                    <span class="directory-user-copy">
                                        <strong>{{ $user['name'] }}</strong>
                                        <small>{{ $user['email'] }}</small>
                                        @if($user['welcomeEmail'])<small class="account-mail-status">{{ $user['welcomeEmail']['status'] }}</small>@endif
                                    </span>
                                </div>
                                @if($user['welcomeEmail']['retryable']??false)
                                <form method="POST" action="{{ route('admin.users.welcome-email.retry',$user['id']) }}" class="account-mail-retry" data-single-submit>@csrf<input type="hidden" name="confirm_email_retry" value="1"><button class="admin-button admin-button-secondary" type="submit">Retry account email</button></form>
                                @endif
                            </td>
                            <td><x-admin.user-role-badge :label="$user['roleLabel']" /></td>
                            <td><x-admin.user-status-badge :status="$user['status']" :label="$user['statusLabel']" /></td>
                            <td class="joined-cell">{{ $user['joined'] }}</td>
                            <td class="actions-column">
                                <div class="directory-row-actions">
                                <a class="admin-button admin-button-secondary" href="{{ route('admin.users.edit', $user['id']) }}">Edit Profile</a>
                                @if ($user['status'] === 'active' && (string) $admin->id !== $user['id'])
                                    <button class="admin-button admin-button-danger-outline" type="button" data-deactivate-user data-deactivate-url="{{ route('admin.users.deactivate', $user['id']) }}" data-user-name="{{ $user['name'] }}" data-user-role="{{ $user['role'] }}" data-open-cases="{{ $user['openCases'] }}" aria-label="Deactivate {{ $user['name'] }}">Deactivate</button>
                                @elseif (in_array($user['status'], ['pending', 'rejected'], true))
                                    <span class="admin-account-note">{{ $user['status'] === 'pending' ? 'Waiting for approval' : 'Request not approved' }}</span>
                                @elseif ((string) $admin->id === $user['id'])
                                    <span class="admin-account-note">Your account</span>
                                @else
                                    <button class="admin-button admin-button-secondary" type="button" data-reactivate-user data-reactivate-url="{{ route('admin.users.reactivate',$user['id']) }}" data-user-name="{{ $user['name'] }}">Reactivate</button>
                                @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach

                    <tr class="directory-empty-row" data-directory-empty @if ($users->isNotEmpty()) hidden @endif>
                        <td colspan="6">
                            <div class="directory-empty-state">
                                <span></span>
                                <strong>No users found</strong>
                                <p>Try changing your search or role filter.</p>
                                <a href="{{ route('admin.users') }}">Clear filters</a>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <footer class="admin-directory-pagination">{{ $users->links() }}</footer>
    </section>
    @endif

    <x-admin.dialog
        id="invite-staff-dialog"
        title="Invite staff"
        description="We email a secure, single-use registration link. The person adds their own name and password."
        :open-on-load="$errors->invite->any()"
    >
        <form method="POST" action="{{ route('admin.invitations.store') }}" data-dialog-form data-single-submit>
            @csrf
            <div class="admin-dialog-body">
                @error('invitation', 'invite') <p class="field-validation" role="alert">{{ $message }}</p> @enderror
                <label class="admin-field">
                    <span>Email address</span>
                    <input name="email" type="email" value="{{ $errors->invite->any() ? old('email') : '' }}" maxlength="255" autocomplete="off" required>
                    @error('email', 'invite') <small class="field-validation">{{ $message }}</small> @enderror
                </label>
                <div class="form-grid form-grid-two">
                    <label class="admin-field">
                        <span>Assigned role</span>
                        <select name="role" required>
                            <option value="" disabled @selected(! $errors->invite->any() || old('role') === null)>Select role</option>
                            @foreach ($invitationRoles as $role => $label)
                                <option value="{{ $role }}" @selected($errors->invite->any() && old('role') === $role)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('role', 'invite') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                    <label class="admin-field">
                        <span>Invitation expires after</span>
                        <select name="expires_in" required>
                            @foreach (\App\Models\StaffInvitation::EXPIRY_OPTIONS as $hours => $label)
                                <option value="{{ $hours }}" @selected((int) ($errors->invite->any() ? old('expires_in', \App\Models\StaffInvitation::DEFAULT_EXPIRY_HOURS) : \App\Models\StaffInvitation::DEFAULT_EXPIRY_HOURS) === $hours)>{{ $label }}{{ $hours === \App\Models\StaffInvitation::DEFAULT_EXPIRY_HOURS ? ' (default)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('expires_in', 'invite') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                </div>
                <p class="field-note">The link works once and stops when it expires. Administrator invitations give full system access, so check the address carefully. Helpers and Moderators are added with Create user.</p>
            </div>
            <footer class="admin-dialog-footer">
                <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                <button class="admin-button admin-button-primary" type="submit">
                    <x-admin.icon name="send" :size="17" /> Send invitation
                </button>
            </footer>
        </form>
    </x-admin.dialog>


    <x-admin.dialog
        id="create-user-dialog"
        title="Create user"
        description="Create an account and set its first password. Advisers, Psychology Professionals and Administrators can instead get an invitation and set their own."
        :open-on-load="old('_dialog') === 'create-user-dialog' && $errors->any()"
    >
        <form method="POST" action="{{ route('admin.users.store') }}" data-dialog-form data-single-submit>
            @csrf
            <input type="hidden" name="creation_token" value="{{ old('creation_token', (string)\Illuminate\Support\Str::uuid()) }}">
            <input type="hidden" name="_dialog" value="create-user-dialog">

            @php
                $createRole = old('_dialog') === 'create-user-dialog' ? old('role') : null;
                $roleNotes = [
                    'helper' => 'Helpers confirm their email with a code at first sign-in. A Moderator then assigns their Adviser, who verifies them before they take sessions.',
                    'moderator' => 'Moderators can sign in right away to manage the queue and Helper assignments.',
                    'adviser' => 'Advisers supervise Helpers and review referrals. Invite staff is the easier way: they choose their own password.',
                    'professional' => 'Psychology Professionals receive referrals. Invite staff is the easier way: they choose their own password.',
                    'admin' => 'Administrators have full system access and set up two-factor sign-in at first sign-in. Invite staff is safer: they choose their own password.',
                ];
            @endphp
            <div class="admin-dialog-body">
                <fieldset class="dialog-fieldset">
                    <legend>Role and access</legend>
                    <div class="form-grid form-grid-two">
                        <label class="admin-field">
                            <span>Role</span>
                            <select name="role" required data-create-role>
                                <option value="" disabled @selected($createRole === null)>Select role</option>
                                @foreach ($roleOptions as $role => $label)
                                    @continue($role === 'seeker')
                                    <option value="{{ $role }}" @selected($createRole === $role)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('role') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                        <label class="admin-field">
                            <span>Account status</span>
                            <select name="account_status" required>
                                <option value="active" @selected(old('account_status', 'active') === 'active')>Active</option>
                                <option value="pending" @selected(old('account_status') === 'pending')>Pending (cannot sign in yet)</option>
                            </select>
                            @error('account_status') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <p class="field-note" data-role-note data-notes='@json($roleNotes)'>{{ $roleNotes[$createRole] ?? 'Choose a role to see what this account needs. Help Seekers register themselves.' }}</p>
                </fieldset>

                <fieldset class="dialog-fieldset">
                    <legend>Basic information</legend>
                    <div class="form-grid form-grid-two">
                        <label class="admin-field">
                            <span>First name</span>
                            <input name="first_name" type="text" value="{{ old('first_name') }}" maxlength="100" autocomplete="given-name" required>
                            @error('first_name') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                        <label class="admin-field">
                            <span>Last name</span>
                            <input name="last_name" type="text" value="{{ old('last_name') }}" maxlength="100" autocomplete="family-name" required>
                            @error('last_name') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <label class="admin-field">
                        <span>Email address</span>
                        <input name="email" type="email" value="{{ old('_dialog') === 'create-user-dialog' ? old('email') : '' }}" maxlength="255" autocomplete="email" required>
                        @error('email') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                    <label class="admin-field" data-helper-only @if ($createRole !== 'helper') hidden @endif>
                        <span>Student ID</span>
                        <input name="student_id" value="{{ old('student_id') }}" maxlength="40" autocomplete="off" placeholder="e.g. 2023-00123" @if ($createRole === 'helper') required @else disabled @endif>
                        @error('student_id') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                </fieldset>

                <fieldset class="dialog-fieldset">
                    <legend>Initial password</legend>
                    <div class="form-grid form-grid-two">
                        <label class="admin-field">
                            <span>Initial password</span>
                            <input name="password" type="password" value="" maxlength="255" autocomplete="new-password" required>
                            @error('password') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                        <label class="admin-field">
                            <span>Confirm password</span>
                            <input name="password_confirmation" type="password" value="" maxlength="255" autocomplete="new-password" required>
                            @error('password_confirmation') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <p class="field-note">At least 8 characters with upper and lower case letters, a number, and a symbol. Share this initial password with the user securely.</p>
                </fieldset>
            </div>

            <footer class="admin-dialog-footer">
                <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                <button class="admin-button admin-button-primary" type="submit">
                    <x-admin.icon name="user-plus" :size="17" /> Create user
                </button>
            </footer>
        </form>
    </x-admin.dialog>


    <x-admin.dialog
        id="deactivate-user-dialog"
        title="Deactivate user?"
        description="Accounts with protected Helper obligations cannot be deactivated."
        size="small"
    >
        <div class="admin-dialog-body">
            <p class="confirmation-copy">You are preparing to deactivate <strong data-deactivate-name>this user</strong>. They will no longer be able to sign in. Existing records and history will be retained.</p>
            <p class="confirmation-copy" data-open-cases-note role="status" hidden>This Professional has <strong data-open-cases-count>0 open referrals</strong>. Each one's Adviser will be notified to transfer or reassign it, and transfers waiting on this Professional are cancelled.</p>
            <label class="admin-field" data-replacement-field hidden>
                <span>Adviser who takes over their Helpers, open referrals, screening reviews and emergencies</span>
                <select name="replacement_adviser_id" form="deactivateUserForm">
                    <option value="">Choose an Adviser</option>
                    @foreach ($activeAdvisers as $option)
                        <option value="{{ $option->id }}" data-user-id="{{ $option->user_account_id }}">{{ $option->full_name }} ({{ $option->helpers_count }} {{ $option->helpers_count === 1 ? 'Helper' : 'Helpers' }})</option>
                    @endforeach
                </select>
                <small class="field-validation" style="color:var(--admin-muted)">Required when the Adviser still supervises Helpers or has open referrals, screening reviews or emergencies.</small>
            </label>
            @error('replacement_adviser_id') <p class="field-validation" role="alert">{{ $message }}</p> @enderror
        </div>
        <footer class="admin-dialog-footer">
            <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
            <form method="POST" data-deactivate-form id="deactivateUserForm">@csrf<input type="hidden" name="confirm_deactivation" value="1"><button class="admin-button admin-button-danger" type="submit">Confirm deactivation</button></form>
        </footer>
    </x-admin.dialog>
    <x-admin.dialog id="reactivate-user-dialog" title="Reactivate user?" description="Restore account access. Duty, verification, and readiness are still required for Helpers." size="small">
        <div class="admin-dialog-body"><p>Restore access for <strong data-reactivate-name>this user</strong>?</p></div>
        <form method="POST" data-reactivate-form data-single-submit>@csrf<input type="hidden" name="confirm_reactivation" value="1">
            <footer class="admin-dialog-footer"><button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button><button class="admin-button admin-button-primary" type="submit">Confirm reactivation</button></footer>
        </form>
    </x-admin.dialog>
    <script>
        document.querySelector('[data-copy-invitation]')?.addEventListener('click', async (event) => {
            const field = document.getElementById('invitation-link-value');
            const button = event.currentTarget;
            try { await navigator.clipboard.writeText(field.value); button.lastChild.textContent = ' Copied'; }
            catch { field.select(); button.lastChild.textContent = ' Press Ctrl+C to copy'; }
        });
        (() => {
            const role = document.querySelector('[data-create-role]');
            const note = document.querySelector('[data-role-note]');
            const studentField = document.querySelector('[data-helper-only]');
            if (!role || !note || !studentField) return;
            const notes = JSON.parse(note.dataset.notes || '{}');
            const input = studentField.querySelector('input');
            role.addEventListener('change', () => {
                const helper = role.value === 'helper';
                studentField.hidden = !helper;
                input.disabled = !helper;
                input.required = helper;
                note.textContent = notes[role.value] || note.textContent;
            });
        })();
        document.querySelectorAll('form[data-confirm-revoke]').forEach((form) => form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirmRevoke)) { event.preventDefault(); event.stopImmediatePropagation(); }
        }, true));
    </script>
</x-admin.layout>
