<?php

namespace App\Support;

/**
 * Panel, Dec 23: how long the Helper's observations and reflection should be, with a sample answer written in
 * sentences (not keywords). The same limits are used by the form, its counter and the server check.
 */
final class DocumentationGuide
{
    public const FIELDS = [
        'observations' => [
            'label' => 'Observations',
            'min' => 50,
            'max' => 2000,
            'prompt' => 'Describe what you noticed in full sentences: how the Seeker sounded or wrote, what changed during the session, and anything that worried you.',
            'sample' => 'The Seeker wrote short replies at first and said they had not slept well for a week because of exams. After we talked through their study plan, their replies became longer and they said they felt a little calmer. They did not mention any thoughts of self-harm.',
        ],
        'personal_reflection' => [
            'label' => 'Personal reflection',
            'min' => 100,
            'max' => 2000,
            'prompt' => 'Write in full sentences what went well, what was hard for you, and what you will do differently next time.',
            'sample' => 'I listened without interrupting and summarised the Seeker\'s worries before suggesting anything, which helped them open up. I found it hard to stay patient when the Seeker repeated the same point. Next time I will ask an open question earlier instead of waiting, and I will check how they feel before we end.',
        ],
    ];

    public static function min(string $field): int
    {
        return self::FIELDS[$field]['min'];
    }

    public static function max(string $field): int
    {
        return self::FIELDS[$field]['max'];
    }

    /** Laravel rules for a field; $required adds "required", otherwise the limits apply only when it is filled. */
    public static function rules(string $field, bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'min:'.self::min($field), 'max:'.self::max($field)];
    }

    public static function messages(): array
    {
        $messages = [];
        foreach (self::FIELDS as $field => $guide) {
            $messages[$field.'.min'] = 'Write at least '.$guide['min'].' characters in '.strtolower($guide['label']).', in full sentences.';
            $messages[$field.'.max'] = $guide['label'].' can be at most '.$guide['max'].' characters.';
        }

        return $messages;
    }
}
