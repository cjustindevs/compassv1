<?php

namespace App\Console\Commands;

use App\Services\ShowcaseData;
use Illuminate\Console\Command;
use Throwable;

class ShowcaseDataCommand extends Command
{
    protected $signature = 'compass:showcase {action=preview : preview, apply or remove}';

    protected $description = 'Add or remove a realistic, fictional three-month history (sessions, reports, ratings, referrals, identity vault records)';

    public function handle(ShowcaseData $data): int
    {
        try {
            return match ($this->argument('action')) {
                'apply' => $this->apply($data),
                'remove' => $this->remove($data),
                default => $this->preview($data),
            };
        } catch (Throwable $error) {
            // SQL errors can include bindings; keep startup logs free of record data.
            $this->error('Showcase data could not be changed. Nothing partial was saved to the main database. Check database access and current migrations.');
            report($error);

            return self::FAILURE;
        }
    }

    private function preview(ShowcaseData $data): int
    {
        $this->info('Preview only: '.ShowcaseData::BATCH);
        $this->line('About '.ShowcaseData::SESSIONS.' finished chat and voice sessions over '.ShowcaseData::DAYS.' days, '.ShowcaseData::CANCELLED.' cancelled requests, '
            .count(ShowcaseData::SEEKERS).' extra Seekers, reports, ratings, Adviser evaluations, referrals, resolved emergencies, duty days and identity-vault records.');
        $this->line('Plus '.count(ShowcaseData::TEAM).' Helpers supervised by Paolo Reyes with about '.ShowcaseData::TEAM_SESSIONS.' finished sessions, added once while he has no active Helper.');
        $this->line('Plus report history: '.count(ShowcaseData::PROFESSIONAL_CASES).' referrals for every active Professional, and two Helpers with finished sessions for each Adviser who has none ('
            .implode(', ', array_keys(ShowcaseData::REPORT_TEAMS)).'), added once.');
        $this->line('Plus practice records: time in and time out for every past duty (a few Late, Left early and Absent), Moderator verification, '
            .'semester pairings of up to '.\App\Models\ModeratorPairing::MAX_HELPERS.' Helpers per Moderator with a guidance note, fuller observations and reflections, and closed reviews, added once.');
        $this->line($data->existing() ? 'This batch is already present. Use remove to take it out.' : 'Nothing written. Use apply to add it.');

        return self::SUCCESS;
    }

    private function apply(ShowcaseData $data): int
    {
        $result = $data->import();
        $this->info($result['created'] ? 'Showcase history added: '.ShowcaseData::BATCH : 'Showcase history already present; skipped.');
        $this->table(['Table', 'Records'], collect($result['counts'])->map(fn ($count, $table) => [$table, $count])->values()->all());
        $team = $result['team'] ?? ['created' => false, 'counts' => []];
        if ($team['created']) {
            $this->info('Paolo Reyes\'s Helpers and their session history added.');
            $this->table(['Table', 'Records'], collect($team['counts'])->map(fn ($count, $table) => [$table, $count])->values()->all());
        } else {
            $this->line($data->teamExisting() ? 'Paolo Reyes\'s Helpers already present; skipped.' : 'Paolo Reyes\'s Helpers not added (he is missing, inactive, or already supervises active Helpers).');
        }

        $reports = $result['reports'] ?? ['created' => false, 'counts' => []];
        if ($reports['created']) {
            $this->info('Report history added for Professionals and Advisers.');
            $this->table(['Table', 'Records'], collect($reports['counts'])->map(fn ($count, $table) => [$table, $count])->values()->all());
        } else {
            $this->line($data->reportsExisting() ? 'Report history already present; skipped.' : 'Report history not added (no active Professionals, Seekers or Helpers).');
        }

        $practice = $result['practice'] ?? ['created' => false, 'counts' => []];
        if ($practice['created']) {
            $this->info('Attendance, Moderator pairings, fuller notes and closed reviews added.');
            $this->table(['Table', 'Records'], collect($practice['counts'])->map(fn ($count, $table) => [$table, $count])->values()->all());
        } else {
            $this->line($data->practiceExisting() ? 'Practice records already present; skipped.' : 'Practice records not added (no showcase history or no active Moderator).');
        }

        return self::SUCCESS;
    }

    private function remove(ShowcaseData $data): int
    {
        $removed = $data->remove();
        $this->info($removed ? 'Showcase history removed; its accounts were deactivated.' : 'No showcase history to remove.');

        return self::SUCCESS;
    }
}
