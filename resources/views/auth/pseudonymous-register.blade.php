@extends('layouts.auth')
@section('container-width', 'max-w-4xl')
@section('title', 'Create Account - COMPASS')
@section('subtitle', 'Join COMPASS Peer Support System')

@php
    $verifiedUntil = (int) session('registration_verified_until', 0);
    $isVerified = $verifiedUntil > now()->timestamp && session('registration_verified_email');
    $maskedEmail = '';
    if ($isVerified) {
        [$local, $domain] = array_pad(explode('@', (string) session('registration_verified_email'), 2), 2, '');
        $maskedEmail = mb_substr($local, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($local) - 1))).'@'.$domain;
    }
    $alias = (string) session('registration_alias');
    // Back from the server with errors: return to the step that needs attention.
    $startStep = ! $errors->any() ? 1 : ($isVerified && ! $errors->has('email') ? 3 : 2);
@endphp

@section('content')
<h1 class="auth-title">Create your account</h1>
<p class="auth-intro">Three short steps. Helpers never see your real name or email: you talk with them under a nickname.</p>
<ol class="auth-progress registration-progress" aria-label="Registration progress">
    <li id="registration-progress-1" data-step="1" @if($startStep === 1) aria-current="step" @endif @class(['is-done' => $startStep > 1])><span aria-hidden="true">1</span> Agree to terms</li>
    <li id="registration-progress-2" data-step="2" @if($startStep === 2) aria-current="step" @endif @class(['is-done' => $startStep > 2])><span aria-hidden="true">2</span> Verify email</li>
    <li id="registration-progress-3" data-step="3" @if($startStep === 3) aria-current="step" @endif><span aria-hidden="true">3</span> Set up account</li>
</ol>
@if ($errors->any())
    <div role="alert" class="registration-alert">{{ $errors->first('registration') ?: ($errors->first('email') ?: 'Please check the highlighted fields below.') }}</div>
@endif

{{-- STEP 1: Terms and Conditions + Privacy Notice (verbatim, consent first) --}}
<section id="registrationStep1" class="registration-step {{ $startStep === 1 ? '' : 'hidden' }}" aria-labelledby="step1-heading">
    <h2 id="step1-heading" tabindex="-1" class="registration-step-title">Read and agree to the terms</h2>
    <p class="registration-step-lead">Please read the Terms and Conditions and the Privacy Notice to the end. They explain what COMPASS is, what it is not, and how your information is protected.</p>
    <div class="agreement-scroll" id="agreementScroll" tabindex="0" aria-label="Terms and privacy documents" aria-describedby="agreement-hint">
        @include('partials.terms-text')
        <hr class="my-4 border-gray-200">
        @include('partials.privacy-text')
    </div>
    <div class="agreement-meter" aria-hidden="true"><span id="agreement-meter-fill"></span></div>
    <p id="agreement-hint" class="registration-hint" aria-live="polite">Scroll to the end of the documents to continue.</p>
    <label class="agreement-check">
        <input type="checkbox" id="agree-terms-checkbox" value="1" disabled>
        <span>I have read and understood the Terms and Conditions and the Privacy Notice, and I agree to them.</span>
    </label>
    <p id="agree-error" class="text-sm text-red-600 mt-1" role="alert"></p>
    <button type="button" id="agree-continue" class="registration-action registration-action-solid" disabled>Agree and continue <x-ui-icon name="arrow-right" /></button>
</section>

