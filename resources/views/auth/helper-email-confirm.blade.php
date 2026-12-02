@extends('layouts.auth')

@section('title', 'COMPASS - Confirm your email')
@section('subtitle', 'Confirm your email')

@push('styles')
<style>
    .ec-form { display: grid; gap: 14px; }
    .ec-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1F2937; }
    .ec-field input { width: 100%; min-height: 48px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font: inherit; font-size: 20px; font-weight: 600; letter-spacing: 6px; text-align: center; background: #fff; }
    .ec-msg { margin: 0; padding: 10px 12px; border-radius: 12px; font-size: 14px; background: #F0F8F2; color: #087341; }
    .ec-msg[data-tone="error"] { background: #FEF2F2; color: #B91C1C; }
    .ec-error { margin: 0; font-size: 13px; font-weight: 500; color: #B91C1C; }
    .ec-resend { justify-self: center; border: 0; background: none; color: #087341; font: inherit; font-size: 14px; font-weight: 600; text-decoration: underline; cursor: pointer; }
    .ec-note { margin: 0; font-size: 13px; color: #6B7280; text-align: center; }
</style>
@endpush

@section('content')
    <h1 class="auth-title">Confirm your email</h1>
    <p class="auth-intro">Before you start as a Helper, confirm that <strong>{{ $email }}</strong> is your email. We send a 6-digit code to it.</p>

    @if (session('email_code_status'))
        <p class="ec-msg" role="status" data-tone="{{ session('email_code_tone', 'ok') }}">{{ session('email_code_status') }}</p>
    @endif

    <form method="POST" action="{{ route('helper.email-confirm.store') }}" class="ec-form">
        @csrf
        <label class="ec-field" for="ecCode">6-digit code
            <input id="ecCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" required autofocus>
        </label>
        @error('code')<p class="ec-error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold">Confirm email</button>
    </form>
    <form method="POST" action="{{ route('helper.email-confirm.send') }}" class="ec-form" style="margin-top:10px">
        @csrf
        <button type="submit" class="ec-resend">Send a new code</button>
    </form>
    <p class="ec-note" style="margin-top:8px">Wrong email address? Ask your Adviser to correct it.</p>
@endsection

@section('footer')
    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <button type="submit" class="text-sm text-green-700 font-medium underline underline-offset-2" style="background:none;border:0;cursor:pointer">Sign out</button>
    </form>
@endsection
