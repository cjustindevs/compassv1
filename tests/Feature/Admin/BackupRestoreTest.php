<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\BackupRun;
use App\Models\User;
use App\Services\Backup\BackupCipher;
use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use App\Services\Backup\DatabaseDumpTool;
use App\Services\TwoFactorService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin: Backup and recovery (option C): encrypted download, restore by upload, automatic copies on a schedule. */
class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private FakeDumpTool $tool;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity_vault.key' => null, 'backup.kdf_iterations' => 1000, 'backup.disk' => null, 'backup.passphrase' => null]);
        Storage::fake('local');
        $this->tool = new FakeDumpTool;
        $this->app->instance(DatabaseDumpTool::class, $this->tool);
        $this->secret = app(TwoFactorService::class)->generateSecret();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['two_factor_secret' => $this->secret, 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    /** A fresh code each call: the same code cannot be used twice. */
    private function code(): string
    {
        $this->travel(31)->seconds();

        return app(TwoFactorService::class)->codeAt($this->secret, now()->timestamp);
    }

    private function backupFile(string $passphrase = 'correct horse battery'): UploadedFile
    {
        $created = app(BackupService::class)->create($passphrase);
        $copy = tempnam(sys_get_temp_dir(), 'cbk');
        copy($created['path'], $copy);
        unlink($created['path']);

        return new UploadedFile($copy, 'compass-backup.cbk', 'application/octet-stream', null, true);
    }

    public function test_only_administrators_reach_backups(): void
    {
        $this->get(route('admin.backup-restore'))->assertRedirect(route('login'));
        $helper = User::factory()->create(['role' => 'helper']);
        $this->actingAs($helper)->get(route('admin.backup-restore'))->assertRoleBlocked();
        $this->post(route('admin.backup-restore.download'))->assertForbidden();
        $this->post(route('admin.backup-restore.restore'))->assertForbidden();
    }

    public function test_cipher_round_trips_and_rejects_wrong_passphrases_and_tampering(): void
    {
        $cipher = new BackupCipher;
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cbk-'.uniqid();
        mkdir($dir);
        $plain = $dir.'/plain';
        file_put_contents($plain, random_bytes(2621440)); // 2.5 MiB: three chunks
        $cipher->encryptFile($plain, $dir.'/enc', 'a long passphrase', 1000);
        $this->assertStringStartsWith(BackupCipher::MAGIC, file_get_contents($dir.'/enc'));
        $cipher->decryptFile($dir.'/enc', $dir.'/back', 'a long passphrase');
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $dir.'/back'));

        $fails = function (string $file, string $passphrase, string $reason) use ($cipher, $dir) {
            try {
                $cipher->decryptFile($file, $dir.'/out', $passphrase);
                $this->fail('Expected '.$reason);
            } catch (BackupException $e) {
                $this->assertSame($reason, $e->reason);
            }
        };
        $fails($dir.'/enc', 'wrong passphrase', 'wrong_passphrase');
        $bytes = file_get_contents($dir.'/enc');
        // Cut after the second of three chunks: the missing end is noticed.
        file_put_contents($dir.'/cut', substr($bytes, 0, 36 + 2 * (4 + 1048576 + 16)));
        $fails($dir.'/cut', 'a long passphrase', 'damaged');
        // Cut after the first chunk reads the same as a wrong passphrase ("wrong or damaged").
        file_put_contents($dir.'/cut1', substr($bytes, 0, 36 + 4 + 1048576 + 16));
        $fails($dir.'/cut1', 'a long passphrase', 'wrong_passphrase');
        file_put_contents($dir.'/flip', substr_replace($bytes, chr(ord($bytes[2000000]) ^ 1), 2000000, 1));
        $fails($dir.'/flip', 'a long passphrase', 'damaged');
        file_put_contents($dir.'/extra', $bytes.'tail');
        $fails($dir.'/extra', 'a long passphrase', 'damaged');
        file_put_contents($dir.'/text', 'hello');
        $fails($dir.'/text', 'a long passphrase', 'not_a_backup');

        file_put_contents($dir.'/empty', '');
        $cipher->encryptFile($dir.'/empty', $dir.'/enc-empty', 'a long passphrase', 1000);
        $cipher->decryptFile($dir.'/enc-empty', $dir.'/back-empty', 'a long passphrase');
        $this->assertSame('', file_get_contents($dir.'/back-empty'));
        array_map('unlink', glob($dir.'/*'));
        rmdir($dir);
    }

    public function test_page_explains_when_the_backup_tools_are_missing(): void
    {
        $this->tool->available = false;
        $this->actingAs($this->admin())->get(route('admin.backup-restore'))->assertOk()
            ->assertSee('Backups work only with a PostgreSQL database.')
            ->assertSee('Automatic backups')->assertSee('Off')->assertSee('BACKUP_DISK')
            ->assertSee('No backups yet');
    }

    public function test_download_needs_password_and_code_and_gives_an_encrypted_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.backup-restore'))->assertOk()->assertSee('Download backup')->assertSee('Authenticator code');

        $form = ['passphrase' => 'correct horse battery', 'passphrase_confirmation' => 'correct horse battery'];
        $this->post(route('admin.backup-restore.download'), $form + ['password' => 'wrong', 'code' => $this->code()])
            ->assertSessionHasErrorsIn('download', ['password']);
        $this->post(route('admin.backup-restore.download'), $form + ['password' => 'password', 'code' => '000000'])
            ->assertSessionHasErrorsIn('download', ['code']);
        $this->post(route('admin.backup-restore.download'), ['passphrase' => 'short', 'passphrase_confirmation' => 'short', 'password' => 'password', 'code' => $this->code()])
            ->assertSessionHasErrorsIn('download', ['passphrase']);
        $this->assertSame(0, BackupRun::count());

        $response = $this->post(route('admin.backup-restore.download'), $form + ['password' => 'password', 'code' => $this->code()]);
        $response->assertOk()->assertDownload();
        $this->assertMatchesRegularExpression('/filename="?compass-backup-\d{4}-\d{2}-\d{2}-\d{4}\.cbk/', (string) $response->headers->get('content-disposition'));
        $file = $response->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith(BackupCipher::MAGIC, file_get_contents($file));
        $this->assertSame(['pgsql' => 0, 'sqlite' => 1][config('database.default')] ?? 1, count($this->tool->dumps));
        $this->assertDatabaseHas('backup_runs', ['kind' => 'download', 'status' => 'completed', 'user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup_downloaded', 'module' => 'backups']);

        // The file opens with the passphrase and holds the dump and the list of updates.
        $opened = app(BackupService::class)->open($file, 'correct horse battery');
        $this->assertSame(['main'], array_column($opened['parts'], 'name'));
        $this->assertStringStartsWith('FAKE-DUMP', file_get_contents($opened['parts'][0]['file']));
        $this->assertContains('2026_12_08_000002_create_backup_runs_table', $opened['manifest']['migrations']);
        app(BackupService::class)->cleanup($opened['dir']);
        @unlink($file); // A browser download removes it after sending; the test never sends it.
    }

    public function test_restore_saves_a_copy_first_keeps_the_audit_trail_and_is_recorded(): void
    {
        $admin = $this->admin();
        $file = $this->backupFile();
        $this->travel(2)->hours();
        $later = AuditLog::create(['user_account_id' => $admin->id, 'action' => 'something_after_the_backup', 'module' => 'users', 'description' => 'After']);
        // The fake restore puts the data back to the backup: rows made after it disappear.
        $this->tool->onRestore = function () use ($later) {
            DB::table('audit_logs')->where('id', $later->id)->delete();
            DB::table('backup_runs')->delete();
        };

        $this->actingAs($admin);
        $base = ['password' => 'password', 'confirmation' => 'RESTORE'];
        $this->post(route('admin.backup-restore.restore'), $base + ['backup_file' => $file, 'passphrase' => 'wrong one', 'code' => $this->code()])
            ->assertSessionHasErrorsIn('restore', ['backup_file' => 'The passphrase is wrong or the file is damaged.']);
        $this->post(route('admin.backup-restore.restore'), ['backup_file' => $file, 'passphrase' => 'correct horse battery', 'password' => 'password', 'confirmation' => 'restore', 'code' => $this->code()])
            ->assertSessionHasErrorsIn('restore', ['confirmation']);
        $this->assertSame([], $this->tool->restores, 'Nothing is restored before every check passes.');

        $this->post(route('admin.backup-restore.restore'), $base + ['backup_file' => $file, 'passphrase' => 'correct horse battery', 'code' => $this->code()])
            ->assertRedirect(route('admin.backup-restore'))->assertSessionHas('backup_status');

        $this->assertSame([config('database.default')], $this->tool->restores);
        $pre = BackupRun::where('kind', 'pre_restore')->first();
        $this->assertNotNull($pre, 'The copy made before the restore is still listed.');
        Storage::disk('local')->assertExists($pre->path);
        $this->assertStringStartsWith('backups/pre-restore-', $pre->path);
        $this->assertDatabaseHas('audit_logs', ['id' => $later->id, 'action' => 'something_after_the_backup']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup_restored', 'user_account_id' => $admin->id]);
        $this->assertDatabaseHas('backup_runs', ['kind' => 'restore', 'status' => 'completed']);

        // The copy made before the restore can be downloaded again, with the password and a code.
        $this->get(route('admin.backup-restore'))->assertSee('Copy made before a restore')->assertSee('data-stored-action', false);
        $this->post(route('admin.backup-restore.stored', $pre), ['password' => 'password', 'code' => $this->code()])->assertOk()->assertDownload(basename($pre->path));
    }

    public function test_history_rows_that_finished_after_the_backup_keep_their_final_state(): void
    {
        $admin = $this->admin();
        // The download's own history row exists while its dump runs, so the backup holds it as "running".
        $download = BackupRun::create(['kind' => 'download', 'status' => 'running', 'user_id' => $admin->id, 'started_at' => now()]);
        $this->travel(1)->seconds();
        $file = $this->backupFile();
        $this->travel(1)->seconds();
        $download->update(['status' => 'completed', 'finished_at' => now()]);
        $this->travel(2)->hours();
        $this->tool->onRestore = function () use ($download) {
            DB::table('backup_runs')->where('id', '!=', $download->id)->delete();
            DB::table('backup_runs')->where('id', $download->id)->update(['status' => 'running', 'finished_at' => null]);
        };

        $this->actingAs($admin)->post(route('admin.backup-restore.restore'), ['backup_file' => $file, 'passphrase' => 'correct horse battery', 'password' => 'password', 'confirmation' => 'RESTORE', 'code' => $this->code()])
            ->assertSessionHas('backup_status');

        $this->assertSame('completed', $download->fresh()->status, 'A finished download is not shown as running after a restore.');
        $this->assertNotNull($download->fresh()->finished_at);
        $this->assertDatabaseHas('backup_runs', ['kind' => 'restore', 'status' => 'completed']);
    }

    public function test_a_failed_dump_leaves_no_partial_copy_behind(): void
    {
        $work = storage_path('app/backup-work');
        $before = is_dir($work) ? scandir($work) : [];
        $this->tool->failDump = true;

        try {
            app(BackupService::class)->create('correct horse battery');
            $this->fail('The dump failure must reach the caller.');
        } catch (BackupException $e) {
            $this->assertSame('dump_failed', $e->reason);
        }

        $after = is_dir($work) ? scandir($work) : [];
        $this->assertSame([], array_values(array_diff($after, $before)), 'An unencrypted partial dump stays on the server after a failed backup.');
    }

    public function test_a_failed_restore_changes_nothing_and_says_so(): void
    {
        $admin = $this->admin();
        $file = $this->backupFile();
        $this->tool->failRestore = true;
        $this->actingAs($admin)->post(route('admin.backup-restore.restore'), ['backup_file' => $file, 'passphrase' => 'correct horse battery',
            'password' => 'password', 'confirmation' => 'RESTORE', 'code' => $this->code()])
            ->assertSessionHas('backup_error', 'The restore failed and was rolled back. The data is as it was before.');
        $this->assertDatabaseHas('backup_runs', ['kind' => 'restore', 'status' => 'failed', 'failure' => 'restore_failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup_restore_failed']);
    }

    public function test_a_backup_from_a_newer_version_is_refused(): void
    {
        DB::table('migrations')->insert(['migration' => '2099_01_01_000000_future_change', 'batch' => 99]);
        $file = $this->backupFile();
        DB::table('migrations')->where('migration', '2099_01_01_000000_future_change')->delete();

        $this->actingAs($this->admin())->post(route('admin.backup-restore.restore'), ['backup_file' => $file, 'passphrase' => 'correct horse battery',
            'password' => 'password', 'confirmation' => 'RESTORE', 'code' => $this->code()])
            ->assertSessionHasErrorsIn('restore', ['backup_file' => 'This backup comes from a newer version of COMPASS than the one running now. Update COMPASS first.']);
        $this->assertSame([], $this->tool->restores);
        $this->assertSame(0, BackupRun::where('kind', 'pre_restore')->count());
    }

    public function test_automatic_backups_go_to_external_storage_and_follow_the_retention_schedule(): void
    {
        $this->artisan('backups:run')->expectsOutputToContain('Automatic backups are off')->assertSuccessful();

        Storage::fake('r2');
        config(['backup.disk' => 'r2', 'backup.passphrase' => 'nightly backup passphrase']);
        $this->artisan('backups:run')->assertSuccessful();
        $run = BackupRun::where('kind', 'scheduled')->firstOrFail();
        $this->assertSame('completed', $run->status);
        Storage::disk('r2')->assertExists($run->path);
        $this->assertStringStartsWith(BackupCipher::MAGIC, Storage::disk('r2')->get($run->path));

        // Retention: daily copies for 30 days; the first of each week 3 months, month 1 year, year 5 years.
        BackupRun::query()->delete();
        $now = CarbonImmutable::parse('2026-12-08 03:00', 'Asia/Manila');
        $make = function (string $date) {
            $path = 'compass-backups/'.$date.'.cbk';
            Storage::disk('r2')->put($path, 'x');

            return BackupRun::create(['kind' => 'scheduled', 'status' => 'completed', 'disk' => 'r2', 'path' => $path, 'started_at' => CarbonImmutable::parse($date.' 02:00', 'Asia/Manila')]);
        };
        $recent = $make('2026-11-20');                 // 18 days: kept (daily)
        $weekFirst = $make('2026-10-05');              // Monday, first of its week, 64 days: kept (weekly)
        $weekSecond = $make('2026-10-06');             // second of that week: removed
        $monthFirst = $make('2026-03-01');             // first of March: kept (monthly)
        $monthOther = $make('2026-03-10');             // removed
        $yearFirst = $make('2023-01-01');              // first of 2023: kept (yearly)
        $tooOld = $make('2021-01-01');                 // older than 5 years: removed

        $this->assertSame(3, app(BackupService::class)->prune($now));
        foreach ([$recent, $weekFirst, $monthFirst, $yearFirst] as $kept) {
            $this->assertSame('completed', $kept->fresh()->status);
            Storage::disk('r2')->assertExists($kept->path);
        }
        foreach ([$weekSecond, $monthOther, $tooOld] as $gone) {
            $this->assertSame('removed', $gone->fresh()->status);
            Storage::disk('r2')->assertMissing($gone->path);
        }
    }

    public function test_dashboard_summary_reflects_backups(): void
    {
        $this->assertSame('Not configured', app(\App\Services\BackupCatalog::class)->summary());
        BackupRun::create(['kind' => 'download', 'status' => 'completed', 'started_at' => CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Manila')]);
        $this->assertSame('Last backup Dec 1, 2026', app(\App\Services\BackupCatalog::class)->summary());
    }
}

/** Stands in for pg_dump / pg_restore, which the SQLite test database cannot use. */
class FakeDumpTool implements DatabaseDumpTool
{
    public bool $available = true;

    public bool $failRestore = false;

    public bool $failDump = false;

    /** @var list<string> */
    public array $dumps = [];

    /** @var list<string> */
    public array $restores = [];

    public ?\Closure $onRestore = null;

    public function available(): bool
    {
        return $this->available;
    }

    public function dump(string $connection, string $path, array $skipTableData = []): void
    {
        $this->dumps[] = $connection;
        file_put_contents($path, 'FAKE-DUMP:'.$connection.':'.bin2hex(random_bytes(8)));
        if ($this->failDump) {
            throw new BackupException('dump_failed'); // like pg_dump stopping part-way: the partial file is on disk
        }
    }

    public function restore(string $connection, string $path): void
    {
        if ($this->failRestore) {
            throw new BackupException('restore_failed');
        }
        $this->restores[] = $connection;
        if ($this->onRestore) {
            ($this->onRestore)();
        }
    }
}
