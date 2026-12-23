<?php

namespace App\Services;

use App\Models\HelperCompetencyHistory;
use Illuminate\Support\Collection;

/**
 * Panel, Dec 23: a Helper's competency is shown as the average of all their evaluations and the latest one,
 * each labelled, on the 1-5 scale. Matching uses the average (falling back to the current score when a Helper
 * has no evaluation yet).
 */
class CompetencySummary
{
    /** @return Collection<int, array{average: float, latest: float, count: int}> keyed by helper id */
    public function forHelpers(iterable $helperIds): Collection
    {
        $ids = collect($helperIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return HelperCompetencyHistory::whereIn('helper_id', $ids)->whereNotNull('overall_score')
            ->orderBy('evaluation_date')->orderBy('id')->get(['id', 'helper_id', 'overall_score', 'evaluation_date'])
            ->groupBy('helper_id')
            ->map(function (Collection $rows) {
                $scores = $rows->map(fn ($row) => $this->normalize((float) $row->overall_score));

                return ['average' => round($scores->avg(), 2), 'latest' => round($scores->last(), 2), 'count' => $scores->count()];
            });
    }

    public function forHelper(int $helperId): ?array
    {
        return $this->forHelpers([$helperId])->get($helperId);
    }

    private function normalize(float $score): float
    {
        return $score > 5 ? $score / 20 : $score;
    }
}