{{-- STEP 2: Email verification --}}
<section id="registrationStep2" class="registration-step {{ $startStep === 2 ? '' : 'hidden' }}" aria-labelledby="step2-heading">
    <h2 id="step2-heading" tabindex="-1" class="registration-step-title">Verify your email</h2>
    <p class="registration-step-lead">We send a 6-digit code to your Gmail or other email. Your email is stored encrypted, used only to recover your password, and never shown to Helpers.</p>
    @if(app(\App\Services\OtpMailConfiguration::class)->demoEnabled())<p class="registration-demo-note">Demo Mode: your code is shown on this page. No email is sent.</p>@endif
    <div id="email-step" class="verification-panel">
        <div>
            <label for="verification-email" class="registration-label">Email for verification <span class="text-red-500" aria-hidden="true">*</span></label>
            <div class="registration-input-action">
                <input id="verification-email" type="email" autocomplete="email" class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white" placeholder="you@gmail.com">
                <button id="send-code" type="button" class="registration-action registration-action-solid"><x-ui-icon name="send" /> <span>Send code</span></button>
            </div>
            @error('email') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="verification-code" class="registration-label">6-digit code</label>
            <div class="registration-input-action">
                <input id="verification-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" class="input-focus registration-code-input w-full rounded-xl border border-gray-200 bg-white" placeholder="••••••" aria-describedby="verification-status">
                <button id="verify-code" type="button" class="registration-action registration-action-solid"><x-ui-icon name="check-circle" /> Verify</button>
            </div>
        </div>
        <p id="verification-status" role="status" aria-live="polite" class="registration-hint"></p>
    </div>
    <div id="email-verified" class="registration-verified {{ $isVerified ? '' : 'hidden' }}" role="status">
        <x-ui-icon name="check-circle" />
        <div><strong>Email verified</strong><span id="email-verified-address">{{ $maskedEmail }}</span></div>
        <button type="button" id="change-email" class="registration-link">Use a different email</button>
    </div>
    <div class="registration-nav">
        <button type="button" class="registration-action" data-go-step="1"><x-ui-icon name="arrow-left" /> Back</button>
        <button type="button" id="email-continue" class="registration-action registration-action-solid" data-go-step="3" @disabled(! $isVerified)>Continue <x-ui-icon name="arrow-right" /></button>
    </div>
</section>

