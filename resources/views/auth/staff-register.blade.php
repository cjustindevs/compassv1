@extends('layouts.auth')

@section('title', 'COMPASS - Request a staff account')
@section('subtitle', 'Staff account request')

@push('styles')
<style>
    .staff-form { display: grid; gap: 16px; }
    .staff-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1F2937; }
    .staff-field small { font-size: 13px; font-weight: 400; color: #6B7280; }
    .staff-field input { width: 100%; min-height: 44px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font: inherit; font-size: 15px; font-weight: 400; background: #fff; }
    .staff-field[hidden] { display: none; }
    .staff-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .staff-roles { display: grid; gap: 8px; border: 0; padding: 0; margin: 0; min-width: 0; }
    .staff-roles legend { display: block; font-size: 14px; font-weight: 600; color: #1F2937; margin-bottom: 6px; padding: 0; }
    .staff-role { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font-size: 15px; cursor: pointer; }
    .staff-role:has(input:checked) { border-color: #078749; background: #F0F8F2; }
    .staff-role input { width: 18px; height: 18px; accent-color: #078749; flex: none; }
    .staff-inline { display: flex; gap: 8px; }
    .staff-inline input { flex: 1; min-width: 0; }
    .staff-inline button { flex: none; min-height: 44px; padding: 0 14px; border-radius: 12px; border: 1px solid #078749; color: #087341; background: #fff; font-weight: 600; font-size: 14px; cursor: pointer; }
    .staff-inline button:disabled { opacity: .55; cursor: default; }
    .staff-msg { font-size: 13px; margin: 0; min-height: 1px; }
    .staff-msg[data-tone="error"] { color: #B91C1C; }
    .staff-msg[data-tone="ok"] { color: #087341; }
    .staff-error { font-size: 13px; color: #B91C1C; font-weight: 500; }
    .staff-note { font-size: 13px; color: #6B7280; margin: 0; }
    @media (max-width: 400px) { .staff-row { grid-template-columns: 1fr; } .staff-inline { flex-wrap: wrap; } .staff-inline button { flex: 1 1 100%; } }
</style>
@endpush

@section('content')
    <h1 class="auth-title">Request a staff account</h1>
    <p class="auth-intro">For Advisers, Psychology Professionals and Administrators. An Administrator approves every request before you can sign in.</p>

    <form method="POST" action="{{ route('staff.register.store') }}" class="staff-form" data-staff-form novalidate>
        @csrf
        <fieldset class="staff-roles">
            <legend>Role you are requesting</legend>
            @foreach($roles as $value => $label)
                <label class="staff-role"><input type="radio" name="role" value="{{ $value }}" @checked(old('role') === $value) required> {{ $label }}</label>
            @endforeach
            @error('role')<span class="staff-error" role="alert">{{ $message }}</span>@enderror
        </fieldset>

        <div class="staff-row">
            <label class="staff-field" for="staffFirst">First name<input id="staffFirst" name="first_name" value="{{ old('first_name') }}" maxlength="100" autocomplete="given-name" required></label>
            <label class="staff-field" for="staffLast">Last name<input id="staffLast" name="last_name" value="{{ old('last_name') }}" maxlength="100" autocomplete="family-name" required></label>
        </div>
        @error('first_name')<span class="staff-error" role="alert">{{ $message }}</span>@enderror
        @error('last_name')<span class="staff-error" role="alert">{{ $message }}</span>@enderror

        <div class="staff-field">
            <label for="staffEmail">Email</label>
            <div class="staff-inline">
                <input id="staffEmail" type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email" required data-staff-email>
                <button type="button" data-staff-send>Send code</button>
            </div>
            <small>We send a 6-digit code to confirm this email is yours.</small>
            @error('email')<span class="staff-error" role="alert">{{ $message }}</span>@enderror
        </div>

        <div class="staff-field" data-staff-code-row hidden>
            <label for="staffCode">6-digit code</label>
            <div class="staff-inline">
                <input id="staffCode" inputmode="numeric" maxlength="6" autocomplete="one-time-code" data-staff-code>
                <button type="button" data-staff-verify>Confirm</button>
            </div>
        </div>
        <p class="staff-msg" data-staff-msg role="status" aria-live="polite"></p>

        <label class="staff-field" for="staffPassword">Password<input id="staffPassword" type="password" name="password" autocomplete="new-password" required><small>Use at least 8 characters with upper and lower case letters, a number and a symbol.</small></label>
        @error('password')<span class="staff-error" role="alert">{{ $message }}</span>@enderror
        <label class="staff-field" for="staffPassword2">Confirm password<input id="staffPassword2" type="password" name="password_confirmation" autocomplete="new-password" required></label>

        <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold" data-staff-submit>Send request</button>
        <p class="staff-note">Helpers are added by their Adviser or a Moderator, and Moderators by an Adviser. Help Seekers use <a href="{{ route('register') }}" class="text-green-700 underline">Get Started</a>.</p>
    </form>
@endsection

@section('footer')
    <p class="text-center text-sm text-gray-500">Already approved? <a href="{{ route('login') }}" class="text-green-700 font-medium underline underline-offset-2">Sign in</a></p>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-staff-form]');
    if (!form) return;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const email = form.querySelector('[data-staff-email]');
    const send = form.querySelector('[data-staff-send]');
    const codeRow = form.querySelector('[data-staff-code-row]');
    const code = form.querySelector('[data-staff-code]');
    const verify = form.querySelector('[data-staff-verify]');
    const submit = form.querySelector('[data-staff-submit]');
    const msg = form.querySelector('[data-staff-msg]');
    // After a server-side error the confirmed email is still valid for its 10 minutes.
    let confirmedEmail = @json(old('email') ? strtolower((string) old('email')) : null);
    let resendTimer = null;
    const say = (text, tone) => { msg.textContent = text || ''; msg.dataset.tone = tone || ''; };
    const post = async (url, body) => {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || (data.errors && Object.values(data.errors)[0][0]) || 'Something went wrong. Try again.');
        return data;
    };
    const markConfirmed = (on) => {
        send.disabled = on; send.textContent = on ? 'Confirmed' : 'Send code';
        if (on) { clearTimeout(resendTimer); codeRow.hidden = true; }
    };
    if (confirmedEmail && confirmedEmail === email.value.trim().toLowerCase()) markConfirmed(true);

    send.addEventListener('click', async () => {
        if (!email.value.trim() || !email.checkValidity()) { say('Enter a valid email first.', 'error'); email.focus(); return; }
        send.disabled = true;
        try {
            const data = await post(@json(route('registration.otp.send')), { email: email.value.trim() });
            codeRow.hidden = false; code.value = ''; code.focus();
            say(data.message, 'ok');
            send.textContent = 'Send again';
            resendTimer = setTimeout(() => { if (!confirmedEmail) send.disabled = false; }, (data.retry_after || 60) * 1000);
        } catch (error) { say(error.message, 'error'); send.disabled = false; }
    });
    const confirmCode = async () => {
        if (!/^\d{6}$/.test(code.value.trim())) { say('Enter the 6-digit code from your email.', 'error'); code.focus(); return; }
        verify.disabled = true;
        try {
            await post(@json(route('registration.otp.verify')), { otp: code.value.trim() });
            confirmedEmail = email.value.trim().toLowerCase();
            markConfirmed(true);
            say('Email confirmed. Finish the form and send your request.', 'ok');
        } catch (error) { say(error.message, 'error'); }
        finally { verify.disabled = false; }
    };
    verify.addEventListener('click', confirmCode);
    code.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); confirmCode(); } });
    email.addEventListener('input', () => {
        if (confirmedEmail && email.value.trim().toLowerCase() !== confirmedEmail) {
            confirmedEmail = null; markConfirmed(false); say('');
        }
    });
    form.addEventListener('submit', (event) => {
        if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
        if (!confirmedEmail) { event.preventDefault(); say('Confirm your email with the 6-digit code first.', 'error'); email.focus(); return; }
        if (form.dataset.submitting) { event.preventDefault(); return; }
        form.dataset.submitting = '1'; submit.disabled = true; submit.textContent = 'Sending…';
    });
})();
</script>
@endpush
