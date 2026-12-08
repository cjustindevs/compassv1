<?php

namespace App\Console\Commands;

use App\Services\DataRetention;
use Illuminate\Console\Command;

class PurgeExpiredIdentities extends Command
{
    protected $signature = 'identity-vault:purge-expired';
    protected $description = 'Erase expired identity fields while preserving the access audit trail';

    public function handle(DataRetention $retention): int
    {
        $this->info('Expired identity records erased: '.$retention->run('identity_vault'));

        return self::SUCCESS;
    }
}
