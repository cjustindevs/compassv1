<?php

namespace App\Services;

use App\Models\BackupRun;
use App\Services\Backup\BackupService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What Admin > Backup & Restore shows: whether backups can run, and the recorded runs. */
class BackupCatalog
{
    public function __construct(private BackupService $backups) {}

    /** @return Collection<int, BackupRun> */
    public function runs(int $limit = 30): Collection
    {
        if (! Schema::hasTable('backup_runs')) {
            return collect();
        }

        return BackupRun::with('user:id,name')->latest('started_at')->latest('id')->limit($limit)->get();
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $runs = Schema::hasTable('backup_runs');

        return [
            'tools' => $this->backups->toolsAvailable(),
            'automatic' => $this->backups->automaticConfigured(),
            'disk' => config('backup.disk'),
            'passphraseOk' => $this->backups->automaticPassphraseValid(),
            'lastAutomatic' => $runs ? BackupRun::where('kind', 'scheduled')->latest('started_at')->first() : null,
            'lastBackup' => $runs ? BackupRun::whereIn('kind', ['scheduled', 'download', 'pre_restore'])->where('status', 'completed')->latest('started_at')->first() : null,
        ];
    }

    /** Short line for the Admin dashboard. */
    public function summary(): string
    {
        $last = Schema::hasTable('backup_runs')
            ? BackupRun::whereIn('kind', ['scheduled', 'download', 'pre_restore'])->where('status', 'completed')->latest('started_at')->first()
            : null;
        if ($last) {
            return 'Last backup '.$last->started_at->timezone('Asia/Manila')->format('M j, Y');
        }

        return $this->backups->automaticConfigured() ? 'No backup yet' : 'Not configured';
    }
}
