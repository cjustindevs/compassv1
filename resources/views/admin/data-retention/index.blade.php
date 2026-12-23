<x-admin.layout
    title="Data Retention"
    page-title="Data Retention"
    page-subtitle="How long COMPASS keeps each kind of data"
    active-nav="data-retention"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    @php
        $pht = fn ($time) => \Illuminate\Support\Carbon::parse($time)->timezone('Asia/Manila')->format('M j, Y g:i A');
        $dueRules = $rules->filter(fn ($rule) => ($rule['due'] ?? 0) > 0);
    @endphp

    <section class="retention-page">
        <nav class="admin-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('admin.dashboard') }}">COMPASS</a>
            <span aria-hidden="true">/</span>
            <span>Admin</span>
            <span aria-hidden="true">/</span>
            <strong aria-current="page">Data Retention</strong>
        </nav>

        <header class="page-heading vault-heading">
            <div>
                <h1>Data Retention</h1>
                <p>What COMPASS removes on its own, how long it is kept first, and when each cleanup last ran. Sensitive fields are blanked before a record is deleted, and every run that removes something is recorded in the Audit Logs.</p>
            </div>
            <div class="vault-actions">
                <button class="admin-button admin-button-danger-outline" type="button" data-dialog-open="retention-run-dialog">
                    <x-admin.icon name="trash" :size="17" /> Run cleanup now
                </button>
            </div>
        </header>

        @if (session('retention_status'))
            <div class="admin-flash admin-flash-success" role="status">{{ session('retention_status') }}</div>
        @endif
        @if (session('retention_error'))
            <div class="admin-flash admin-flash-error" role="alert">{{ session('retention_error') }}</div>
        @endif

        <section class="directory-card retention-rules" aria-labelledby="retention-rules-title">
            <header class="directory-header">
                <div>
                    <h2 id="retention-rules-title">Removed automatically</h2>
                    <p class="selection-summary">Nothing is kept for less than {{ \App\Services\DataRetention::MIN_DAYS }} days, and no setting can make it shorter. The only exceptions are voice call connection messages and password reset links, which are kept short for security. Times are Philippine Time. "Waiting" counts records already past their keeping period; the next scheduled run removes them.</p>
                </div>
            </header>
            <div class="user-table-shell" tabindex="0" role="region" aria-label="Cleanup rules">
                <table class="user-directory-table retention-table">
                    <thead>
                        <tr>
                            <th scope="col">Data</th>
                            <th scope="col">Kept for</th>
                            <th scope="col">Why this period</th>
                            <th scope="col">Cleanup runs</th>
                            <th scope="col">Last run</th>
                            <th scope="col">Waiting</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rules as $rule)
                            @php $status = $rule['status']; @endphp
                            <tr>
                                <td>
                                    <span class="retention-data">
                                        <strong>{{ $rule['label'] }}</strong>
                                        <span>{{ $rule['what'] }}</span>
                                    </span>
                                </td>
                                <td data-label="Kept for">{{ $rule['kept'] }}</td>
                                <td data-label="Why this period" class="retention-why">{{ $rule['why'] }}</td>
                                <td data-label="Cleanup runs">{{ $rule['when'] }}</td>
                                <td data-label="Last run">
                                    @if (! $status || ! $status->last_run_at)
                                        <span class="retention-muted">Not run yet</span>
                                    @else
                                        <span class="retention-last">
                                            <span>{{ $pht($status->last_run_at) }}</span>
                                            @if ($status->last_failure)
                                                <span class="vault-state is-bad">{{ $status->last_failure === 'not_connected' ? 'Vault not connected' : 'Could not run' }}</span>
                                            @else
                                                <small>{{ $status->last_removed > 0 ? 'Removed '.$retention->count($rule['key'], (int) $status->last_removed) : 'Nothing was due' }}{{ $status->last_trigger === 'manual' ? ', run by '.($status->last_user_name ?: 'a removed account') : '' }}</small>
                                            @endif
                                        </span>
                                    @endif
                                </td>
                                <td data-label="Waiting">
                                    @if ($rule['due'] === null)
                                        <span class="vault-state is-warn">{{ $rule['key'] === 'identity_vault' ? 'Vault not connected' : 'Cannot check' }}</span>
                                    @elseif ($rule['due'] > 0)
                                        <span class="vault-state is-warn">{{ number_format($rule['due']) }}</span>
                                    @else
                                        <span class="vault-state is-ok">0</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="settings-card retention-kept" aria-labelledby="retention-kept-title">
            <header>
                <h2 id="retention-kept-title">Kept, not removed automatically</h2>
            </header>
            <dl class="retention-kept-list">
                <div>
                    <dt>Encrypted backups</dt>
                    <dd>Every night's copy for 30 days; the first of each week for 3 months, of each month for 1 year and of each year for 5 years. Older copies are removed by the nightly backup. <a href="{{ route('admin.backup-restore') }}">Backup &amp; Restore</a></dd>
                    <dd class="retention-why"><strong>Why this period:</strong> recent copies undo a mistake from the past month, and the monthly and yearly copies let an older record be recovered for up to five years.</dd>
                </div>
                <div>
                    <dt>Read notifications</dt>
                    <dd>Moved to the archive, not deleted, after the number of days each person chooses in their settings.</dd>
                    <dd class="retention-why"><strong>Why this period:</strong> each person decides how long read notices stay in their list; nothing is lost because the archive keeps them.</dd>
                </div>
                <div>
                    <dt>Audit Logs</dt>
                    <dd>Kept permanently. Nobody can edit or delete them, Administrators included. <a href="{{ route('admin.audit-logs') }}">Audit Logs</a></dd>
                    <dd class="retention-why"><strong>Why this period:</strong> they show who did what and when, which is needed for any review, complaint or incident, however late it is raised.</dd>
                </div>
                <div>
                    <dt>Sessions, messages, screening answers, referrals, reports and emergency records</dt>
                    <dd>Kept. COMPASS does not delete these on its own; they follow the program's records policy.</dd>
                    <dd class="retention-why"><strong>Why this period:</strong> they are the program's case records. Seekers return, Helpers are evaluated and referrals are followed up, so the school's records policy decides when they end, not a timer.</dd>
                </div>
            </dl>
        </section>

        <x-admin.dialog id="retention-run-dialog" title="Run cleanup now"
            description="Removes everything already past its keeping period, without waiting for the schedule.">
            <form method="POST" action="{{ route('admin.data-retention.run') }}" data-single-submit>
                @csrf
                <div class="admin-dialog-body">
                    @if ($dueRules->isEmpty())
                        <p class="retention-preview-empty">Nothing is waiting right now. Running it records a check in the Audit Logs and removes anything that became due since this page opened.</p>
                    @else
                        <p class="retention-preview-intro">This will remove:</p>
                        <ul class="retention-preview">
                            @foreach ($dueRules as $rule)
                                <li>{{ $retention->count($rule['key'], $rule['due']) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="field-note">Sensitive fields are blanked first, then the records are deleted. Removed records cannot be brought back.</p>
                </div>
                <footer class="admin-dialog-footer">
                    <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                    <button class="admin-button admin-button-danger" type="submit">
                        <x-admin.icon name="trash" :size="17" /> {{ $dueRules->isEmpty() ? 'Run check' : 'Remove '.number_format($totalDue).' '.($totalDue === 1 ? 'record' : 'records') }}
                    </button>
                </footer>
            </form>
        </x-admin.dialog>
    </section>
</x-admin.layout>
