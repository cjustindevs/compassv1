<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Seeker's session rating is now the plain average of the five answers' points
 * (5 for the best choice down to 1 for the last). overall_score keeps its 1-10 storage
 * scale and gains a second decimal, so every 1-5 display shows that average exactly.
 * Rows whose saved answers are not all on the five-choice form are left alone.
 */
return new class extends Migration
{
    private const VERSION = 'compass-v5-five-point';

    private const OPTIONS = [
        'helpfulness_score' => ['Very Helpful', 'Helpful', 'Neutral', 'Not Very Helpful', 'Not Helpful'],
        'comfort_score' => ['Very Comfortable', 'Comfortable', 'Slightly Comfortable', 'Slightly Uncomfortable', 'Not Comfortable'],
        'feeling_after_score' => ['Better', 'Slightly Better', 'The Same', 'Slightly Worse', 'Worse'],
        'understood_score' => ['Yes', 'Mostly', 'Somewhat', 'A Little', 'No'],
        'reuse_score' => ['Yes', 'Probably', 'Maybe', 'Probably Not', 'No'],
    ];

    public function up(): void
    {
        Schema::table('help_seeker_evaluations', fn (Blueprint $t) => $t->decimal('overall_score', 4, 2)->nullable()->change());
        $this->recalculate(fn (array $indexes) => round(1 + (array_sum(array_map(fn ($i) => 5 - $i, $indexes)) / count($indexes) - 1) * 9 / 4, 2));
    }

    public function down(): void
    {
        $this->recalculate(fn (array $indexes) => round(array_sum(array_map(fn ($i) => (int) round(10 - 9 * $i / 4), $indexes)) / count($indexes), 1));
        Schema::table('help_seeker_evaluations', fn (Blueprint $t) => $t->decimal('overall_score', 3, 1)->nullable()->change());
    }

    /** Set overall_score from each row's answers; $overall receives the choice positions (0 = best). */
    private function recalculate(callable $overall): void
    {
        DB::table('help_seeker_evaluations')->where('instrument_version', self::VERSION)->whereNotNull('answers')
            ->orderBy('id')->chunkById(200, function ($rows) use ($overall) {
                foreach ($rows as $row) {
                    $answers = is_array($row->answers) ? $row->answers : json_decode((string) $row->answers, true);
                    if (! is_array($answers)) {
                        continue;
                    }
                    $indexes = [];
                    foreach (self::OPTIONS as $field => $values) {
                        $index = array_search($answers[$field] ?? null, $values, true);
                        if ($index === false) {
                            continue 2;
                        }
                        $indexes[] = $index;
                    }
                    DB::table('help_seeker_evaluations')->where('id', $row->id)->update(['overall_score' => $overall($indexes)]);
                }
            });
    }
};
