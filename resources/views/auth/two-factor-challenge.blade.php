@extends('layouts.auth')

@section('title', 'COMPASS - Two-factor sign-in')
@section('subtitle', 'Two-factor sign-in')

@push('styles')
<style>
    .tf-form { display: grid; gap: 14px; }
    .tf-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1F2937; }
    .tf-field input { width: 100%; min-height: 48px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font: inherit; font-size: 20px; font-weight: 600; letter-spacing: 6px; text-align: center; background: #fff; }
    .tf-field input[name="recovery_code"] { letter-spacing: 2px; font-size: 18px; text-transform: uppercase; }
    .tf-error { margin: 0; font-size: 13px; font-weight: 500; color: #B91C1C; }
    .tf-switch { justify-self: center; border: 0; background: none; color: #087341; font: inherit; font-size: 14px; font-weight: 600; text-decoration: underline; cursor: pointer; }
    .tf-note { margin: 0; font-size: 13px; color: #6B7280; text-align: center; }
    .tf-form[data-mode="code"] [data-recovery], .tf-form[data-mode="recovery"] [data-app-code] { display: none; }
</style>
@endpush

@section('content')
    @php($recovery = $errors->has('recovery_code'))
    <h1 class="auth-title">Enter your code</h1>
    <p class="auth-intro">Open your authenticator app and type the 6-digit code for COMPASS.</p>

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="tf-form" data-mode="{{ $recovery ? 'recovery' : 'code' }}" data-tf-form>
        @csrf
        <label class="tf-field" for="tfCode" data-app-code>6-digit code
            <input id="tfCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" @unless($recovery) autofocus @endunless>
        </label>
        @error('code')<p class="tf-error" role="alert">{{ $message }}</p>@enderror

        <label class="tf-field" for="tfRecovery" data-recovery>Recovery code
            <input id="tfRecovery" name="recovery_code" autocomplete="off" maxlength="20" placeholder="XXXX-XXXX" @if($recovery) autofocus @endif>
        </label>
        @error('recovery_code')<p class="tf-error" role="alert">{{ $message }}</p>@enderror

        <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold">Continue</button>
        <button type="button" class="tf-switch" data-tf-switch>{{ $recovery ? 'Use the code from my app' : 'Lost your phone? Use a recovery code' }}</button>
        <p class="tf-note">The code changes every 30 seconds. This step keeps your account safe even if someone learns your password.</p>
    </form>
@endsection

@section('footer')
    <p class="text-center text-sm text-gray-500"><a href="{{ route('login') }}" class="text-green-700 font-medium underline underline-offset-2">Back to sign in</a></p>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-tf-form]');
    const toggle = form?.querySelector('[data-tf-switch]');
    toggle?.addEventListener('click', () => {
        const recovery = form.dataset.mode !== 'recovery';
        form.dataset.mode = recovery ? 'recovery' : 'code';
        toggle.textContent = recovery ? 'Use the code from my app' : 'Lost your phone? Use a recovery code';
        form.querySelector(recovery ? '#tfRecovery' : '#tfCode').focus();
        form.querySelector(recovery ? '#tfCode' : '#tfRecovery').value = '';
    });
})();
</script>
@endpush
