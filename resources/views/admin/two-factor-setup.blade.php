{{--
    Required two-factor setup for Administrators, shown on its own like the sign-in pages: no Admin
    sidebar or search, because no other Admin page opens until two-factor is on. Right after it is
    turned on, the same page shows the recovery codes and a button to continue to the dashboard.
--}}
@extends('layouts.auth')

@section('title', 'Set up two-factor sign-in | COMPASS')
@section('container-width', 'max-w-lg')

@push('styles')
<style>
    .tf-steps { margin: 0 0 20px; padding-left: 20px; list-style: decimal; display: grid; gap: 8px; font-size: 14px; color: #1F2937; line-height: 1.5; }
    .tf-qr { width: 200px; height: 200px; margin: 0 auto; padding: 8px; border-radius: 12px; background: #fff; border: 1px solid #E5E7EB; }
    .tf-qr svg { display: block; width: 100%; height: 100%; }
    .tf-key-block { display: grid; gap: 6px; margin: 16px 0 22px; text-align: center; }
    .tf-key-block p { margin: 0; font-size: 13px; color: #6B7280; }
    .tf-key { display: block; font-family: ui-monospace, Consolas, monospace; font-size: 15px; letter-spacing: 1px; word-break: break-all; padding: 8px 10px; border-radius: 10px; background: #F4F7F5; color: #1F2937; }
    .tf-form { display: grid; gap: 12px; }
    .tf-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1F2937; }
    .tf-field input { width: 100%; min-height: 48px; padding: 10px 14px; border: 1px solid #E5E7EB; border-radius: 12px; font: inherit; font-size: 20px; font-weight: 600; letter-spacing: 6px; text-align: center; background: #fff; }
    .tf-error { margin: 0; font-size: 13px; font-weight: 500; color: #B91C1C; }
    .tf-flash { margin: 0 0 16px; padding: 10px 12px; border-radius: 10px; background: #E3F4E8; color: #08502F; font-size: 14px; }
    .tf-codes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin: 0 0 14px; padding: 14px; list-style: none; border-radius: 12px; background: #F4F7F5; font-family: ui-monospace, Consolas, monospace; font-size: 16px; font-weight: 700; letter-spacing: 1px; text-align: center; }
    .tf-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
    .tf-actions button { flex: 1; min-height: 40px; border: 1px solid #D1D5DB; border-radius: 10px; background: #fff; font: inherit; font-size: 14px; font-weight: 600; color: #1F2937; cursor: pointer; }
    .tf-continue { display: block; text-align: center; text-decoration: none; }
    .tf-signout { display: flex; justify-content: center; align-items: center; gap: 6px; margin: 0; font-size: 14px; color: #6B7280; }
    .tf-signout button { border: 0; background: none; padding: 0; font: inherit; font-weight: 600; color: #087341; text-decoration: underline; cursor: pointer; }
    @media (max-width: 420px) { .tf-codes { grid-template-columns: 1fr; } }
    @media print { .auth-footer, .tf-actions, .tf-continue, .auth-supporting-text { display: none !important; } }
</style>
@endpush

@section('content')
    @if ($newCodes)
        <h1 class="auth-title">Save your recovery codes</h1>
        <p class="tf-flash" role="status">{{ $message }}</p>
        <p class="auth-intro">If you lose your phone, sign in with one of these instead of a 6-digit code. <strong>Each works once.</strong> Keep them somewhere safe, such as a password manager or a printed copy kept private. They will not be shown again.</p>
        <ul class="tf-codes" data-tf-codes>@foreach ($newCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
        <div class="tf-actions">
            <button type="button" data-tf-copy="{{ implode("\n", $newCodes) }}">Copy codes</button>
            <button type="button" onclick="window.print()">Print</button>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn-primary tf-continue w-full py-3 rounded-xl text-white font-semibold">I saved them, continue to the dashboard</a>
    @else
        <h1 class="auth-title">Set up two-factor sign-in</h1>
        <p class="auth-intro">Administrator accounts need a 6-digit code from an authenticator app after the password, so a stolen password alone cannot open the Admin pages. Use a free app such as Google Authenticator, Microsoft Authenticator or Authy. It takes about a minute.</p>
        <ol class="tf-steps">
            <li>Install an authenticator app on your phone if you do not have one.</li>
            <li>In the app, choose <strong>Add account</strong> and scan this QR code.</li>
            <li>Type the 6-digit code the app shows for COMPASS below.</li>
        </ol>
        <div class="tf-qr" role="img" aria-label="QR code to add COMPASS to your authenticator app">{!! $setup['qr'] !!}</div>
        <div class="tf-key-block">
            <p>Can't scan? Enter this key in the app instead (time-based):</p>
            <code class="tf-key">{{ $setup['key'] }}</code>
        </div>
        <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="tf-form" data-single-submit>
            @csrf
            <label class="tf-field" for="tfConfirmCode">6-digit code
                <input id="tfConfirmCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required autofocus>
            </label>
            @error('code')<p class="tf-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary w-full py-3 rounded-xl text-white font-semibold">Turn on two-factor</button>
        </form>
    @endif
@endsection

@section('footer')
    <form method="POST" action="{{ route('logout') }}" class="tf-signout">
        @csrf
        <span>Signed in as {{ $admin->email }}.</span><button type="submit">Sign out</button>
    </form>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-tf-copy]')?.addEventListener('click', async (event) => {
        try { await navigator.clipboard.writeText(event.currentTarget.dataset.tfCopy); event.currentTarget.textContent = 'Copied'; }
        catch { event.currentTarget.textContent = 'Select the codes to copy'; }
    });
</script>
@endpush
