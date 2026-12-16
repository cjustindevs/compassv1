@extends('layouts.auth')

@section('title', 'COMPASS - Confidentiality agreement')
@section('subtitle', 'Confidentiality agreement')
@section('container-width', 'max-w-2xl')

@push('styles')
<style>
    .sa-backdrop { position: fixed; inset: 0; z-index: 0; background: radial-gradient(circle at 20% 20%, rgba(4,160,82,.18), transparent 55%), radial-gradient(circle at 80% 80%, rgba(2,112,57,.16), transparent 50%), rgba(240,247,243,.82); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); }
    .auth-shell { position: relative; z-index: 1; }
    .sa-reason { margin: 0 0 14px; padding: 10px 14px; border-radius: 10px; background: #EAF8F0; color: #14532D; font-size: 14px; line-height: 1.5; }
    .sa-text { max-height: 52vh; overflow-y: auto; margin: 0 0 16px; padding: 16px 18px; border: 1px solid #E5E7EB; border-radius: 12px; background: #F9FAFB; color: #1F2937; font-size: 14px; line-height: 1.65; overflow-wrap: break-word; }
    .sa-text :is(h1, h2, h3, h4) { margin: 16px 0 6px; line-height: 1.3; color: #163B2D; font-weight: 700; }
    .sa-text h1 { margin-top: 0; font-size: 20px; }
    .sa-text h2 { font-size: 18px; }
    .sa-text h3 { font-size: 15px; }
    .sa-text h4 { font-size: 14px; }
    .sa-text p { margin: 0 0 10px; }
    .sa-text :is(ol, ul) { margin: 0 0 10px; padding-left: 22px; }
    .sa-text ol { list-style: decimal; }
    .sa-form { display: grid; gap: 14px; }
    .sa-check { display: flex; align-items: flex-start; gap: 10px; font-size: 14px; font-weight: 600; color: #1F2937; cursor: pointer; }
    .sa-check input { width: 20px; height: 20px; margin-top: 1px; flex: none; accent-color: #087341; }
    .sa-error { margin: 0; font-size: 13px; font-weight: 500; color: #B91C1C; }
    .sa-notice { margin: 0 0 14px; padding: 10px 14px; border-radius: 10px; background: #FEF3C7; color: #78350F; font-size: 14px; line-height: 1.5; }
    .sa-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .sa-actions > * { flex: 1 1 200px; }
    .sa-decline { padding: 12px 16px; border-radius: 12px; border: 1px solid #FCA5A5; background: #FFF; color: #B91C1C; font-weight: 600; cursor: pointer; }
    .sa-decline:hover { background: #FEF2F2; }
    .sa-confirm { width: min(440px, calc(100vw - 24px)); border: 0; border-radius: 16px; padding: 0; box-shadow: 0 24px 80px rgba(0,0,0,.28); }
    .sa-confirm::backdrop { background: rgba(15,35,25,.5); }
    .sa-confirm > div { padding: 20px 22px; }
    .sa-confirm h2 { margin: 0 0 8px; font-size: 18px; font-weight: 700; color: #163B2D; }
    .sa-confirm p { margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #374151; }
    @media (max-width: 480px) { .sa-text { max-height: 46vh; padding: 14px; } }
</style>
@endpush

@section('backdrop')<div class="sa-backdrop" aria-hidden="true"></div>@endsection

@section('content')
    <h1 class="auth-title">Confidentiality agreement</h1>
    <p class="sa-reason" role="status">{{ $reason }}</p>

    @if(session('info'))<p class="sa-notice" role="status">{{ session('info') }}</p>@endif
    @error('decision')<p class="sa-notice" role="alert">{{ $message }}</p>@enderror

    <div class="sa-text" tabindex="0" role="region" aria-label="Agreement text">{{ $html }}</div>

    <form method="POST" action="{{ route('staff-agreement.accept') }}" class="sa-form" id="saAcceptForm">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        <label class="sa-check" for="saAgree">
            <input id="saAgree" type="checkbox" name="agree" value="1" required @error('agree') aria-invalid="true" aria-describedby="saAgreeError" @enderror>
            <span>I have read and agree to this agreement.</span>
        </label>
        @error('agree')<p class="sa-error" id="saAgreeError" role="alert">{{ $message }}</p>@enderror
        <div class="sa-actions">
            <button type="button" class="sa-decline" id="saDeclineOpen">I do not agree</button>
            <button type="submit" class="btn-primary py-3 rounded-xl text-white font-semibold">Accept and continue</button>
        </div>
    </form>

    <dialog class="sa-confirm" id="saDeclineDialog" aria-labelledby="saDeclineTitle">
        <div>
            <h2 id="saDeclineTitle">Not agree to the confidentiality agreement?</h2>
            <p>You will be signed out and cannot use COMPASS staff features until you accept it. Your account stays active, an Administrator is told, and you are asked again the next time you sign in.</p>
            <form method="POST" action="{{ route('staff-agreement.decline') }}" class="sa-actions">
                @csrf
                <input type="hidden" name="version" value="{{ $version }}">
                <button type="button" class="btn-secondary py-3 rounded-xl font-semibold" id="saDeclineCancel">Go back</button>
                <button type="submit" class="sa-decline">Yes, sign me out</button>
            </form>
        </div>
    </dialog>
@endsection

@section('footer')
    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <button type="submit" class="text-sm text-green-700 font-medium underline underline-offset-2" style="background:none;border:0;cursor:pointer">Sign out without deciding</button>
    </form>
@endsection

@push('scripts')
<script>
(() => {
    const dialog = document.getElementById('saDeclineDialog');
    document.getElementById('saDeclineOpen').addEventListener('click', () => dialog.showModal());
    document.getElementById('saDeclineCancel').addEventListener('click', () => dialog.close());
})();
</script>
@endpush
