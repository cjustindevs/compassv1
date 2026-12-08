<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * pg_dump / pg_restore / psql. A restore runs as one psql transaction that first drops every
 * table in the schema and then recreates them from the dump, so it either finishes completely or
 * leaves the database untouched. Passwords are passed in the environment, never on the
 * command line.
 */
class PostgresDumpTool implements DatabaseDumpTool
{
    public function available(): bool
    {
        if (config('database.connections.'.config('database.default').'.driver') !== 'pgsql') {
            return false;
        }
        foreach (['pg_dump', 'pg_restore', 'psql'] as $binary) {
            $process = new Process([$this->binary($binary), '--version']);
            try {
                $process->run();
            } catch (\Throwable) {
                return false;
            }
            if (! $process->isSuccessful()) {
                return false;
            }
        }

        return true;
    }

    public function dump(string $connection, string $path, array $skipTableData = []): void
    {
        $args = [$this->binary('pg_dump'), '--format=custom', '--no-owner', '--no-privileges', '--file='.$path];
        foreach ($skipTableData as $table) {
            $args[] = '--exclude-table-data='.$this->schema($connection).'.'.$table;
        }
        $this->run($connection, $args, 'dump_failed');
    }

    public function restore(string $connection, string $path): void
    {
        $script = $path.'.sql';
        try {
            // 1. Turn the archive into SQL (no database connection needed).
            $this->run(null, [$this->binary('pg_restore'), '--no-owner', '--no-privileges', '--clean', '--if-exists', '--file='.$script, $path], 'damaged');

            // 2. Drop every current table first, so tables added after the backup do not survive
            //    and confuse the migrations that run afterwards.
            $schema = $this->schema($connection);
            $tables = collect(DB::connection($connection)->select('select tablename from pg_tables where schemaname = ?', [$schema]))
                ->map(fn ($row) => '"'.$schema.'"."'.str_replace('"', '""', $row->tablename).'"');
            $prefix = 'SET client_min_messages = warning;'.PHP_EOL."SET lock_timeout = '30s';".PHP_EOL
                .($tables->isEmpty() ? '' : 'DROP TABLE IF EXISTS '.$tables->implode(', ').' CASCADE;'.PHP_EOL);
            $combined = $path.'.restore.sql';
            self::copyRestoreScript($script, $combined, $schema, $prefix);

            // 3. Run it all in one transaction; any error rolls everything back.
            DB::disconnect($connection);
            $this->run($connection, [$this->binary('psql'), '--no-psqlrc', '--quiet', '--single-transaction', '--set=ON_ERROR_STOP=1', '--file='.$combined], 'restore_failed');
        } finally {
            $this->remove($script);
            $this->remove($path.'.restore.sql');
            DB::purge($connection);
        }
    }

    /**
     * Write the restore script: the prefix, then pg_restore's SQL without the statements about the
     * schema itself. pg_dump --clean adds "COMMENT ON SCHEMA public IS ''", which only the schema's
     * owner may run; the app's database user is often not the owner, and the whole restore then
     * rolled back. Rows inside a COPY ... FROM stdin block are data and are always kept.
     */
    public static function copyRestoreScript(string $source, string $target, string $schema, string $prefix = ''): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        try {
            fwrite($out, $prefix);
            $inCopy = false;
            while (($line = fgets($in)) !== false) {
                if ($inCopy) {
                    $inCopy = rtrim($line, "\r\n") !== '\\.';
                } elseif (preg_match('/^COPY\s.+\sFROM\s+stdin;\s*$/i', $line)) {
                    $inCopy = true;
                } elseif (self::skipsLine($line, $schema)) {
                    continue;
                }
                fwrite($out, $line);
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** True for a statement that changes the schema itself (comment, owner, drop or create) rather than its tables. */
    public static function skipsLine(string $line, string $schema): bool
    {
        $name = '(?:'.preg_quote($schema, '/').'|"'.preg_quote(str_replace('"', '""', $schema), '/').'")';

        return (bool) preg_match('/^(?:COMMENT ON SCHEMA|ALTER SCHEMA|DROP SCHEMA(?: IF EXISTS)?|CREATE SCHEMA(?: IF NOT EXISTS)?)\s+'.$name.'(?:\s|;)/i', $line);
    }

    /** @param list<string> $args */
    private function run(?string $connection, array $args, string $failure): void
    {
        $env = [];
        if ($connection !== null) {
            $config = config('database.connections.'.$connection, []);
            if (($config['driver'] ?? null) !== 'pgsql') {
                throw new BackupException('not_postgres');
            }
            $args[] = '--host='.($config['host'] ?? '127.0.0.1');
            $args[] = '--port='.($config['port'] ?? 5432);
            $args[] = '--username='.($config['username'] ?? '');
            $args[] = '--dbname='.($config['database'] ?? '');
            $env = ['PGPASSWORD' => (string) ($config['password'] ?? ''), 'PGSSLMODE' => (string) ($config['sslmode'] ?? 'prefer'), 'PGCONNECT_TIMEOUT' => '15'];
        }
        $process = new Process($args, null, $env, null, (float) config('backup.timeout_seconds', 600));
        try {
            $process->run();
        } catch (\Throwable $e) {
            throw new BackupException(str_contains($e->getMessage(), 'not found') || str_contains($e->getMessage(), 'not recognized') ? 'tools_missing' : $failure, $e);
        }
        if (! $process->isSuccessful()) {
            // Keep the tool's own message in the server log only; it can name tables but never holds row data.
            Log::error('Backup tool failed.', ['tool' => basename($args[0]), 'exit' => $process->getExitCode(), 'error' => mb_substr($process->getErrorOutput(), 0, 2000)]);
            throw new BackupException($process->getExitCode() === 127 ? 'tools_missing' : $failure);
        }
    }

    private function binary(string $name): string
    {
        $dir = rtrim((string) config('backup.pg_bin_path', ''), '/\\');

        return $dir === '' ? $name : $dir.DIRECTORY_SEPARATOR.$name;
    }

    private function schema(string $connection): string
    {
        $path = config('database.connections.'.$connection.'.search_path', 'public');

        return trim(explode(',', is_array($path) ? ($path[0] ?? 'public') : (string) $path)[0]) ?: 'public';
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
