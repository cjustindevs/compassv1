@extends('layouts.auth')

@section('title', 'COMPASS - Confidentiality agreement')
@section('subtitle', 'Confidentiality agreement')

@push('styles')
<style>
    .sa-text { max-height: 50vh; overflow-y: auto; margin: 0 0 16px; padding: 14px 16px; border: 1px solid #E5E7EB; border-radius: 12px; background: #F9FAFB; color: #1F2937; font-size: 14px; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
    .sa-form { display: grid; gap: 14px; }
    .sa-check { display: flex; align-items: flex-start; gap: 10px; font-size: 14px; font-weight: 600; color: #1F2937; cursor: pointer; }
    .sa-check input { width: 20px; height: 20px; margin-top: 1px; flex: none; accent-color: #087341; }
    .sa-error { margin: 0; font-size: 13px; font-weight: 500; color: #B91C1C; }
    .sa-notice { margin: 0 0 14px; padding: 10px 14px; border-radius: 10px; background: #FEF3C7; color: #78350F; font-size: 14px; line-height: 1.5; }
</style>
@endpush

@section('content')
    <h1 class="auth-title">Confidentiality agreement</h1>
    <p class="auth-intro">Before you continue, read and accept the agreement every COMPASS staff member follows. You accept it once; if it changes, you will be asked again.</p>

    @if(session('info'))<p class="sa-notice" role="status">{{ session('info') }}</p>@endif

    <div class="sa-text" tabindex="0" role="region" aria-label="Agreement text">{{ $text }}</div>

    <form method="POST" action="{{ route('staff-agreement.accept') }}" class="sa-form">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        <label class="sa-check" for="saAgree">
            <input id="saAgree" type="checkbox" name="agree" value="1" required @error('agree') aria-invalid="true" aria-describedby="saAgreeError" @enderror>
            <span>I have read and agree to this agreement.</span>
        </label>
        @error('agree')<p class="sa-error" id="saAgreeError" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold">Accept and continue</button>
    </form>
@endsection

@section('footer')
    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <button type="submit" class="text-sm text-green-700 font-medium underline underline-offset-2" style="background:none;border:0;cursor:pointer">Sign out</button>
    </form>
@endsection
