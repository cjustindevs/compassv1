<x-admin.layout
    title="Identity Vault"
    page-title="Identity Vault"
    page-subtitle="Protected Seeker identity storage"
    active-nav="identity-vault"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    @php
        $available = $summary['available'];
        $pht = fn ($time) => $time->timezone('Asia/Manila')->format('M j, Y g:i A').' PHT';
        $cards = $available ? [
            ['label' => 'Records stored', 'value' => number_format($summary['stored']), 'raw' => $summary['stored'], 'icon' => 'lock', 'detail' => 'Kept '.$summary['retentionDays'].' days, then erased'],
            ['label' => 'Released to a Professional', 'value' => number_format($summary['released']), 'raw' => $summary['released'], 'icon' => 'user-check', 'detail' => 'With the Seeker\'s consent'],
            ['label' => 'Erase within 30 days', 'value' => number_format($summary['expiringSoon']), 'raw' => $summary['expiringSoon'], 'icon' => 'clock', 'detail' => 'Retention date is near'],
            ['label' => 'Blocked attempts', 'value' => number_format($summary['blocked30']), 'raw' => $summary['blocked30'], 'icon' => 'shield', 'detail' => 'Denied or failed, last 30 days', 'attention' => true],
        ] : [];
    @endphp

    <section class="vault-page">
        <nav class="admin-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('admin.dashboard') }}">COMPASS</a>
            <span aria-hidden="true">/</span>
            <span>Admin</span>
            <span aria-hidden="true">/</span>
            <strong aria-current="page">Identity Vault</strong>
        </nav>

        <header class="page-heading vault-heading">
            <div>
                <h1>Identity Vault</h1>
                <p>Seekers' real names and contact details, encrypted and kept apart from the rest of COMPASS. You can check and maintain the vault, but you cannot open what is inside.</p>
            </div>
            @if ($available)
                <div class="vault-actions">
                    <form method="POST" action="{{ route('admin.identity-vault.verify') }}">
                        @csrf
                        <button class="admin-button admin-button-secondary" type="submit"><x-admin.icon name="check-circle" :size="17" /> Run storage check</button>
                    </form>
                    <form method="POST" action="{{ route('admin.identity-vault.purge') }}" data-vault-erase
                        data-confirm="Erase every record past its {{ $summary['retentionDays'] }}-day retention date now? Erased details cannot be recovered. This also runs on its own every day.">
                        @csrf
                        <button class="admin-button admin-button-danger-outline" type="submit"><x-admin.icon name="trash" :size="17" /> Erase expired records</button>
                    </form>
                </div>
            @endif
        </header>

        @if (session('vault_status'))
            <div class="admin-flash admin-flash-success" role="status">{{ session('vault_status') }}</div>
        @endif
        @if (session('vault_error'))
            <div class="admin-flash admin-flash-error" role="alert">{{ session('vault_error') }}</div>
        @endif

        <section class="settings-card vault-status" aria-labelledby="vault-status-title">
            <header>
                <h2 id="vault-status-title">Status</h2>
            </header>
            <dl class="vault-facts">
                <div>
                    <dt>Connection</dt>
                    <dd><span class="vault-state {{ $available ? 'is-ok' : 'is-bad' }}">{{ $available ? 'Connected' : 'Not connected' }}</span></dd>
                </div>
                <div>
                    <dt>Encryption key</dt>
                    <dd><span class="vault-state {{ $summary['keySet'] ? 'is-ok' : 'is-bad' }}">{{ $summary['keySet'] ? 'Set (AES-256)' : 'Missing' }}</span></dd>
                </div>
                <div>
                    <dt>Database</dt>
                    <dd><span class="vault-state {{ $summary['separateDatabase'] ? 'is-ok' : 'is-warn' }}">{{ $summary['separateDatabase'] ? 'Separate from the main database' : 'Shares the main database' }}</span></dd>
                </div>
                @if ($available)
                    <div>
                        <dt>Last storage check</dt>
                        <dd>
                            @if ($summary['lastCheck'])
                                <span class="vault-state {{ $summary['lastCheck']['ok'] ? 'is-ok' : 'is-bad' }}">{{ $summary['lastCheck']['ok'] ? 'Passed' : 'Failed' }}</span>
                                <small>{{ $pht($summary['lastCheck']['at']) }}</small>
                            @else
                                Not run yet
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Last erase</dt>
                        <dd>
                            {{ $summary['lastErase'] ? $pht($summary['lastErase']) : 'Nothing erased yet' }}
                            <small>{{ $summary['erased'] }} erased in total{{ $summary['awaitingErase'] ? ', '.$summary['awaitingErase'].' waiting for today\'s run' : '' }}</small>
                        </dd>
                    </div>
                    <div>
                        <dt>Emergency access</dt>
                        <dd>{{ $summary['emergency'] === 0 ? 'Never used' : 'Used for '.$summary['emergency'].' '.($summary['emergency'] === 1 ? 'record' : 'records') }}</dd>
                    </div>
                @endif
            </dl>
            @unless ($available)
                <p class="vault-unavailable" role="alert">
                    COMPASS cannot reach the Identity Vault, so Seekers cannot share identity details for a referral. Set the DB_IDENTITY_* database settings and IDENTITY_VAULT_ENCRYPTION_KEY on Render, then run <code>php artisan identity-vault:install</code>.
                </p>
            @endunless
        </section>

        @if ($available)
            <div class="vault-cards"><x-performance-cards :cards="$cards" /></div>

            <section class="directory-card vault-history" aria-labelledby="vault-history-title">
                <header class="directory-header">
                    <div>
                        <h2 id="vault-history-title">Access history</h2>
                        <p class="selection-summary">Who touched which record and when. Reasons, IP addresses and the details themselves are not shown here.</p>
                    </div>
                </header>
                <nav class="admin-role-tabs users-tabs" aria-label="Access history filter">
                    <a href="{{ route('admin.identity-vault') }}" @if ($show === 'all') aria-current="page" @endif>All events</a>
                    <a href="{{ route('admin.identity-vault', ['show' => 'problems']) }}" @if ($show === 'problems') aria-current="page" @endif>Denied or failed</a>
                </nav>
                @if ($history->isEmpty())
                    <div class="directory-empty-state invitation-empty">
                        <span aria-hidden="true"><x-admin.icon name="shield" :size="20" /></span>
                        <strong>{{ $show === 'problems' ? 'No denied or failed attempts' : 'No access recorded yet' }}</strong>
                        <p>{{ $show === 'problems' ? 'Every attempt to use the vault was allowed.' : 'Events appear here when a Seeker shares details or staff use them.' }}</p>
                    </div>
                @else
                    <div class="user-table-shell" tabindex="0" role="region" aria-label="Identity Vault access history">
                        <table class="user-directory-table vault-table">
                            <thead>
                                <tr>
                                    <th scope="col">When (PHT)</th>
                                    <th scope="col">Who</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Record</th>
                                    <th scope="col">Result</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($history as $event)
                                    <tr>
                                        <td>{{ $event['at']->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                                        <td>
                                            <span class="directory-user-copy">
                                                <strong>{{ $event['who'] }}</strong>
                                                @if ($event['role'])<span>{{ $event['role'] }}</span>@endif
                                            </span>
                                        </td>
                                        <td>{{ $event['action'] }}</td>
                                        <td>{{ $event['record'] }}</td>
                                        <td>
                                            <span class="vault-state {{ $event['status'] === 'success' ? 'is-ok' : ($event['status'] === 'denied' ? 'is-bad' : 'is-warn') }}">{{ ucfirst($event['status'] === 'success' ? 'allowed' : $event['status']) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <footer class="admin-directory-pagination">{{ $history->links() }}</footer>
                @endif
            </section>
        @endif
    </section>

    <script>
        document.querySelector('[data-vault-erase]')?.addEventListener('submit', (event) => {
            if (!window.confirm(event.currentTarget.dataset.confirm)) event.preventDefault();
        });
    </script>
</x-admin.layout>
