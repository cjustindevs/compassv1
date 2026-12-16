<?php
namespace App\Services;
class EvaluationInstrument {
    public const COMMENTS_MAX_LENGTH = 500;
    // Store categorical answers as authoritative. Legacy numeric columns use a documented
    // evenly spaced 1-10 reporting scale; these are experience ratings, never clinical scores.
    // Every question has five choices, best first: the first is 5 on the 1-5 scale, the last is 1.
    // The earlier 3- and 4-choice labels are all kept, so older answers still read correctly.
    public const VERSION = 'compass-v5-five-point';
    public const OPTIONS = [
        'helpfulness_score'=>['Very Helpful','Helpful','Neutral','Not Very Helpful','Not Helpful'],
        'comfort_score'=>['Very Comfortable','Comfortable','Slightly Comfortable','Slightly Uncomfortable','Not Comfortable'],
        'feeling_after_score'=>['Better','Slightly Better','The Same','Slightly Worse','Worse'],
        'understood_score'=>['Yes','Mostly','Somewhat','A Little','No'],
        'reuse_score'=>['Yes','Probably','Maybe','Probably Not','No'],
    ];
    public const LABELS = ['helpfulness_score'=>'How helpful was the listener during your session?', 'comfort_score'=>'How comfortable did you feel during the conversation?', 'feeling_after_score'=>'How do you feel after the session?', 'understood_score'=>'Did you feel that the listener understood you?', 'reuse_score'=>'Would you use this service again?'];
    public static function rules(): array {
        $rules=[]; foreach(self::OPTIONS as $key=>$values) $rules[$key]=['required',\Illuminate\Validation\Rule::in($values)]; return $rules;
    }
    /**
     * One answer on the 1–5 display scale, evenly spaced like scores() (first option = 5,
     * last option = 1). Null when the answer is not one of the instrument's options.
     */
    /** The answer's point on the 1-5 scale, or null when it is not one of the choices. */
    public static function points(string $key, ?string $answer): ?int {
        $values = self::OPTIONS[$key] ?? [];
        $index = $answer === null ? false : array_search($answer, $values, true);
        return $index === false ? null : count($values) - $index;
    }
    public static function scale(string $key, ?string $answer): ?float {
        $values = self::OPTIONS[$key] ?? null;
        if (!$values || $answer === null || ($index = array_search($answer, $values, true)) === false) return null;
        return round(5 - 4 * $index / (count($values) - 1), 2);
    }
    /**
     * The session's rating: the plain average of the five answers' points (5 for the best choice,
     * 1 for the last), saved on the 1-10 storage scale so AdviserAnalytics::rating() shows exactly
     * that average. Null when any answer is not one of the choices.
     */
    public static function overall(array $answers): ?float {
        $points = [];
        foreach (array_keys(self::OPTIONS) as $key) {
            $point = self::points($key, is_string($answers[$key] ?? null) ? $answers[$key] : null);
            if ($point === null) return null;
            $points[] = $point;
        }
        return round(1 + (array_sum($points) / count($points) - 1) * 9 / 4, 2);
    }
    public static function scores(array $answers): array {
        $scores=[]; foreach(self::OPTIONS as $key=>$values) $scores[$key]=(int)round(10 - 9 * array_search($answers[$key],$values,true)/(count($values)-1)); return $scores;
    }
}
