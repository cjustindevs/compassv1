<?php

namespace App\Support;

/**
 * Self-help guide content kept in one place for the seeder and the upgrade migration: fixes quotes
 * stored as literal backslash-u escapes (\u201C) and adds the guide sections ("In 30 seconds", "Quick
 * self-check", "Myth vs fact") to the seeded articles when they are missing.
 */
class SelfHelpGuideContent
{
    public const ADDITIONS = [
        'Understanding Academic Burnout' => <<<'MD'
## In 30 seconds
Burnout is exhaustion from stress that lasts too long. It is common among students, it is not laziness, and it gets better with rest, support and fewer demands.

## Quick self-check
- I feel tired even after a full night's sleep
- I have stopped caring about classes I used to enjoy
- Small tasks feel huge
- I get headaches or stomach aches on school days
- I feel cut off from friends

Even one of these is worth listening to. Start with one change this week: protect your sleep, drop one commitment, or tell someone you trust how you are doing.

## Myth vs fact
- Myth: Burnout means you are not trying hard enough. | Fact: It usually comes from trying too hard for too long without recovery.
- Myth: Rest is a waste of study time. | Fact: Rest is when your brain recovers and stores what you learned.
- Myth: You just need a weekend off. | Fact: Lasting burnout needs changes to the load, not only a short break.
MD,
        'Managing Social Anxiety' => <<<'MD'
## In 30 seconds
Social anxiety is the fear of being judged by others. You do not have to feel calm to take part. Small, steady steps toward what you avoid make the fear smaller over time.

## Quick self-check
- I avoid speaking up in class even when I know the answer
- I replay conversations for hours afterwards
- I skip events because of who might be there
- My heart races before group work or presentations

You are not alone in this. Pick one small step this week, like asking one question in class, and notice that the feeling rises and then falls.

## Myth vs fact
- Myth: Everyone notices when I am nervous. | Fact: People notice far less than it feels like; they are busy with their own worries.
- Myth: I have to wait until I feel confident. | Fact: Confidence usually comes after doing the thing, not before.
- Myth: Avoiding it keeps me safe. | Fact: Avoiding brings relief now but makes the fear grow later.
MD,
        'Crisis Coping Strategies' => <<<'MD'
## In 30 seconds
In a crisis, focus only on the next few minutes: slow your breathing, get somewhere safe, and reach out to one person. If you might hurt yourself or someone else, call 911 or the NCMH crisis line 1553 now.
MD,
    ];

    public static function upgrade(string $title, string $content): string
    {
        $fixed = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', fn ($m) => mb_convert_encoding(pack('H*', $m[1]), 'UTF-8', 'UCS-2BE'), $content);

        return isset(self::ADDITIONS[$title]) ? self::addMissing($fixed, self::ADDITIONS[$title]) : $fixed;
    }

    /** Inserts each "## Section" that is missing, right after the introduction (the first section). */
    private static function addMissing(string $content, string $additions): string
    {
        $missing = [];
        foreach (preg_split('/(?=^## )/m', trim($additions), -1, PREG_SPLIT_NO_EMPTY) as $section) {
            $heading = strtok(trim($section), "\n");
            if ($heading && stripos($content, $heading) === false) {
                $missing[] = trim($section);
            }
        }
        if (! $missing) {
            return $content;
        }
        $parts = preg_split('/(?=^## )/m', str_replace("\r\n", "\n", trim($content)), -1, PREG_SPLIT_NO_EMPTY);
        if (! $parts) {
            return implode("\n\n", $missing);
        }
        // The first part is the introduction (the resource's own heading and its opening paragraph).
        $intro = array_shift($parts);

        return rtrim(rtrim($intro)."\n\n".implode("\n\n", $missing)."\n\n".implode("\n\n", array_map('rtrim', $parts)));
    }
}
