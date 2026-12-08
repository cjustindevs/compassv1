<?php

namespace App\Console\Commands;

use App\Services\AvailabilityHistory;
use Illuminate\Console\Command;

class RecordHealthSample extends Command
{
    protected $signature = 'health:sample';
    protected $description = 'Record one availability check for System Health (runs every 5 minutes)';

    public function handle(AvailabilityHistory $history): int
    {
        $this->info('Recorded: '.$history->record());

        return self::SUCCESS;
    }
}
