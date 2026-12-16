@extends('layouts.auth')

@section('title', 'COMPASS - Complete your registration')
@section('subtitle', 'Staff registration')

@push('styles')
<style>
    .invite-form { display: grid; gap: 16px; }
    .invite-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1F2937; }
    .invite-field small { font-size: 13px; font-weight: 400; color: #475569; }
    .invite-field input { width: 100%; min-height: 44px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font: inherit; font-size: 15px; font-weight: 400; background: #fff; }
    .invite-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .invite-fixed { display: grid; gap: 4px; padding: 12px 14px; border: 1px solid #DCE6DF; border-radius: 12px; background: #F0F8F2; }
    .invite-fixed div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; font-size: 14px; }
    .invite-fixed span { color: #475569; }
    .invite-fixed strong { color: #1F2937; overflow-wrap: anywhere; }
    .invite-error { font-size: 13px; color: #B91C1C; font-weight: 500; }
    .invite-notice { padding: 14px; border-radius: 12px; border: 1px solid #F5D08A; background: #FFFBEB; color: #78350F; font-size: 14px; }
    @media (max-width: 400px) { .invite-row { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
    @if ($problem)
        @php
            $messages = [
                'missing' => ['This link is not valid', 'Check that you opened the whole link from your invitation email. If it still does not work, ask a COMPASS Administrator for a new invitation.'],
                'expired' => ['This invitation has expired', 'Ask the Administrator who invited you to send a new one.'],
                'accepted' => ['This invitation was already used', 'Your account is set up. Sign in with your email and password.'],
                'revoked' => ['This invitation was cancelled', 'Ask a COMPASS Administrator if you still need an account.'],
                'inviter_inactive' => ['This invitation is no longer valid', 'Ask a COMPASS Administrator to send a new one.'],
            ];
            [$heading, $text] = $messages[$problem] ?? $messages['missing'];
        @endphp
        <h1 class="auth-title">{{ $heading }}</h1>
        <p class="auth-intro">{{ $text }}</p>
        <a href="{{ route('login') }}" class="btn-primary block w-full py-3 rounded-xl text-white font-semibold text-center">Go to sign in</a>
    @elseif ($signedInAs)
        <h1 class="auth-title">Sign out first</h1>
        <p class="auth-intro">You are signed in as {{ $signedInAs }}. Sign out, then open the invitation link again to register the new account.</p>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold">Sign out</button>
        </form>
    @else
        <h1 class="auth-title">Complete your registration</h1>
        @if ($invitation->requires_approval)
            <p class="auth-intro">{{ $invitation->inviter?->name ? 'Adviser '.$invitation->inviter->name : 'An Adviser' }} invited you to COMPASS. Add your name, your license number and a password. An Administrator checks your license, then approves your account.</p>
        @else
            <p class="auth-intro">You were invited to COMPASS. Add your name and choose a password. Your account is ready as soon as you finish.</p>
        @endif

        @error('invitation')<div class="invite-notice" role="alert">{{ $message }}</div>@enderror

        <form method="POST" action="{{ route('staff.invitation.accept', ['token' => $token]) }}" class="invite-form" data-invite-form>
            @csrf
            <div class="invite-fixed" aria-label="Invitation details">
                <div><span>Email</span><strong>{{ $invitation->email }}</strong></div>
                <div><span>Role</span><strong>{{ $invitation->roleLabel() }}</strong></div>
                <div><span>Link expires</span><strong>{{ $invitation->expires_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</strong></div>
            </div>

            <div class="invite-row">
                <label class="invite-field" for="inviteFirst">First name<input id="inviteFirst" name="first_name" value="{{ old('first_name') }}" maxlength="100" autocomplete="given-name" required></label>
                <label class="invite-field" for="inviteLast">Last name<input id="inviteLast" name="last_name" value="{{ old('last_name') }}" maxlength="100" autocomplete="family-name" required></label>
            </div>
            @error('first_name')<span class="invite-error" role="alert">{{ $message }}</span>@enderror
            @error('last_name')<span class="invite-error" role="alert">{{ $message }}</span>@enderror

            @if ($invitation->requires_approval)
                <label class="invite-field" for="inviteLicense">Professional license number<input id="inviteLicense" name="license_number" value="{{ old('license_number') }}" maxlength="60" autocomplete="off" required aria-describedby="inviteLicenseHelp"><small id="inviteLicenseHelp">For example, your PRC license number. Only Administrators and Advisers see it.</small></label>
                @error('license_number')<span class="invite-error" role="alert">{{ $message }}</span>@enderror
            @endif

            <input type="hidden" name="username" value="{{ $invitation->email }}" autocomplete="username">
            <label class="invite-field" for="invitePassword">Password<input id="invitePassword" type="password" name="password" autocomplete="new-password" required><small>At least 8 characters with upper and lower case letters, a number and a symbol.</small></label>
            @error('password')<span class="invite-error" role="alert">{{ $message }}</span>@enderror
            <label class="invite-field" for="invitePassword2">Confirm password<input id="invitePassword2" type="password" name="password_confirmation" autocomplete="new-password" required></label>

            <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold" data-invite-submit>Create my account</button>
            @if ($invitation->role === 'admin')
                <p class="text-sm text-gray-600">Administrators also set up two-factor sign-in with an authenticator app the first time they sign in.</p>
            @endif
        </form>
    @endif
@endsection

@section('footer')
    <p class="text-center text-sm text-gray-500">Already have an account? <a href="{{ route('login') }}" class="text-green-700 font-medium underline underline-offset-2">Sign in</a></p>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-invite-form]');
    if (!form) return;
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting) { event.preventDefault(); return; }
        form.dataset.submitting = '1';
        const button = form.querySelector('[data-invite-submit]');
        button.disabled = true;
        button.textContent = 'Creating your account…';
    });
})();
</script>
@endpush
