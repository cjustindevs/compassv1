@php
    $roleLabel = \App\Models\User::ROLE_LABELS[$account->role] ?? $account->role;
    $statusLabel = match (true) {
        $account->approval_status === 'pending' => 'Pending approval',
        $account->approval_status === 'rejected' => 'Request not approved',
        (bool) $account->is_active => 'Active',
        default => 'Inactive',
    };
    $isSeeker = $account->role === 'seeker';
    $isHelper = $account->role === 'helper';
@endphp
<x-admin.layout title="Edit Profile" page-title="Users" page-subtitle="Edit profile" :admin="$admin" active-nav="users">
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}">COMPASS</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('admin.users') }}">Users</a>
        <span aria-hidden="true">/</span>
        <strong aria-current="page">Edit profile</strong>
    </nav>

    <header class="users-page-heading">
        <div>
            <h1>Edit profile</h1>
            <p>{{ $account->name }} <span aria-hidden="true">·</span> {{ $roleLabel }} <span aria-hidden="true">·</span> {{ $statusLabel }}</p>
        </div>
        <div class="users-page-actions">
            <a class="admin-button admin-button-secondary" href="{{ route('admin.users') }}">
                <x-admin.icon name="arrow-left" :size="17" /> Back to users
            </a>
        </div>
    </header>

    @if (session('success'))<div class="admin-flash admin-flash-success" role="status">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="admin-flash" role="alert">{{ session('error') }}</div>@endif

    <div class="profile-edit-layout">
        <section class="directory-card profile-edit-card" aria-labelledby="profile-details-title">
            <header class="directory-header">
                <div>
                    <h2 id="profile-details-title">Profile details</h2>
                    <p class="selection-summary">{{ $isSeeker ? 'Help Seekers keep their nickname and recovery email private. Only these details can be changed here.' : 'Saved to the account and its '.$roleLabel.' profile.' }}</p>
                </div>
            </header>

            <form method="POST" action="{{ route('admin.users.update', $account) }}" data-single-submit>
                @csrf
                @method('PATCH')
                <div class="profile-edit-body">
                    <fieldset class="dialog-fieldset">
                        <legend>Basic information</legend>
                        @if ($isSeeker)
                            <div class="form-grid form-grid-two">
                                <label class="admin-field">
                                    <span>Age</span>
                                    <input type="number" name="age" min="1" max="120" value="{{ old('age', $profile?->age) }}">
                                    @error('age') <small class="field-validation">{{ $message }}</small> @enderror
                                </label>
                                <label class="admin-field">
                                    <span>Gender</span>
                                    <select name="gender">
                                        <option value="">Not specified</option>
                                        @foreach (array_unique(array_merge(['male', 'female', 'non-binary', 'prefer-not-to-say'], in_array($profile?->gender, ['other', 'prefer_not_to_say'], true) ? [$profile->gender] : [])) as $gender)
                                            <option value="{{ $gender }}" @selected(old('gender', $profile?->gender) === $gender)>{{ ucwords(str_replace(['_', '-'], ' ', $gender)) }}</option>
                                        @endforeach
                                    </select>
                                    @error('gender') <small class="field-validation">{{ $message }}</small> @enderror
                                </label>
                            </div>
                        @else
                            <div class="form-grid form-grid-two">
                                <label class="admin-field">
                                    <span>First name</span>
                                    <input name="first_name" required maxlength="100" autocomplete="off" value="{{ old('first_name', $profile?->first_name) }}">
                                    @error('first_name') <small class="field-validation">{{ $message }}</small> @enderror
                                </label>
                                <label class="admin-field">
                                    <span>Last name</span>
                                    <input name="last_name" required maxlength="100" autocomplete="off" value="{{ old('last_name', $profile?->last_name) }}">
                                    @error('last_name') <small class="field-validation">{{ $message }}</small> @enderror
                                </label>
                            </div>
                            <label class="admin-field">
                                <span>Email address</span>
                                <input type="email" name="email" required maxlength="255" autocomplete="off" value="{{ old('email', $account->email) }}">
                                @error('email') <small class="field-validation">{{ $message }}</small> @enderror
                            </label>
                            @if ($isHelper)
                                <label class="admin-field">
                                    <span>Student ID</span>
                                    <input name="student_id" maxlength="40" autocomplete="off" value="{{ old('student_id', $profile?->student_id) }}" @if ($profile?->student_id) required @endif>
                                    @error('student_id') <small class="field-validation">{{ $message }}</small> @enderror
                                </label>
                            @endif
                            <p class="field-note">If you change the email, it is marked as not yet confirmed.{{ $isHelper ? ' The Helper confirms the new address with a code at their next sign-in.' : '' }}</p>
                        @endif
                    </fieldset>

                    <fieldset class="dialog-fieldset">
                        <legend>Account</legend>
                        <div class="form-grid form-grid-two">
                            <label class="admin-field">
                                <span>Role</span>
                                <input value="{{ $roleLabel }}" readonly aria-describedby="locked-account-note">
                            </label>
                            <label class="admin-field">
                                <span>Account status</span>
                                <input value="{{ $statusLabel }}" readonly aria-describedby="locked-account-note">
                            </label>
                        </div>
                        <p class="field-note" id="locked-account-note">The role stays fixed so linked records stay correct. Use Deactivate or Reactivate in the User directory to change access.</p>
                    </fieldset>
                </div>
                <footer class="admin-dialog-footer">
                    <a class="admin-button admin-button-secondary" href="{{ route('admin.users') }}">Cancel</a>
                    <button class="admin-button admin-button-primary" type="submit">
                        <x-admin.icon name="save" :size="17" /> Save changes
                    </button>
                </footer>
            </form>
        </section>

        <section class="directory-card profile-edit-card" aria-labelledby="password-title">
            <header class="directory-header">
                <div>
                    <h2 id="password-title">Password</h2>
                    <p class="selection-summary">Administrators never see or set another person's password.</p>
                </div>
            </header>
            <div class="profile-edit-body">
                @if ($isSeeker)
                    <p class="field-note">Help Seekers reset their password through their private recovery email, which Administrators cannot see.</p>
                @else
                    <form method="POST" action="{{ route('admin.users.password-reset', $account) }}" class="profile-reset-form" data-single-submit>
                        @csrf
                        <p>We email a password-reset link to <strong>{{ $account->email }}</strong>. Their current password keeps working until they choose a new one.</p>
                        <label class="profile-reset-confirm">
                            <input type="checkbox" name="confirm_reset" value="1" required>
                            <span>I checked that this is the right person.</span>
                        </label>
                        @error('confirm_reset') <small class="field-validation">{{ $message }}</small> @enderror
                        <button class="admin-button admin-button-secondary" type="submit">
                            <x-admin.icon name="key" :size="17" /> Send reset link
                        </button>
                    </form>
                @endif
            </div>
        </section>
    </div>
</x-admin.layout>
