<?php

namespace App\Console\Commands;

use App\Services\DemoCleanup;
use Illuminate\Console\Command;
use Throwable;

class CleanupDemoData extends Command
{
    protected $signature = 'compass:demo-cleanup {--apply : Make the changes (without it, nothing is written)}';

    protected $description = 'After the defense: preview or remove the defense demo batch and deactivate demo/test accounts';

    public function handle(DemoCleanup $cleanup): int
    {
        $preview = $cleanup->preview();
        $this->info($this->option('apply') ? 'Demo cleanup' : 'Demo cleanup preview (dry run). Nothing is written.');

        $this->line('Defense demo records to remove:');
        if ($preview['batch'] === []) {
            $this->line('  none');
        } else {
            $this->table(['Table', 'Records'], collect($preview['batch'])->map(fn ($n, $table) => [$table, $n])->values()->all());
        }

        $this->line('Demo/test accounts to deactivate (password replaced, signed out, records kept): '.$preview['accounts']->count());
        if ($preview['accounts']->isNotEmpty()) {
            $this->table(['Role', 'Email'], $preview['accounts']->map(fn ($u) => [$u->role, $u->email])->all());
        }
        if (! $cleanup->adminRemains()) {
            $this->warn('Every active Administrator is a demo account. Create your own Administrator account before applying.');
        }

        if (! $this->option('apply')) {
            $this->line('Run again with --apply to make these changes.');

            return self::SUCCESS;
        }

        try {
            $result = $cleanup->apply();
        } catch (Throwable $e) {
            report($e);
            $this->error(str_contains($e->getMessage(), 'Administrator') ? $e->getMessage() : 'Cleanup stopped and nothing was changed. Check the server log.');

            return self::FAILURE;
        }
        $this->info('Removed '.array_sum($result['batch']).' demo records and deactivated '.$result['accounts'].' accounts. Recorded in the Audit Logs.');

        return self::SUCCESS;
    }
}
