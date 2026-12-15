<?php

namespace App\Services\Backup;

use App\Models\BackupRun;
use App\Models\User;
use App\Services\IdentityVaultService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Backup and restore for Admin > Backup & Restore (documentation option C):
 * - an encrypted download an Administrator keeps,
 * - restore by uploading that file, after a copy of the current data is saved,
 * - automatic nightly copies on external storage when BACKUP_DISK and BACKUP_ENCRYPTION_KEY are set,
 *   kept on the documented schedule.
 */
class BackupService
{
    public const FORMAT_LINE = 'COMPASS-BACKUP 1';

    /** Tables whose newer rows survive a restore => their user column. */
    private const KEEP_TABLES = ['audit_logs' => 'user_account_id', 'backup_runs' => 'user_id'];

    public function __construct(private DatabaseDumpTool $tool, private BackupCipher $cipher) {}

    public function toolsAvailable(): bool
    {
        return $this->tool->available();
    }

    public function automaticConfigured(): bool
    {
        return filled(config('backup.disk')) && $this->automaticPassphraseValid();
    }

    public function automaticPassphraseValid(): bool
    {
        return mb_strlen((string) config('backup.passphrase')) >= 16;
    }

    /**
     * Copies the database(s) into one encrypted file. The caller deletes the file when done.
     *
     * @return array{path: string, name: string, bytes: int, manifest: array<string, mixed>}
     */
    public function create(string $passphrase): array
    {
        // Tests share one PHP process; a limit set here would cut the rest of the suite short.
        if (! app()->runningUnitTests()) @set_time_limit((int) config('backup.timeout_seconds', 600));
        $dir = $this->tempDir();
        $parts = [];
        try {
            foreach ($this->connections() as $name => $connection) {
                $dump = $dir.DIRECTORY_SEPARATOR.$name.'.dump';
                $this->tool->dump($connection, $dump, config('backup.skip_table_data', []));
                $parts[] = ['name' => $name, 'connection' => $connection, 'bytes' => filesize($dump), 'sha256' => hash_file('sha256', $dump), 'file' => $dump];
            }
        } catch (\Throwable $e) {
            // A dump that stopped part-way is unencrypted: never leave it on the server.
            $this->cleanup($dir);

            throw $e;
        }
        $manifest = [
            'format' => 'compass-backup', 'version' => 1,
            'created_at' => now()->utc()->toIso8601String(),
            'site' => (string) config('app.url'),
            'migrations' => $this->migrations(),
            'parts' => array_map(fn ($part) => array_diff_key($part, ['file' => true]), $parts),
        ];

        $plain = $dir.DIRECTORY_SEPARATOR.'backup.plain';
        $out = fopen($plain, 'wb');
        fwrite($out, self::FORMAT_LINE."\n".json_encode($manifest, JSON_UNESCAPED_SLASHES)."\n");
        foreach ($parts as $part) {
            $in = fopen($part['file'], 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            $this->remove($part['file']);
        }
        fclose($out);

        $name = 'compass-backup-'.now('Asia/Manila')->format('Y-m-d-Hi').'.cbk';
        $encrypted = dirname($dir).DIRECTORY_SEPARATOR.basename($dir).'.cbk';
        try {
            $this->cipher->encryptFile($plain, $encrypted, $passphrase, (int) config('backup.kdf_iterations', 210000));
        } finally {
            $this->cleanup($dir);
        }

        return ['path' => $encrypted, 'name' => $name, 'bytes' => (int) filesize($encrypted), 'manifest' => $manifest];
    }

    /**
     * Decrypts an uploaded file and checks every part against the manifest.
     *
     * @return array{manifest: array<string, mixed>, parts: list<array<string, mixed>>, dir: string}
     */
    public function open(string $encryptedPath, string $passphrase): array
    {
        $dir = $this->tempDir();
        $plain = $dir.DIRECTORY_SEPARATOR.'backup.plain';
        try {
            $this->cipher->decryptFile($encryptedPath, $plain, $passphrase);
            $in = fopen($plain, 'rb');
            if (rtrim((string) fgets($in, 64), "\n") !== self::FORMAT_LINE) {
                throw new BackupException('not_a_backup');
            }
            $manifest = json_decode((string) fgets($in, 4 * 1024 * 1024), true);
            if (! is_array($manifest) || ($manifest['format'] ?? null) !== 'compass-backup' || ! is_array($manifest['parts'] ?? null)) {
                throw new BackupException('not_a_backup');
            }
            $parts = [];
            foreach ($manifest['parts'] as $part) {
                $name = (string) ($part['name'] ?? '');
                if (! in_array($name, ['main', 'identity_vault'], true) || ! is_int($part['bytes'] ?? null)) {
                    throw new BackupException('not_a_backup');
                }
                $file = $dir.DIRECTORY_SEPARATOR.$name.'.dump';
                $outPart = fopen($file, 'wb');
                $copied = stream_copy_to_stream($in, $outPart, $part['bytes']);
                fclose($outPart);
                if ($copied !== $part['bytes'] || ! hash_equals((string) ($part['sha256'] ?? ''), hash_file('sha256', $file))) {
                    throw new BackupException('damaged');
                }
                $parts[] = $part + ['file' => $file];
            }
            $trailing = fread($in, 1);
            fclose($in);
            if ($trailing !== '' && $trailing !== false) {
                throw new BackupException('damaged');
            }
        } catch (\Throwable $e) {
            $this->cleanup($dir);
            throw $e instanceof BackupException ? $e : new BackupException('damaged', $e);
        } finally {
            $this->remove($plain);
        }

        return ['manifest' => $manifest, 'parts' => $parts, 'dir' => $dir];
    }

    /** Updates installed since the backup was made; null when the backup is from a newer version. */
    public function updatesSince(array $manifest): ?int
    {
        $current = $this->migrations();
        $backup = array_values(array_filter((array) ($manifest['migrations'] ?? []), 'is_string'));
        if (array_diff($backup, $current) !== []) {
            return null;
        }

        return count(array_diff($current, $backup));
    }

    /**
     * Replaces the data with an opened backup. A copy of the current data is saved first; if the
     * restore fails part-way, that copy is put back.
     *
     * @return array{pre_restore: BackupRun, updates: int}
     */
    public function restore(array $opened, string $passphrase, User $admin): array
    {
        // Tests share one PHP process; a limit set here would cut the rest of the suite short.
        if (! app()->runningUnitTests()) @set_time_limit((int) config('backup.timeout_seconds', 600));
        $updates = $this->updatesSince($opened['manifest']);
        if ($updates === null) {
            throw new BackupException('newer_version');
        }

        $before = $this->create($passphrase);
        try {
            $preRestore = $this->keep($before['path'], $before['name'], 'pre_restore', $admin, ['restoring_backup_from' => $opened['manifest']['created_at'] ?? null]);
        } catch (\Throwable $e) {
            $this->remove($before['path']);

            throw $e;
        }
        $preOpened = null;

        // The audit trail and the backup history are never rolled back: rows written or changed
        // after the backup was made (including the copy just saved, and the download that made the
        // backup, which finished after its dump) are put back after the restore.
        $backupTime = CarbonImmutable::parse((string) ($opened['manifest']['created_at'] ?? now()->toIso8601String()));
        $keep = [];
        foreach (self::KEEP_TABLES as $table => $userColumn) {
            if (! Schema::hasTable($table)) {
                $keep[$table] = [];

                continue;
            }
            $changed = Schema::hasColumn($table, 'updated_at');
            $keep[$table] = DB::table($table)
                ->where(fn ($q) => $changed
                    ? $q->where('created_at', '>=', $backupTime)->orWhere('updated_at', '>=', $backupTime)
                    : $q->where('created_at', '>=', $backupTime))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        $restored = 0;
        try {
            foreach ($opened['parts'] as $part) {
                $this->tool->restore($this->connectionFor($part['name']), $part['file']);
                $restored++;
            }
        } catch (BackupException $e) {
            if ($restored === 0) {
                throw new BackupException('restore_failed', $e);
            }
            // The main database changed but the vault did not: put back the copy taken a moment ago.
            $preOpened = $this->open($before['path'], $passphrase);
            foreach ($preOpened['parts'] as $part) {
                $this->tool->restore($this->connectionFor($part['name']), $part['file']);
            }
            throw new BackupException('restore_failed_recovered', $e);
        } finally {
            $this->remove($before['path']);
            if ($preOpened) {
                $this->cleanup($preOpened['dir']);
            }
        }

        $this->afterRestore($keep);

        return ['pre_restore' => $preRestore, 'updates' => $updates];
    }

    /** Makes the nightly copy on external storage and applies the retention schedule. */
    public function runAutomatic(): BackupRun
    {
        if (! $this->automaticPassphraseValid()) {
            throw new BackupException('passphrase_missing');
        }
        $run = BackupRun::create(['kind' => 'scheduled', 'status' => 'running', 'disk' => config('backup.disk'), 'started_at' => now()]);
        $created = null;
        try {
            $created = $this->create((string) config('backup.passphrase'));
            $path = trim((string) config('backup.path'), '/').'/'.$created['name'];
            $this->upload((string) config('backup.disk'), $path, $created['path']);
            $run->update(['status' => 'completed', 'path' => $path, 'size_bytes' => $created['bytes'], 'finished_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'failure' => $e instanceof BackupException ? $e->reason : 'unexpected', 'finished_at' => now()]);

            throw $e instanceof BackupException ? $e : new BackupException('storage_failed', $e);
        } finally {
            if ($created) {
                $this->remove($created['path']);
            }
        }
        $this->prune();

        return $run->fresh();
    }

    /**
     * Keeps automatic copies on the documented schedule: every copy for 30 days, the first copy of
     * each week for 3 months, of each month for a year and of each year for 5 years.
     */
    public function prune(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $days = config('backup.retention_days');
        $runs = BackupRun::where('kind', 'scheduled')->where('status', 'completed')->orderBy('started_at')->orderBy('id')->get();
        $firstOf = fn (string $format) => $runs->groupBy(fn ($run) => $run->started_at->timezone('Asia/Manila')->format($format))->map(fn ($group) => $group->first()->id)->values()->all();
        $weekly = $firstOf('o-W');
        $monthly = $firstOf('Y-m');
        $yearly = $firstOf('Y');

        $removed = 0;
        foreach ($runs as $run) {
            $age = $run->started_at->diffInDays($now);
            $keep = $age <= $days['daily']
                || (in_array($run->id, $weekly, true) && $age <= $days['weekly'])
                || (in_array($run->id, $monthly, true) && $age <= $days['monthly'])
                || (in_array($run->id, $yearly, true) && $age <= $days['yearly']);
            if ($keep) {
                continue;
            }
            try {
                Storage::disk($run->disk)->delete($run->path);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            $run->update(['status' => 'removed', 'details' => ($run->details ?? []) + ['removed_at' => now()->toIso8601String()]]);
            $removed++;
        }

        return $removed;
    }

    /** Saves a finished file on this server's disk, and on external storage when configured. */
    public function keep(string $file, string $name, string $kind, ?User $user, array $details = []): BackupRun
    {
        $name = Str::of($name)->replace('compass-backup-', $kind === 'pre_restore' ? 'pre-restore-' : 'compass-backup-')->toString();
        $localPath = trim((string) config('backup.local_path'), '/').'/'.$name;
        $this->upload((string) config('backup.local_disk'), $localPath, $file);
        if (filled(config('backup.disk'))) {
            try {
                $remote = trim((string) config('backup.path'), '/').'/'.$name;
                $this->upload((string) config('backup.disk'), $remote, $file);
                $details['external_path'] = $remote;
            } catch (\Throwable $e) {
                report($e);
                $details['external_failed'] = true;
            }
        }

        return BackupRun::create(['kind' => $kind, 'status' => 'completed', 'disk' => config('backup.local_disk'), 'path' => $localPath,
            'size_bytes' => (int) filesize($file), 'details' => $details, 'user_id' => $user?->id, 'started_at' => now(), 'finished_at' => now()]);
    }

    public function cleanup(string $dir): void
    {
        if (is_dir($dir)) {
            foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                $this->remove($file);
            }
            @rmdir($dir);
        }
    }

    /** @return array<string, string> part name => connection */
    private function connections(): array
    {
        $connections = ['main' => (string) config('database.default')];
        if ($this->vaultIsSeparate() && app(IdentityVaultService::class)->isAvailable()) {
            $connections['identity_vault'] = 'identity_vault';
        }

        return $connections;
    }

    private function connectionFor(string $part): string
    {
        return $part === 'identity_vault' ? 'identity_vault' : (string) config('database.default');
    }

    /** On Render the vault's tables live in the main database, so the main copy already holds them. */
    private function vaultIsSeparate(): bool
    {
        $vault = config('database.connections.identity_vault', []);
        $main = config('database.connections.'.config('database.default'), []);

        return ($vault['host'] ?? null) !== ($main['host'] ?? null) || ($vault['port'] ?? null) != ($main['port'] ?? null)
            || ($vault['database'] ?? null) !== ($main['database'] ?? null);
    }

    /** @return list<string> */
    private function migrations(): array
    {
        $names = Schema::hasTable('migrations') ? DB::table('migrations')->orderBy('migration')->pluck('migration')->all() : [];

        return array_values(array_unique($names));
    }

    /** @param array<string, list<array<string, mixed>>> $keep */
    private function afterRestore(array $keep): void
    {
        Artisan::call('migrate', ['--force' => true]);
        if ($this->vaultIsSeparate() && app(IdentityVaultService::class)->isAvailable()) {
            Artisan::call('migrate', ['--force' => true, '--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault']);
        }
        Cache::flush();

        foreach ($keep as $table => $rows) {
            if ($rows === [] || ! Schema::hasTable($table)) {
                continue;
            }
            $userColumn = self::KEEP_TABLES[$table];
            $present = DB::table($table)->whereIn('id', array_column($rows, 'id'))->pluck('id')->all();
            $users = DB::table('users')->whereIn('id', array_filter(array_column($rows, $userColumn)))->pluck('id')->all();
            $columns = Schema::getColumnListing($table);
            foreach ($rows as $row) {
                if (($row[$userColumn] ?? null) !== null && ! in_array($row[$userColumn], $users)) {
                    $row[$userColumn] = null;
                }
                $values = array_intersect_key($row, array_flip($columns));
                if (in_array($row['id'], $present)) {
                    // The backup holds an older state of this row (for example "running"): keep the newer one.
                    DB::table($table)->where('id', $row['id'])->update(array_diff_key($values, ['id' => true]));

                    continue;
                }
                DB::table($table)->insert($values);
            }
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement("select setval(pg_get_serial_sequence('".$table."', 'id'), (select coalesce(max(id), 1) from ".$table.'))');
            }
        }
    }

    private function upload(string $disk, string $path, string $file): void
    {
        $stream = fopen($file, 'rb');
        try {
            $ok = Storage::disk($disk)->writeStream($path, $stream);
        } catch (\Throwable $e) {
            throw new BackupException('storage_failed', $e);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if ($ok === false) {
            throw new BackupException('storage_failed');
        }
    }

    private function tempDir(): string
    {
        $dir = storage_path('app/backup-work/'.Str::random(24));
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new BackupException('dump_failed');
        }

        return $dir;
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
