<?php

namespace App\Console\Commands;

use App\Services\DataRetention;
use Illuminate\Console\Command;

class RunDataRetention extends Command
{
    protected $signature = 'retention:run {rules?* : Rule keys to run; every rule when left out}';
    protected $description = 'Remove records past their keeping period (Admin > Data Retention)';

    public function handle(DataRetention $retention): int
    {
        $known = array_keys($retention->definitions());
        $rules = $this->argument('rules') ?: $known;
        $failed = false;
        foreach ($rules as $rule) {
            if (! in_array($rule, $known, true)) {
                $this->warn("Skipped {$rule}: not a rule here. Rules: ".implode(', ', $known).'.');

                continue;
            }
            try {
                $this->info($retention->definitions()[$rule]['label'].': removed '.$retention->run($rule).'.');
            } catch (\Throwable $e) {
                report($e);
                $this->error($retention->definitions()[$rule]['label'].': could not run.');
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
