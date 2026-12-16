<?php

namespace App\Console\Commands;

use App\Services\StaffAgreement;
use Illuminate\Console\Command;

/** Run on deploy: puts the P-DAF Volunteer Agreement in place only when no agreement text is set yet. */
class StaffAgreementCommand extends Command
{
    protected $signature = 'compass:staff-agreement {--load-default : Load the P-DAF Volunteer Agreement when no agreement text is set}';

    protected $description = 'Show or load the staff confidentiality agreement';

    public function handle(StaffAgreement $agreement): int
    {
        if ($this->option('load-default')) {
            $this->info($agreement->loadDefault()
                ? 'Loaded the P-DAF Volunteer Agreement. Staff accept it at their next page load.'
                : 'An agreement text is already set; it was kept.');

            return self::SUCCESS;
        }
        $this->line($agreement->text() === null ? 'No agreement text is set.' : 'An agreement text is set (version '.substr((string) $agreement->version(), 0, 12).').');

        return self::SUCCESS;
    }
}
