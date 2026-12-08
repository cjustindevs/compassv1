<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackupRun;
use App\Services\AuditLogger;
use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use App\Services\BackupCatalog;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Admin > Backup & Restore. Downloading every record and replacing every record are the two most
 * sensitive actions in COMPASS, so both ask for the Administrator's password and two-factor code
 * again, and both are written to the Audit Logs.
 */
class BackupRestoreController extends Controller
{
    public function __invoke(Request $request, BackupCatalog $catalog): View
    {
        $loadFailed = false;
        try {
            $status = $catalog->status();
            $runs = $catalog->runs();
        } catch (Throwable $exception) {
            report($exception);
            $loadFailed = true;
            $status = ['tools' => false, 'automatic' => false, 'disk' => null, 'passphraseOk' => false, 'lastAutomatic' => null, 'lastBackup' => null];
            $runs = collect();
        }

        return view('admin.backup-restore.index', [
            'admin' => $request->user(),
            'status' => $status,
            'runs' => $runs,
            'loadFailed' => $loadFailed,
            'needsCode' => $request->user()->hasTwoFactor(),
            'maxUploadMb' => (int) config('backup.max_upload_mb'),
        ]);
    }

    public function download(Request $request, BackupService $backups, AuditLogger $audit): Response
    {
        $data = $this->confirm($request, 'download', [
            'passphrase' => ['required', 'string', 'min:12', 'max:200', 'confirmed'],
        ], ['passphrase.min' => 'Use a passphrase of at least 12 characters.', 'passphrase.confirmed' => 'The two passphrases do not match.']);

        $run = BackupRun::create(['kind' => 'download', 'status' => 'running', 'user_id' => $request->user()->id, 'started_at' => now()]);
        try {
            $created = $backups->create($data['passphrase']);
        } catch (Throwable $e) {
            report($e);
            $reason = $e instanceof BackupException ? $e->reason : 'unexpected';
            $run->update(['status' => 'failed', 'failure' => $reason, 'finished_at' => now()]);
            $audit->record($request->user(), 'backup_download_failed', 'backups', 'Backup download failed: '.$reason.'.', $request);

            return redirect()->route('admin.backup-restore')->with('backup_error', $e instanceof BackupException ? $e->getMessage() : 'The backup stopped with an unexpected error. Nothing was changed.');
        }
        $run->update(['status' => 'completed', 'size_bytes' => $created['bytes'], 'finished_at' => now(),
            'details' => ['parts' => array_column($created['manifest']['parts'], 'name')]]);
        $audit->record($request->user(), 'backup_downloaded', 'backups', 'Encrypted backup downloaded ('.number_format($created['bytes']).' bytes).', $request);

        return response()->download($created['path'], $created['name'], ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store'])
            ->deleteFileAfterSend();
    }

    public function downloadStored(Request $request, BackupRun $run, AuditLogger $audit): Response
    {
        abort_unless($run->isStoredFile(), 404);
        $this->confirm($request, 'stored');
        try {
            $disk = Storage::disk($run->disk);
            abort_unless($disk->exists($run->path), 404);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.backup-restore')->with('backup_error', 'That backup file could not be reached on its storage.');
        }
        $audit->record($request->user(), 'backup_file_downloaded', 'backups', 'Stored backup downloaded: '.basename($run->path).'.', $request);

        return $disk->download($run->path, basename($run->path), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    public function restore(Request $request, BackupService $backups, AuditLogger $audit): RedirectResponse
    {
        $data = $this->confirm($request, 'restore', [
            'backup_file' => ['required', 'file', 'max:'.((int) config('backup.max_upload_mb') * 1024)],
            'passphrase' => ['required', 'string', 'max:200'],
            'confirmation' => ['required', 'in:RESTORE'],
        ], ['backup_file.required' => 'Choose the backup file (.cbk) to restore.', 'backup_file.max' => 'The file is larger than '.config('backup.max_upload_mb').' MB.',
            'confirmation.in' => 'Type RESTORE in capital letters.']);

        $run = BackupRun::create(['kind' => 'restore', 'status' => 'running', 'user_id' => $request->user()->id, 'started_at' => now(),
            'details' => ['file' => mb_substr($request->file('backup_file')->getClientOriginalName(), 0, 120)]]);
        $opened = null;
        try {
            $opened = $backups->open($request->file('backup_file')->getRealPath(), $data['passphrase']);
            $result = $backups->restore($opened, $data['passphrase'], $request->user());
        } catch (Throwable $e) {
            report($e);
            $reason = $e instanceof BackupException ? $e->reason : 'unexpected';
            // If the data was replaced, this table was too, so the row may be gone; write it again.
            BackupRun::updateOrCreate(['id' => $run->id], $run->only(['kind', 'user_id', 'started_at', 'details']) + ['status' => 'failed', 'failure' => $reason, 'finished_at' => now()]);
            $audit->record($request->user(), 'backup_restore_failed', 'backups', 'Restore failed: '.$reason.'.', $request);
            if (in_array($reason, ['wrong_passphrase', 'not_a_backup', 'damaged', 'newer_version'], true)) {
                throw ValidationException::withMessages(['backup_file' => $e->getMessage()])->errorBag('restore');
            }

            return redirect()->route('admin.backup-restore')->with('backup_error', $e instanceof BackupException ? $e->getMessage()
                : 'The restore stopped with an unexpected error. Check System Health and the server log before using COMPASS.');
        } finally {
            if ($opened) {
                $backups->cleanup($opened['dir']);
            }
        }

        // The sessions table starts empty after a restore; write this session back so the
        // Administrator stays signed in (everyone else signs in again).
        $handler = $request->session()->getHandler();
        if ($handler instanceof \Illuminate\Session\DatabaseSessionHandler) {
            $handler->setExists(false);
        }
        $from = \Carbon\CarbonImmutable::parse($opened['manifest']['created_at'])->timezone('Asia/Manila')->format('M j, Y g:i A');
        BackupRun::updateOrCreate(['id' => $run->id], $run->only(['kind', 'user_id', 'started_at']) + ['status' => 'completed', 'finished_at' => now(),
            'details' => ($run->details ?? []) + ['backup_from' => $opened['manifest']['created_at'], 'updates_applied' => $result['updates'], 'saved_before_restore' => basename($result['pre_restore']->path)]]);
        $audit->record($request->user(), 'backup_restored', 'backups', 'Data restored from the backup of '.$from.' PHT. A copy of the data before the restore was saved as '.basename($result['pre_restore']->path).'.', $request);

        return redirect()->route('admin.backup-restore')->with('backup_status',
            'Restored the backup from '.$from.' PHT.'.($result['updates'] ? ' '.$result['updates'].' later '.($result['updates'] === 1 ? 'update was' : 'updates were').' applied on top.' : '')
            .' The data from just before the restore is saved in the history below.');
    }

    /**
     * Asks for the password and, when set up, the two-factor code again.
     *
     * @return array<string, mixed>
     */
    private function confirm(Request $request, string $bag, array $rules = [], array $messages = []): array
    {
        $user = $request->user();
        $data = $request->validateWithBag($bag, $rules + [
            'password' => ['required', 'string', 'current_password:web'],
            'code' => [$user->hasTwoFactor() ? 'required' : 'nullable', 'string', 'max:20'],
        ], $messages + ['password.current_password' => 'The password is incorrect.', 'code.required' => 'Enter the 6-digit code from your authenticator app.']);
        if ($user->hasTwoFactor() && ! app(TwoFactorService::class)->verify($user->two_factor_secret, (string) $data['code'], $user->id)) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Wait for the next code and try again.'])->errorBag($bag);
        }

        return $data;
    }
}