{{-- STEP 3: Nickname, profile and password --}}
<section id="registrationStep3" class="registration-step {{ $startStep === 3 ? '' : 'hidden' }}" aria-labelledby="step3-heading">
    <h2 id="step3-heading" tabindex="-1" class="registration-step-title">Set up your account</h2>
    <form method="POST" action="{{ route('seeker.onboarding.store') }}" class="registration-fields" novalidate>
        @csrf
        <div class="registration-full registration-signin-card">
            <label for="alias" class="registration-label">Your nickname</label>
            <div class="registration-input-action">
                <input id="alias" name="alias" value="{{ $alias }}" readonly required aria-describedby="nickname-reminder alias-status" class="input-focus registration-alias-input w-full px-4 py-3 rounded-xl border">
                <button id="shuffle-alias" type="button" class="registration-action"><x-ui-icon name="shuffle" /> Shuffle alias</button>
            </div>
            <p id="nickname-reminder" class="nickname-reminder">Remember your nickname: you will sign in as <strong id="signin-address">{{ $alias }}@compass.local</strong></p>
            <p id="alias-status" role="status" class="registration-hint">Shuffle until you find a nickname you like. Write it down somewhere safe.</p>
            @error('alias') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="age" class="registration-label">Age <span class="text-red-500" aria-hidden="true">*</span></label>
            <input type="number" id="age" name="age" required class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white outline-none transition-all" aria-invalid="{{ $errors->has('age') ? 'true' : 'false' }}" @error('age') aria-describedby="age-error" @enderror min="13" max="60" value="{{ old('age') }}" placeholder="13 to 60">
            @error('age') <p id="age-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="gender" class="registration-label">Gender identity <span class="text-red-500" aria-hidden="true">*</span></label>
            <select id="gender" name="gender" required class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white outline-none transition-all" aria-invalid="{{ $errors->has('gender') ? 'true' : 'false' }}" @error('gender') aria-describedby="gender-error" @enderror>
                <option value="">Select your gender</option>
                <option value="male" @selected(old('gender') === 'male')>Male</option>
                <option value="female" @selected(old('gender') === 'female')>Female</option>
                <option value="non-binary" @selected(old('gender') === 'non-binary')>Non binary</option>
                <option value="prefer-not-to-say" @selected(old('gender') === 'prefer-not-to-say')>Prefer not to say</option>
            </select>
            @error('gender') <p id="gender-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="registration-full">
            <label for="preferred_language" class="registration-label">Preferred language <span class="text-red-500" aria-hidden="true">*</span></label>
            <select id="preferred_language" name="preferred_language" required class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white outline-none transition-all" aria-invalid="{{ $errors->has('preferred_language') ? 'true' : 'false' }}" @error('preferred_language') aria-describedby="preferred_language-error" @enderror>
                <option value="English" @selected(old('preferred_language', 'English') === 'English')>English</option>
                <option value="Tagalog" @selected(old('preferred_language', 'English') === 'Tagalog')>Tagalog</option>
                <option value="English/Tagalog" @selected(old('preferred_language', 'English') === 'English/Tagalog')>English/Tagalog</option>
            </select>
            @error('preferred_language') <p id="preferred_language-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password" class="registration-label">Password <span class="text-red-500" aria-hidden="true">*</span></label>
            <input type="password" id="password" name="password" required class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white outline-none transition-all" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="password-help{{ $errors->has('password') ? ' password-error' : '' }}" minlength="8" autocomplete="new-password" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9]).{8,}" placeholder="Create a secure password">
            <ul id="password-help" class="password-checklist" aria-label="Password requirements">
                <li data-rule="length">At least 8 characters</li>
                <li data-rule="case">Uppercase and lowercase letters</li>
                <li data-rule="number">A number</li>
                <li data-rule="symbol">A symbol, like ! or #</li>
            </ul>
            @error('password') <p id="password-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="registration-label">Confirm password <span class="text-red-500" aria-hidden="true">*</span></label>
            <input type="password" id="password_confirmation" name="password_confirmation" required class="input-focus w-full px-4 py-3 rounded-xl border border-gray-200 bg-white outline-none transition-all" aria-invalid="{{ $errors->has('password_confirmation') ? 'true' : 'false' }}" aria-describedby="password-match{{ $errors->has('password_confirmation') ? ' password_confirmation-error' : '' }}" minlength="8" autocomplete="new-password" placeholder="Type it again">
            <p id="password-match" class="password-match" aria-live="polite"></p>
            @error('password_confirmation') <p id="password_confirmation-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="registration-full registration-nav">
            <button type="button" class="registration-action" data-go-step="2"><x-ui-icon name="arrow-left" /> Back</button>
            <button type="submit" id="create-account" class="btn-primary registration-submit rounded-xl text-white font-semibold transition-all"><x-ui-icon name="user-plus" class="mr-2" /> Create account</button>
        </div>
        <p id="create-account-note" class="registration-full registration-hint hidden" role="status">Your email verification expired. Go back to step 2 and verify it again to create your account.</p>
        <input type="hidden" name="agree_privacy" value="1">
        <input type="hidden" name="agree_terms" value="1">
    </form>
</section>
@endsection

@section('footer')
<p class="text-center text-sm text-gray-500">Already have an account? <a href="{{ route('login') }}" class="text-green-600 font-medium hover:underline">Sign in</a></p>
@endsection

