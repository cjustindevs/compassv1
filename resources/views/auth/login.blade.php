@extends('layouts.auth')

@section('title', 'COMPASS - Login')
@section('body-class', 'auth-login')

{{-- Login redesign (QA Dec 12): centered "Welcome back" card over soft green line art. Sign-in itself is unchanged. --}}
@push('styles')
<style>
    .compass-ui body.auth-login { position: relative; overflow-x: hidden; background: #f6faf7; }
    .compass-ui body.auth-login .auth-shell { position: relative; z-index: 1; max-width: 460px; }
    .auth-login-art { position: fixed; inset: 0; z-index: 0; pointer-events: none; display: flex; align-items: center; }
    .auth-login-art svg { width: 100%; height: auto; max-height: 100%; }
    .compass-ui body.auth-login .auth-brand { margin-bottom: 22px; }
    .compass-ui body.auth-login .auth-card { border: 1px solid #e3ece6; border-radius: 20px; background: #fff; box-shadow: 0 18px 44px rgb(22 59 45 / 10%); }
    .compass-ui body.auth-login .auth-content { padding: 30px 36px 8px; }
    .compass-ui body.auth-login .auth-title { position: relative; width: fit-content; margin: 0 auto 6px; padding-bottom: 10px; color: #0e5b37; font-size: 32px; font-weight: 800; line-height: 1.15; letter-spacing: -.02em; text-align: center; }
    .auth-title-swoosh { position: absolute; left: 4%; bottom: 0; width: 70%; height: 10px; color: #9fd1b3; }
    .auth-title-spark { position: absolute; top: -8px; right: -26px; width: 22px; height: 22px; color: #0e5b37; }
    .compass-ui body.auth-login .auth-intro { margin: 0 0 22px; color: #475569; text-align: center; }
    .auth-login-field { margin-bottom: 16px; }
    .auth-login-field label { display: flex; align-items: center; gap: 8px; margin-bottom: 7px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .auth-login-field label svg, .auth-login-field label .compass-icon { width: 18px; height: 18px; color: #0e7a45; flex: none; }
    .compass-ui body.auth-login .auth-login-field input { width: 100%; min-height: 48px; padding: 12px 16px; border: 1px solid #dbe3de; border-radius: 12px; background: #fff; font-size: 15px; color: #163b2d; }
    .compass-ui body.auth-login .auth-login-field input::placeholder { color: #8a968f; }
    .compass-ui body.auth-login .auth-login-field input:focus { border-color: #0e7a45; outline: 2px solid rgb(14 122 69 / 25%); outline-offset: 1px; }
    .auth-login-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 4px 0 20px; font-size: 14px; }
    .auth-login-row label { display: inline-flex; align-items: center; gap: 10px; color: #1f2937; font-weight: 500; cursor: pointer; }
    .auth-login-row input[type="checkbox"] { width: 18px; height: 18px; border-radius: 5px; accent-color: #0e7a45; }
    .auth-login-row a { color: #0e7a45; font-weight: 600; text-decoration: none; }
    .auth-login-row a:hover, .auth-login-row a:focus-visible { text-decoration: underline; }
    .auth-login-links { display: inline-flex; flex-wrap: wrap; gap: 4px 16px; }
    .compass-ui body.auth-login .auth-login-submit { display: inline-flex; align-items: center; justify-content: center; gap: 10px; width: 100%; min-height: 50px; border: 0; border-radius: 999px; background: #138a4c; color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; transition: background .15s; }
    .compass-ui body.auth-login .auth-login-submit:hover { background: #0e6f3d; }
    .compass-ui body.auth-login .auth-login-submit:focus-visible { outline: 3px solid #0e5b37; outline-offset: 3px; }
    .auth-login-submit svg { width: 20px; height: 20px; }
    .compass-ui body.auth-login .auth-footer { margin: 18px 36px 0; padding: 18px 0 22px; border-top: 1px solid #e3ece6; border-radius: 0; background: transparent; text-align: center; }
    .compass-ui body.auth-login .auth-footer p { margin: 0; font-size: 15px; color: #1f2937; }
    .compass-ui body.auth-login .auth-footer a { color: #0e5b37; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
    .compass-ui body.auth-login .auth-footer small { display: block; margin-top: 10px; font-size: 13px; color: #5f6b66; }
    .compass-ui body.auth-login .auth-supporting-text { display: none; }
    @media (max-width: 520px) {
        .compass-ui body.auth-login .auth-content { padding: 26px 22px 6px; }
        .compass-ui body.auth-login .auth-footer { margin: 16px 22px 0; }
        .compass-ui body.auth-login .auth-title { font-size: 28px; }
        .auth-login-art { display: none; }
    }
    @media (prefers-reduced-motion: no-preference) {
        .auth-login-art path { stroke-dasharray: 2400; stroke-dashoffset: 2400; animation: auth-line-draw 2.4s ease-out forwards; }
    }
    @keyframes auth-line-draw { to { stroke-dashoffset: 0; } }
</style>
@endpush

@section('backdrop')
    <div class="auth-login-art" aria-hidden="true">
        <svg viewBox="0 0 1440 520" fill="none" preserveAspectRatio="xMidYMid slice">
            <path d="M-20 300 C 140 220, 300 230, 420 300 S 560 360, 600 330" stroke="#8cc5a3" stroke-width="2.5" stroke-linecap="round" opacity=".75"/>
            <path d="M-20 360 C 160 300, 320 320, 440 370 S 580 410, 600 390" stroke="#c4e2d0" stroke-width="2" stroke-linecap="round" opacity=".8"/>
            <path d="M840 330 C 940 380, 1060 390, 1150 330 C 1230 270, 1240 160, 1190 150 C 1140 140, 1120 240, 1180 300 C 1250 370, 1360 320, 1460 260" stroke="#7dbb97" stroke-width="2.5" stroke-linecap="round" opacity=".8"/>
            <path d="M840 380 C 960 430, 1120 440, 1250 400 S 1400 330, 1460 320" stroke="#c4e2d0" stroke-width="2" stroke-linecap="round" opacity=".8"/>
        </svg>
    </div>
@endsection

@section('content')
                <h1 class="auth-title">Welcome back
                    <svg class="auth-title-swoosh" viewBox="0 0 200 10" preserveAspectRatio="none" aria-hidden="true"><path d="M2 8 C 60 1, 140 1, 198 6" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round"/></svg>
                    <svg class="auth-title-spark" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 10 L4 3 M11 12 L17 5 M13 18 L21 17" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round"/></svg>
                </h1>
                <p class="auth-intro">Staff: sign in with your work email. Seekers: sign in with your nickname.</p>

                @if (session('status'))
                    <div role="status" class="mb-4 p-3 bg-green-50 border border-green-200 rounded-xl text-green-800 text-sm">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div id="login-error" role="alert" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-red-600 text-sm">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}">
                    @csrf

                    <div class="auth-login-field">
                        <label for="login-email">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6 8.5-6"/></svg>
                            Email or nickname
                        </label>
                        <input id="login-email" type="text" name="email" value="{{ old('email') }}"
                               placeholder="Nickname@compass.local" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus
                               aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @if($errors->any()) aria-describedby="login-error" @endif>
                    </div>

                    <div class="auth-login-field">
                        <label for="login-password"><x-ui-icon name="lock" /> Password</label>
                        <input id="login-password" type="password" name="password"
                               placeholder="Enter your password" autocomplete="current-password" required>
                    </div>

                    <div class="auth-login-row">
                        <label>
                            <input type="checkbox" name="remember">
                            Remember me
                        </label>
                        <span class="auth-login-links"><a href="{{ route('nickname.request') }}">Forgot your nickname?</a> <a href="{{ route('password.request') }}">Forgot password?</a></span>
                    </div>

                    <button type="submit" class="auth-login-submit">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg>
                        Sign In
                    </button>
                </form>
@endsection

@section('footer')
                <p>
                    Don't have an account?
                    <a href="{{ route('register') }}">Get Started</a>
                </p>
                <small>Pseudonymous accounts. Supervised peer support.</small>
@endsection
