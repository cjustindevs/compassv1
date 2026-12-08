<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'backups:run {--prune-only : Only apply the retention schedule}';

    protected $description = 'Save an encrypted backup to external storage (BACKUP_DISK) and remove copies past the retention schedule';

    public function handle(BackupService $backups): int
    {
        if (blank(config('backup.disk'))) {
            $this->info('Automatic backups are off: BACKUP_DISK is not set.');

            return self::SUCCESS;
        }
        if ($this->option('prune-only')) {
            $this->info('Removed '.$backups->prune().' backups past the retention schedule.');

            return self::SUCCESS;
        }
        try {
            $run = $backups->runAutomatic();
        } catch (BackupException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Saved '.$run->path.' ('.number_format((int) $run->size_bytes).' bytes).');

        return self::SUCCESS;
    }
}