@push('scripts')
<script>
(() => {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let verifiedUntil = @json($isVerified ? $verifiedUntil : 0);
    const isVerified = () => verifiedUntil > Date.now() / 1000;

    // ── Steps ──
    const steps = [1, 2, 3].map((n) => document.getElementById('registrationStep' + n));
    function showStep(n) {
        steps.forEach((step, i) => step.classList.toggle('hidden', i !== n - 1));
        document.querySelectorAll('.registration-progress li').forEach((li) => {
            const s = Number(li.dataset.step);
            li.classList.toggle('is-done', s < n);
            if (s === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
        });
        if (n === 3) refreshSubmit();
        window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
        document.getElementById('step' + n + '-heading').focus({ preventScroll: true });
    }
    document.querySelectorAll('[data-go-step]').forEach((b) => b.addEventListener('click', () => showStep(Number(b.dataset.goStep))));

    // ── Step 1: read to the end, then agree ──
    const scrollBox = document.getElementById('agreementScroll');
    const agreeBox = document.getElementById('agree-terms-checkbox');
    const agreeBtn = document.getElementById('agree-continue');
    const agreeHint = document.getElementById('agreement-hint');
    const meter = document.getElementById('agreement-meter-fill');
    const readProgress = () => {
        const max = scrollBox.scrollHeight - scrollBox.clientHeight;
        const done = max <= 24 || scrollBox.scrollTop >= max - 24;
        const pct = done ? 100 : Math.round((scrollBox.scrollTop / max) * 100);
        meter.style.width = pct + '%';
        agreeBox.disabled = !done && !agreeBox.checked;
        agreeHint.textContent = done ? 'You have reached the end. Tick the box below to agree.' : 'Read to the end to continue · ' + pct + '% read';
        if (!done && !agreeBox.checked) agreeBtn.disabled = true;
    };
    scrollBox.addEventListener('scroll', readProgress, { passive: true });
    readProgress();
    agreeBox.addEventListener('change', () => { agreeBtn.disabled = !agreeBox.checked; });
    agreeBtn.addEventListener('click', () => {
        if (!agreeBox.checked) { document.getElementById('agree-error').textContent = 'Please tick the agreement checkbox to continue.'; return; }
        document.getElementById('agree-error').textContent = '';
        showStep(isVerified() ? 3 : 2);
    });

    // ── Step 2: email code ──
    const status = document.getElementById('verification-status');
    const emailStep = document.getElementById('email-step');
    const verifiedCard = document.getElementById('email-verified');
    const continueBtn = document.getElementById('email-continue');
    const mask = (email) => {
        const [local, domain] = email.split('@');
        return local.slice(0, 1) + '•'.repeat(Math.max(2, Math.min(6, local.length - 1))) + '@' + (domain || '');
    };
    function showVerified(address) {
        if (address) document.getElementById('email-verified-address').textContent = address;
        verifiedCard.classList.remove('hidden');
        emailStep.classList.add('hidden');
        continueBtn.disabled = false;
    }
    if (isVerified()) emailStep.classList.add('hidden');
    document.getElementById('change-email').addEventListener('click', () => {
        verifiedCard.classList.add('hidden');
        emailStep.classList.remove('hidden');
        document.getElementById('verification-email').focus();
    });

    async function post(url, data, button, output) {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {
                method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                body: JSON.stringify(data)
            });
            const result = response.headers.get('content-type')?.includes('application/json')
                ? await response.json() : {message: 'Your session may have expired. Refresh the page and try again.'};
            if (result.retry_after) startCooldown(result.retry_after);
            if (response.status === 419) throw new Error('Your session expired or cookies are blocked. Refresh this page before sending again.');
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Please try again.');
            output.textContent = result.message || 'New alias generated.';
            output.classList.remove('is-error');
            if (output.id === 'verification-status') output.classList.toggle('demo-code-visible', result.demo_mode === true);
            return result;
        } catch (error) {
            output.textContent = error.message || 'Unable to connect. Please try again.';
            output.classList.add('is-error');
            output.classList.remove('demo-code-visible');
        } finally { button.disabled = button.id === 'send-code' && Number(button.dataset.cooldownUntil || 0) > Date.now(); button.removeAttribute('aria-busy'); }
    }
    let cooldownTimer;
    function startCooldown(seconds) {
        const button = document.getElementById('send-code');
        const deadline = Date.now() + seconds * 1000;
        button.dataset.cooldownUntil = deadline;
        clearInterval(cooldownTimer);
        const tick = () => {
            const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            button.disabled = remaining > 0;
            button.querySelector('span').textContent = remaining ? `Resend in ${remaining}s` : 'Resend code';
            if (!remaining) clearInterval(cooldownTimer);
        };
        cooldownTimer = setInterval(tick, 1000);
        tick();
    }
    const emailInput = document.getElementById('verification-email');
    const codeInput = document.getElementById('verification-code');
    document.getElementById('send-code').addEventListener('click', async function () {
        if (!emailInput.value || !emailInput.reportValidity()) { emailInput.focus(); return; }
        status.textContent = 'Sending your code...';
        status.classList.remove('is-error');
        const result = await post(@json(route('registration.otp.send', [], false)), {email: emailInput.value.trim()}, this, status);
        if (result) { verifiedUntil = 0; continueBtn.disabled = true; startCooldown(result.retry_after || 60); codeInput.focus(); }
    });
    codeInput.addEventListener('input', () => { codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6); });
    codeInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('verify-code').click(); } });
    document.getElementById('verify-code').addEventListener('click', async function () {
        if (codeInput.value.length !== 6) { status.textContent = 'Enter the 6-digit code from your email.'; status.classList.add('is-error'); codeInput.focus(); return; }
        const result = await post(@json(route('registration.otp.verify', [], false)), {otp: codeInput.value}, this, status);
        if (result) { verifiedUntil = result.verified_until; status.textContent = ''; showVerified(mask(emailInput.value.trim())); continueBtn.focus(); }
    });

    // ── Step 3: nickname, password checklist, submit ──
    const form = document.querySelector('.registration-fields');
    const submit = document.getElementById('create-account');
    const submitLabel = submit.innerHTML;
    function refreshSubmit() {
        const ok = isVerified();
        submit.disabled = !ok;
        document.getElementById('create-account-note').classList.toggle('hidden', ok);
    }
    form.addEventListener('submit', (event) => {
        if (!isVerified()) { event.preventDefault(); refreshSubmit(); return; }
        if (!form.reportValidity()) { event.preventDefault(); return; }
        submit.disabled = true;
        submit.textContent = 'Creating account...';
    });
    window.addEventListener('pageshow', () => { submit.innerHTML = submitLabel; refreshSubmit(); });

    const password = document.getElementById('password');
    const confirmation = document.getElementById('password_confirmation');
    const rules = {
        length: (v) => v.length >= 8,
        case: (v) => /[a-z]/.test(v) && /[A-Z]/.test(v),
        number: (v) => /[0-9]/.test(v),
        symbol: (v) => /[^a-zA-Z0-9]/.test(v),
    };
    const matchNote = document.getElementById('password-match');
    function checkPassword() {
        document.querySelectorAll('.password-checklist li').forEach((li) => {
            const met = rules[li.dataset.rule](password.value);
            li.classList.toggle('is-met', met);
            li.setAttribute('aria-label', li.textContent + (met ? ': done' : ': not yet'));
        });
        if (!confirmation.value) { matchNote.textContent = ''; matchNote.className = 'password-match'; return; }
        const same = confirmation.value === password.value;
        matchNote.textContent = same ? 'Passwords match' : 'Passwords do not match yet';
        matchNote.className = 'password-match ' + (same ? 'is-met' : 'is-error');
    }
    password.addEventListener('input', checkPassword);
    confirmation.addEventListener('input', checkPassword);

    document.getElementById('shuffle-alias').addEventListener('click', async function () {
        const aliasStatus = document.getElementById('alias-status');
        submit.disabled = true;
        const result = await post(@json(route('registration.alias.shuffle', [], false)), {}, this, aliasStatus);
        if (result && typeof result.alias === 'string' && result.alias.length) {
            document.getElementById('alias').value = result.alias;
            document.getElementById('signin-address').textContent = result.alias + '@compass.local';
            aliasStatus.textContent = 'New nickname: ' + result.alias + '. Shuffle again or keep it.';
        } else if (result && !aliasStatus.textContent) {
            aliasStatus.textContent = 'Could not generate a new alias. Please try again.';
        }
        refreshSubmit();
    });
})();
</script>
@endpush
