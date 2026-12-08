<x-admin.layout
    title="Two-factor sign-in"
    page-title="Settings"
    page-subtitle="Two-factor sign-in"
    active-nav="settings"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    <style>
        .tf-page { display: grid; gap: 20px; max-width: 760px; margin-inline: auto; }
        .tf-card { display: grid; gap: 14px; padding: 22px; border: 1px solid var(--admin-border, #e3e8e4); border-radius: 16px; background: var(--admin-surface, #fff); }
        .tf-card h2 { margin: 0; font-size: 18px; }
        .tf-card p { margin: 0; font-size: 14px; color: var(--admin-muted, #64748b); line-height: 1.55; }
        .tf-status { display: inline-flex; align-items: center; gap: 8px; width: fit-content; padding: 4px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; }
        .tf-status--on { background: #e3f4e8; color: #087341; } .tf-status--off { background: #fff6e0; color: #8a5a00; }
        .tf-steps { margin: 0; padding-left: 20px; display: grid; gap: 8px; font-size: 14px; color: var(--admin-text, #1f2937); }
        .tf-setup { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 20px; align-items: center; }
        .tf-qr { width: 192px; height: 192px; padding: 8px; border-radius: 12px; background: #fff; border: 1px solid var(--admin-border, #e3e8e4); }
        .tf-qr svg { display: block; width: 100%; height: 100%; }
        .tf-key { font-family: ui-monospace, Consolas, monospace; font-size: 15px; letter-spacing: 1px; word-break: break-all; padding: 8px 10px; border-radius: 10px; background: var(--admin-bg, #f4f7f5); color: var(--admin-text, #1f2937); }
        .tf-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
        .tf-form label { display: grid; gap: 6px; font-size: 14px; font-weight: 600; }
        .tf-form input { min-height: 44px; padding: 8px 12px; border: 1px solid var(--admin-border, #e3e8e4); border-radius: 10px; font: inherit; font-size: 16px; background: var(--admin-surface, #fff); color: inherit; }
        .tf-form input[name="code"] { width: 150px; letter-spacing: 4px; text-align: center; font-weight: 700; }
        .tf-codes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin: 0; padding: 14px; list-style: none; border-radius: 12px; background: var(--admin-bg, #f4f7f5); font-family: ui-monospace, Consolas, monospace; font-size: 16px; font-weight: 700; letter-spacing: 1px; }
        .tf-error { margin: 0; font-size: 13px; font-weight: 600; color: #b42318; }
        .tf-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        @media (max-width: 600px) { .tf-setup { grid-template-columns: 1fr; justify-items: start; } .tf-codes { grid-template-columns: 1fr; } }
    </style>

    <section class="tf-page">
        <nav class="admin-breadcrumb" aria-label="Breadcrumb">
            <span>COMPASS</span><span aria-hidden="true">/</span><a href="{{ route('admin.settings') }}">Settings</a><span aria-hidden="true">/</span><strong>Two-factor sign-in</strong>
        </nav>

        @if ($message || session('success'))<div class="admin-flash admin-flash-success" role="status">{{ $message ?? session('success') }}</div>@endif
        @if (session('two_factor_notice'))<div class="admin-flash" role="status">{{ session('two_factor_notice') }}</div>@endif
        @error('disable')<div class="admin-flash" role="alert">{{ $message }}</div>@enderror

        <div class="tf-card">
            <span class="tf-status {{ $enabled ? 'tf-status--on' : 'tf-status--off' }}">{{ $enabled ? 'On' : 'Not set up' }}</span>
            <h2>Two-factor sign-in</h2>
            <p>After your password, COMPASS asks for a 6-digit code from an authenticator app on your phone, so a stolen password alone cannot open the Administrator side. It is free: use Google Authenticator, Microsoft Authenticator or Authy. The codes are made on your phone, with no text messages.</p>
            @if ($required && ! $enabled)<p><strong>Required for Administrator accounts.</strong> Set it up to continue using the Admin pages.</p>@endif
        </div>

        @if ($newCodes)
            <div class="tf-card" data-tf-codes>
                <h2>Your recovery codes</h2>
                <p>If you lose your phone, sign in with one of these instead of a 6-digit code. <strong>Each works once.</strong> Save them somewhere safe now (a password manager, or printed and kept private). They will not be shown again.</p>
                <ul class="tf-codes">@foreach ($newCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
                <div class="tf-actions">
                    <button type="button" class="admin-button admin-button-secondary" data-tf-copy="{{ implode("\n", $newCodes) }}">Copy codes</button>
                    <button type="button" class="admin-button admin-button-secondary" onclick="window.print()">Print</button>
                </div>
            </div>
        @endif

        @if (! $enabled && $setup)
            <div class="tf-card">
                <h2>Set it up (about 1 minute)</h2>
                <ol class="tf-steps">
                    <li>Install an authenticator app on your phone if you do not have one.</li>
                    <li>In the app, choose <strong>Add account</strong> and scan this QR code.</li>
                    <li>Type the 6-digit code the app shows for COMPASS below.</li>
                </ol>
                <div class="tf-setup">
                    <div class="tf-qr" role="img" aria-label="QR code to add COMPASS to your authenticator app">{!! $setup['qr'] !!}</div>
                    <div style="display:grid;gap:8px">
                        <p>Can't scan? Enter this key in the app instead (time-based):</p>
                        <code class="tf-key">{{ $setup['key'] }}</code>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="tf-form" data-single-submit>
                    @csrf
                    <label for="tfConfirmCode">6-digit code<input id="tfConfirmCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
                    <button type="submit" class="admin-button admin-button-primary">Turn on two-factor</button>
                </form>
                @error('code')<p class="tf-error" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif

        @if ($enabled)
            <div class="tf-card">
                <h2>Recovery codes</h2>
                <p>You have <strong>{{ $codesLeft }}</strong> unused recovery {{ \Illuminate\Support\Str::plural('code', $codesLeft) }}. Making new ones replaces all old codes.</p>
                <form method="POST" action="{{ route('admin.two-factor.recovery-codes') }}" class="tf-form" data-single-submit>
                    @csrf
                    <label for="tfRegenCode">Code from your app<input id="tfRegenCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
                    <button type="submit" class="admin-button admin-button-secondary">Make new recovery codes</button>
                </form>
                @error('code')<p class="tf-error" role="alert">{{ $message }}</p>@enderror
            </div>

            @unless ($required)
                <div class="tf-card">
                    <h2>Turn off two-factor</h2>
                    <p>Your account will be protected by your password only.</p>
                    <form method="POST" action="{{ route('admin.two-factor.disable') }}" class="tf-form" data-single-submit>
                        @csrf
                        @method('DELETE')
                        <label for="tfPassword">Password<input id="tfPassword" type="password" name="password" autocomplete="current-password" required></label>
                        <label for="tfDisableCode">Code from your app<input id="tfDisableCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
                        <button type="submit" class="admin-button admin-button-danger-outline">Turn off</button>
                    </form>
                    @error('password')<p class="tf-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endunless
        @endif
    </section>

    <script>
        document.querySelector('[data-tf-copy]')?.addEventListener('click', async (event) => {
            try { await navigator.clipboard.writeText(event.currentTarget.dataset.tfCopy); event.currentTarget.textContent = 'Copied'; }
            catch { event.currentTarget.textContent = 'Select the codes to copy'; }
        });
    </script>
</x-admin.layout>
