<x-admin.layout
    title="Backup & Restore"
    page-title="Backup & Restore"
    page-subtitle="Encrypted copies of COMPASS data"
    active-nav="backup-restore"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    @php
        $pht = fn ($time) => $time?->timezone('Asia/Manila')->format('M j, Y g:i A');
        $size = function (?int $bytes): string {
            if ($bytes === null) {
                return '—';
            }
            $units = ['B', 'KB', 'MB', 'GB'];
            $value = (float) $bytes;
            $unit = 0;
            while ($value >= 1024 && $unit < count($units) - 1) {
                $value /= 1024;
                $unit++;
            }

            return number_format($value, $unit === 0 ? 0 : 1).' '.$units[$unit];
        };
        $failureText = fn (?string $reason) => $reason ? (\App\Services\Backup\BackupException::MESSAGES[$reason] ?? 'Unexpected error.') : null;
        $ready = $status['tools'];
        $runState = fn ($run) => match ($run->status) {
            'completed' => ['is-ok', $run->kind === 'restore' ? 'Restored' : 'Saved'],
            'running' => ['is-warn', 'In progress'],
            'removed' => ['is-warn', 'Removed by the schedule'],
            default => ['is-bad', 'Failed'],
        };
        // Only ever post the stored-download form back to this page's own download routes.
        $storedAction = str_starts_with((string) old('_stored_action'), url('/admin/backup-restore/runs/')) ? old('_stored_action') : '';
        $retention = config('backup.retention_days');
    @endphp

    <section class="backup-page">
        <nav class="admin-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('admin.dashboard') }}">COMPASS</a>
            <span aria-hidden="true">/</span>
            <span>Admin</span>
            <span aria-hidden="true">/</span>
            <strong aria-current="page">Backup &amp; restore</strong>
        </nav>

        <header class="page-heading backup-heading">
            <div>
                <h1>Backup &amp; restore</h1>
                <p>Download an encrypted copy of all COMPASS data, or put a copy back. Both need your password and authenticator code, and both are recorded in the Audit Logs.</p>
            </div>
            <div class="backup-actions">
                <button class="admin-button admin-button-secondary" type="button" data-dialog-open="restore-backup-dialog" @disabled(! $ready)>
                    <x-admin.icon name="upload" :size="17" /> Restore from a file
                </button>
                <button class="admin-button admin-button-primary" type="button" data-dialog-open="download-backup-dialog" @disabled(! $ready)>
                    <x-admin.icon name="download" :size="17" /> Download backup
                </button>
            </div>
        </header>

        @if (session('backup_status'))
            <div class="admin-flash admin-flash-success" role="status">{{ session('backup_status') }}</div>
        @endif
        @if (session('backup_error'))
            <div class="admin-flash admin-flash-error" role="alert">{{ session('backup_error') }}</div>
        @endif
        @unless ($ready)
            <div class="admin-flash admin-flash-error" role="alert">
                {{ config('database.connections.'.config('database.default').'.driver') === 'pgsql'
                    ? \App\Services\Backup\BackupException::MESSAGES['tools_missing'].' Backups and restores stay off until they are.'
                    : \App\Services\Backup\BackupException::MESSAGES['not_postgres'] }}
            </div>
        @endunless

        <div class="backup-layout">
            <section class="settings-card backup-panel" aria-labelledby="backup-auto-title">
                <header>
                    <h2 id="backup-auto-title">Automatic backups</h2>
                    @if ($status['automatic'])
                        <p><span class="vault-state is-ok">On</span> Every night at 2:00 AM (Philippine Time) to external storage.</p>
                    @else
                        <p><span class="vault-state is-warn">Off</span>
                            {{ blank($status['disk']) ? 'Set BACKUP_DISK (for example Cloudflare R2) and BACKUP_ENCRYPTION_KEY on Render to turn them on.' : 'BACKUP_ENCRYPTION_KEY must be at least 16 characters.' }}
                            Until then, download a backup yourself regularly.</p>
                    @endif
                </header>
                <dl class="config-facts">
                    <div>
                        <dt>Last automatic backup</dt>
                        <dd>
                            @if ($status['lastAutomatic'])
                                {{ $pht($status['lastAutomatic']->started_at) }} PHT ·
                                {{ $status['lastAutomatic']->status === 'completed' ? 'Saved' : ($status['lastAutomatic']->status === 'removed' ? 'Removed by the schedule' : 'Failed') }}
                            @else
                                None yet
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>How long copies are kept</dt>
                        <dd>Every night's copy for {{ $retention['daily'] }} days; the first of each week for 3 months, of each month for 1 year and of each year for 5 years.</dd>
                    </div>
                </dl>
            </section>

            <section class="settings-card backup-panel" aria-labelledby="backup-restore-title">
                <header>
                    <h2 id="backup-restore-title">What a restore does</h2>
                </header>
                <ul class="backup-points">
                    <li>Saves a copy of the current data first, so the restore can be undone.</li>
                    <li>Replaces all records, including the Identity Vault, with the ones in the file, in one step. If anything fails, nothing changes.</li>
                    <li>Keeps the Audit Logs and this history: entries made after the backup are put back.</li>
                    <li>Signs everyone else out. Updates installed after the backup are applied again.</li>
                </ul>
            </section>
        </div>

        <section class="directory-card backup-history" aria-labelledby="backup-history-title">
            <header class="directory-header">
                <div>
                    <h2 id="backup-history-title">History</h2>
                    <p class="selection-summary">Backups and restores, newest first. Times are Philippine Time.</p>
                </div>
            </header>
            @if ($loadFailed)
                <div class="directory-empty-state invitation-empty" role="alert">
                    <span aria-hidden="true"><x-admin.icon name="warning" :size="20" /></span>
                    <strong>Unable to load the history</strong>
                    <p><a href="{{ route('admin.backup-restore') }}">Try again</a></p>
                </div>
            @elseif ($runs->isEmpty())
                <div class="directory-empty-state invitation-empty">
                    <span aria-hidden="true"><x-admin.icon name="backup" :size="20" /></span>
                    <strong>No backups yet</strong>
                    <p>Use Download backup to make the first one.</p>
                </div>
            @else
                <div class="user-table-shell" tabindex="0" role="region" aria-label="Backup history">
                    <table class="user-directory-table backup-table">
                        <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">What</th>
                                <th scope="col">By</th>
                                <th scope="col">Size</th>
                                <th scope="col">Result</th>
                                <th class="actions-column" scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($runs as $run)
                                <tr data-backup-run>
                                    <td>{{ $pht($run->started_at) }}</td>
                                    <td>
                                        <span class="directory-user-copy">
                                            <strong>{{ $run->kindLabel() }}</strong>
                                            @if ($run->kind === 'restore' && ! empty($run->details['backup_from']))
                                                <span>From the backup of {{ $pht(\Carbon\CarbonImmutable::parse($run->details['backup_from'])) }}</span>
                                            @elseif ($run->kind === 'pre_restore')
                                                <span>{{ ! empty($run->details['external_path']) ? 'On this server and external storage' : 'On this server only (lost when the server restarts)' }}</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td>{{ $run->user?->name ?? 'COMPASS (scheduled)' }}</td>
                                    <td>{{ $size($run->size_bytes) }}</td>
                                    <td>
                                        <span class="vault-state {{ $runState($run)[0] }}">{{ $runState($run)[1] }}</span>
                                        @if ($run->status === 'failed' && $failureText($run->failure))
                                            <small class="backup-failure">{{ $failureText($run->failure) }}</small>
                                        @endif
                                    </td>
                                    <td class="directory-row-actions">
                                        @if ($run->isStoredFile())
                                            <button class="admin-button admin-button-secondary admin-button-small" type="button" data-dialog-open="stored-download-dialog"
                                                data-stored-action="{{ route('admin.backup-restore.stored', $run) }}" data-stored-name="{{ basename($run->path) }}">
                                                <x-admin.icon name="download" :size="15" /> Download
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Download a new backup --}}
        <x-admin.dialog id="download-backup-dialog" title="Download backup"
            description="Choose a passphrase to lock the file. Without it the file cannot be opened, not even by COMPASS."
            :open-on-load="$errors->download->any()">
            <form method="POST" action="{{ route('admin.backup-restore.download') }}" data-backup-download-form>
                @csrf
                <div class="admin-dialog-body">
                    <div class="form-grid form-grid-two">
                        <label class="admin-field">
                            <span>Passphrase</span>
                            <input name="passphrase" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
                            @error('passphrase', 'download') <small class="field-validation">{{ $message }}</small> @enderror
                        </label>
                        <label class="admin-field">
                            <span>Type it again</span>
                            <input name="passphrase_confirmation" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
                        </label>
                    </div>
                    <p class="field-note">At least 12 characters. Store it somewhere safe, apart from the file.</p>
                    @include('admin.backup-restore.partials.confirm-identity', ['bag' => 'download', 'needsCode' => $needsCode])
                </div>
                <footer class="admin-dialog-footer">
                    <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                    <button class="admin-button admin-button-primary" type="submit" data-backup-download-submit>
                        <x-admin.icon name="download" :size="17" /> <span>Download backup</span>
                    </button>
                </footer>
            </form>
        </x-admin.dialog>

        {{-- Restore from an uploaded file --}}
        <x-admin.dialog id="restore-backup-dialog" title="Restore from a file"
            description="All current records are replaced with the ones in the file. A copy of the current data is saved first."
            :open-on-load="$errors->restore->any()">
            <form method="POST" action="{{ route('admin.backup-restore.restore') }}" enctype="multipart/form-data" data-single-submit>
                @csrf
                <div class="admin-dialog-body">
                    <label class="admin-field">
                        <span>Backup file (.cbk, up to {{ $maxUploadMb }} MB)</span>
                        <input name="backup_file" type="file" accept=".cbk,application/octet-stream" required>
                        @error('backup_file', 'restore') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                    <label class="admin-field">
                        <span>The file's passphrase</span>
                        <input name="passphrase" type="password" maxlength="200" autocomplete="off" required>
                        <small>For automatic backups this is BACKUP_ENCRYPTION_KEY.</small>
                        @error('passphrase', 'restore') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                    @include('admin.backup-restore.partials.confirm-identity', ['bag' => 'restore', 'needsCode' => $needsCode])
                    <label class="admin-field">
                        <span>Type RESTORE to confirm</span>
                        <input name="confirmation" type="text" autocomplete="off" spellcheck="false" required pattern="RESTORE" data-restore-confirmation>
                        @error('confirmation', 'restore') <small class="field-validation">{{ $message }}</small> @enderror
                    </label>
                    <p class="field-note">Everyone else is signed out. COMPASS may be slow for a minute while the data is replaced.</p>
                </div>
                <footer class="admin-dialog-footer">
                    <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                    <button class="admin-button admin-button-danger" type="submit" data-restore-submit disabled>
                        <x-admin.icon name="upload" :size="17" /> Restore
                    </button>
                </footer>
            </form>
        </x-admin.dialog>

        {{-- Download a stored copy --}}
        <x-admin.dialog id="stored-download-dialog" title="Download stored backup"
            description="The file stays encrypted with the passphrase it was made with."
            :open-on-load="$errors->stored->any()">
            <form method="POST" action="{{ $storedAction }}" data-stored-download-form>
                @csrf
                <input type="hidden" name="_stored_action" value="{{ $storedAction }}" data-stored-action-input>
                <div class="admin-dialog-body">
                    <p class="field-note" data-stored-name>{{ old('_stored_name') }}</p>
                    <input type="hidden" name="_stored_name" value="{{ old('_stored_name') }}" data-stored-name-input>
                    @include('admin.backup-restore.partials.confirm-identity', ['bag' => 'stored', 'needsCode' => $needsCode])
                </div>
                <footer class="admin-dialog-footer">
                    <button class="admin-button admin-button-secondary" type="button" data-dialog-close>Cancel</button>
                    <button class="admin-button admin-button-primary" type="submit"><x-admin.icon name="download" :size="17" /> Download</button>
                </footer>
            </form>
        </x-admin.dialog>
    </section>

    <script>
        (() => {
            const downloadForm = document.querySelector('[data-backup-download-form]');
            downloadForm?.addEventListener('submit', () => {
                // The file arrives as a download, so the page stays; show progress, then reset.
                const button = downloadForm.querySelector('[data-backup-download-submit]');
                const label = button.querySelector('span');
                button.disabled = true;
                label.textContent = 'Preparing the file…';
                setTimeout(() => {
                    button.disabled = false;
                    label.textContent = 'Download backup';
                    downloadForm.reset();
                    downloadForm.closest('dialog')?.close();
                }, 8000);
            });

            const confirmation = document.querySelector('[data-restore-confirmation]');
            const restoreButton = document.querySelector('[data-restore-submit]');
            const syncRestore = () => { if (restoreButton) restoreButton.disabled = confirmation?.value !== 'RESTORE'; };
            confirmation?.addEventListener('input', syncRestore);
            syncRestore();

            const storedForm = document.querySelector('[data-stored-download-form]');
            document.querySelectorAll('[data-stored-action]').forEach((button) => {
                button.addEventListener('click', () => {
                    storedForm.action = button.dataset.storedAction;
                    storedForm.querySelector('[data-stored-action-input]').value = button.dataset.storedAction;
                    storedForm.querySelector('[data-stored-name-input]').value = button.dataset.storedName;
                    storedForm.querySelector('[data-stored-name]').textContent = button.dataset.storedName;
                });
            });
        })();
    </script>
</x-admin.layout>
