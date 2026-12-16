<?php

namespace App\Console\Commands;

use App\Models\Session;
use App\Services\DemoCaseRemoval;
use Illuminate\Console\Command;
use Throwable;

class RemoveDemoCase extends Command
{
    protected $signature = 'compass:remove-demo-case
        {alias=BraveHarbor12 : The Seeker alias}
        {--helper=Rina Alonzo : Remove the emergency sessions this Helper handled}
        {--adviser=Elena Cruz : and the emergencies this Adviser coordinates}
        {--apply : Make the changes (without it, nothing is written)}';

    protected $description = "Preview or remove one Seeker's demo emergency case (sessions, messages, emergency alerts, referrals and their records); the account stays";

    public function handle(DemoCaseRemoval $removal): int
    {
        ['seeker' => $seeker, 'sessions' => $sessions] = $removal->find((string) $this->argument('alias'), (string) $this->option('helper'), (string) $this->option('adviser'));
        if (! $seeker) {
            $this->warn('No Seeker has the alias '.$this->argument('alias').'. Nothing to remove.');

            return self::SUCCESS;
        }
        if ($sessions->isEmpty()) {
            $this->info('No emergency sessions of '.$seeker->generated_alias.' with '.$this->option('helper').' or '.$this->option('adviser').'. Nothing to remove.');

            return self::SUCCESS;
        }

        $this->info(($this->option('apply') ? 'Removing' : 'Preview (dry run, nothing is written):').' demo emergency case of '.$seeker->generated_alias.'. The account and its other sessions stay.');
        $this->table(['Session', 'Status', 'Helper', 'Emergency coordinator', 'Started'], $sessions->map(fn (Session $s) => [
            $s->id, $s->session_status, trim(($s->helper?->first_name ?? '').' '.($s->helper?->last_name ?? '')) ?: '-',
            $s->emergencyAlerts->map(fn ($a) => trim(($a->adviser?->first_name ?? '').' '.($a->adviser?->last_name ?? '')))->filter()->unique()->implode(', ') ?: '-',
            $s->start_time?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '-',
        ])->all());

        try {
            $counts = $this->option('apply') ? $removal->apply($sessions) : $removal->preview($sessions);
        } catch (Throwable $e) {
            // SQL errors can include record data; keep it out of the console.
            report($e);
            $this->error('Nothing was removed: the change stopped and was rolled back. Check the server log.');

            return self::FAILURE;
        }
        ksort($counts);
        $this->table(['Table', 'Records'], collect($counts)->map(fn ($n, $table) => [$table, $n])->values()->all());

        if (! $this->option('apply')) {
            $this->line('Run again with --apply to remove these records.');

            return self::SUCCESS;
        }
        $this->info('Removed '.array_sum($counts).' records. The Helper was released and the removal is recorded in the Audit Logs.');

        return self::SUCCESS;
    }
}
