<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feedback questions now have five choices each. Every earlier label is still a choice,
 * so saved answers stay as they are; only the stored 1-10 scores are recalculated from
 * each answer's place on the new scale. Rows without all five answers are left alone.
 */
return new class extends Migration
{
    private const OLD_VERSION = 'compass-v4-categorical-1';
    private const NEW_VERSION = 'compass-v5-five-point';

    private const OLD = [
        'helpfulness_score' => ['Very Helpful', 'Helpful', 'Neutral', 'Not Helpful'],
        'comfort_score' => ['Very Comfortable', 'Comfortable', 'Slightly Comfortable', 'Not Comfortable'],
        'feeling_after_score' => ['Better', 'Slightly Better', 'The Same', 'Worse'],
        'understood_score' => ['Yes', 'Somewhat', 'No'],
        'reuse_score' => ['Yes', 'Maybe', 'No'],
    ];

    private const NEW = [
        'helpfulness_score' => ['Very Helpful', 'Helpful', 'Neutral', 'Not Very Helpful', 'Not Helpful'],
        'comfort_score' => ['Very Comfortable', 'Comfortable', 'Slightly Comfortable', 'Slightly Uncomfortable', 'Not Comfortable'],
        'feeling_after_score' => ['Better', 'Slightly Better', 'The Same', 'Slightly Worse', 'Worse'],
        'understood_score' => ['Yes', 'Mostly', 'Somewhat', 'A Little', 'No'],
        'reuse_score' => ['Yes', 'Probably', 'Maybe', 'Probably Not', 'No'],
    ];

    public function up(): void
    {
        $this->rescore(self::OLD_VERSION, self::NEW_VERSION, self::NEW);
    }

    public function down(): void
    {
        $this->rescore(self::NEW_VERSION, self::OLD_VERSION, self::OLD);
    }

    /** Recalculate the 1-10 scores (first choice 10, last choice 1) for rows whose answers all fit $options. */
    private function rescore(string $from, string $to, array $options): void
    {
        DB::table('help_seeker_evaluations')->where('instrument_version', $from)->whereNotNull('answers')
            ->orderBy('id')->chunkById(200, function ($rows) use ($to, $options) {
                foreach ($rows as $row) {
                    $answers = is_array($row->answers) ? $row->answers : json_decode((string) $row->answers, true);
                    if (! is_array($answers)) {
                        continue;
                    }
                    $scores = [];
                    foreach ($options as $field => $values) {
                        $index = array_search($answers[$field] ?? null, $values, true);
                        if ($index === false) {
                            continue 2;
                        }
                        $scores[$field] = (int) round(10 - 9 * $index / (count($values) - 1));
                    }
                    DB::table('help_seeker_evaluations')->where('id', $row->id)->update($scores + [
                        'overall_score' => round(array_sum($scores) / count($scores), 1),
                        'instrument_version' => $to,
                    ]);
                }
            });
    }
};
