<?php

namespace App\Services;

use App\Http\Controllers\SelfHelpController;
use App\Models\SelfHelpResource;
use Illuminate\Support\Str;

/**
 * Self-help resources are shown in the format that fits them instead of one slide reader:
 *  - breathing   paced breathing player (Box, 4-7-8, Calm) with a length and a growing circle
 *  - grounding   5-4-3-2-1 walk-through, one sense at a time
 *  - relaxation  muscle relaxation timer: tense, release, next group
 *  - guided      timed guided practice (meditations) with spoken cues
 *  - checklist   a checklist that is ticked off and saved
 *  - guide       readable guide: "In 30 seconds", quick self-check, sections, myth vs fact, try this now
 *  - steps       anything else keeps the step-by-step reader
 *
 * Content stays Markdown: "## Heading" sections, "- " and "1. " lists. Guides also understand
 * "## In 30 seconds", "## Quick self-check" (list + a tip paragraph) and "## Myth vs fact"
 * ("Myth: ... | Fact: ..." lines), so Advisers can write the same format.
 */
class SelfHelpExperience
{
    public const FORMATS = ['breathing', 'grounding', 'relaxation', 'guided', 'checklist', 'guide', 'steps'];

    public function format(SelfHelpResource $resource, ?string $sectionKey = null): string
    {
        $sectionKey ??= app(SelfHelpController::class)->sectionKeyFor($resource);
        $text = Str::lower($resource->title.' '.implode(' ', $resource->tags_list ?? []));

        return match (true) {
            $sectionKey === 'breathing' => 'breathing',
            $sectionKey === 'grounding' => 'grounding',
            Str::contains($text, 'muscle relaxation') => 'relaxation',
            $resource->category === 'meditation' => 'guided',
            Str::contains($text, 'checklist') => 'checklist',
            $resource->category === 'article' => 'guide',
            default => 'steps',
        };
    }

    /**
     * Sections: [title, paragraphs[], items[], ordered]. A first section named like the resource
     * itself is its introduction.
     */
    public function sections(?string $content): array
    {
        $content = $this->clean((string) $content);
        $sections = [];
        foreach (preg_split('/\n\s*\n/', $content) as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $lines = preg_split('/\n/', $block);
            if (str_starts_with($lines[0], '## ')) {
                $title = preg_replace('/^step\s*\d+\s*[:.\x{2013}\x{2014}-]\s*/iu', '', trim(Str::after(array_shift($lines), '## ')));
                $sections[] = ['title' => $title, 'paragraphs' => [], 'items' => [], 'ordered' => false];
            } elseif (! $sections) {
                $sections[] = ['title' => '', 'paragraphs' => [], 'items' => [], 'ordered' => false];
            }
            $current = &$sections[count($sections) - 1];
            $paragraph = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if (preg_match('/^(?:[-*\x{2022}]|\d+[.)])\s+(.+)$/u', $line, $m)) {
                    $current['items'][] = trim($m[1]);
                    $current['ordered'] = $current['ordered'] || (bool) preg_match('/^\d/', $line);
                } elseif ($line !== '') {
                    $paragraph[] = $line;
                }
            }
            if ($paragraph) {
                $current['paragraphs'][] = implode("\n", $paragraph);
            }
            unset($current);
        }

        return $sections;
    }

    /** Guide parts: summary, self-check, myths, body sections. */
    public function guide(SelfHelpResource $resource): array
    {
        $sections = $this->sections($resource->content);
        $intro = null;
        if ($sections && (Str::lower($sections[0]['title']) === Str::lower($resource->title) || $sections[0]['title'] === '')) {
            $intro = array_shift($sections);
        }
        $summary = null;
        $check = null;
        $myths = [];
        $body = [];
        foreach ($sections as $section) {
            $key = Str::lower($section['title']);
            if ($key === 'in 30 seconds') {
                $summary = implode(' ', $section['paragraphs']);
            } elseif ($key === 'quick self-check') {
                $check = ['items' => $section['items'], 'tip' => implode("\n\n", $section['paragraphs'])];
            } elseif ($key === 'myth vs fact') {
                foreach (array_merge($section['items'], $section['paragraphs']) as $line) {
                    if (preg_match('/^Myth:\s*(.+?)\s*\|\s*Fact:\s*(.+)$/iu', $line, $m)) {
                        $myths[] = ['myth' => $m[1], 'fact' => $m[2]];
                    }
                }
            } else {
                $body[] = $section;
            }
        }

        return [
            'summary' => $summary ?? ($intro['paragraphs'][0] ?? $resource->description),
            'intro' => $summary ? ($intro['paragraphs'][0] ?? null) : null,
            'check' => $check && $check['items'] ? $check : null,
            'myths' => $myths,
            'sections' => $body,
        ];
    }

    /** Settings the interactive tools need, read from the resource's own content where possible. */
    public function toolConfig(SelfHelpResource $resource, string $format): array
    {
        $sections = $this->sections($resource->content);
        $text = $this->clean((string) $resource->content);

        return match ($format) {
            'breathing' => [
                'patterns' => [
                    ['key' => 'box', 'label' => 'Box', 'detail' => '4-4-4-4', 'phases' => [['Breathe in', 4, 'in'], ['Hold', 4, 'hold'], ['Breathe out', 4, 'out'], ['Hold', 4, 'rest']]],
                    ['key' => 'relax', 'label' => 'Relax', 'detail' => '4-7-8', 'phases' => [['Breathe in', 4, 'in'], ['Hold', 7, 'hold'], ['Breathe out', 8, 'out']]],
                    ['key' => 'calm', 'label' => 'Calm', 'detail' => '4-6', 'phases' => [['Breathe in', 4, 'in'], ['Breathe out', 6, 'out']]],
                ],
                'pattern' => Str::contains($text, '4-7-8') ? 'relax' : 'box',
                'minutes' => [1, 3, 5],
            ],
            'grounding' => ['senses' => $this->senses($text)],
            'relaxation' => $this->relaxation($sections, $text),
            'guided' => $this->cues($sections, $resource),
            'checklist' => ['groups' => collect($sections)->filter(fn ($s) => $s['items'])->map(fn ($s) => ['title' => $s['title'], 'items' => $s['items']])->values()->all(),
                'note' => collect($sections)->first(fn ($s) => ! $s['items'] && Str::lower($s['title']) !== Str::lower($resource->title))['paragraphs'][0] ?? null],
            default => [],
        };
    }

    /**
     * "What do you need right now?": each need suggests up to two published resources, chosen by
     * format and topic so new resources are picked up automatically.
     *
     * @return array<int, array{key: string, label: string, resources: \Illuminate\Support\Collection}>
     */
    public function needs($resources): array
    {
        $controller = app(SelfHelpController::class);
        $pick = fn (string $format, ?string $section = null, ?string $titleHas = null) => $resources->first(fn ($r) => $this->format($r) === $format
            && ($section === null || $controller->sectionKeyFor($r) === $section)
            && ($titleHas === null || Str::contains(Str::lower($r->title), $titleHas)));
        $needs = [
            ['key' => 'anxious', 'label' => 'Anxious or panicky', 'resources' => [$pick('breathing'), $pick('grounding')]],
            ['key' => 'sleep', 'label' => "Can't sleep", 'resources' => [$pick('guided', null, 'body scan'), $pick('checklist', 'sleep')]],
            ['key' => 'stressed', 'label' => 'Stressed or tense', 'resources' => [$pick('relaxation'), $pick('guide', 'stress')]],
            ['key' => 'overwhelmed', 'label' => 'Overwhelmed', 'resources' => [$pick('guide', 'coping'), $pick('breathing')]],
            ['key' => 'people', 'label' => 'Nervous around people', 'resources' => [$pick('guide', 'anxiety'), $pick('grounding')]],
            ['key' => 'start', 'label' => 'A better start to the day', 'resources' => [$pick('guided', null, 'morning'), $pick('breathing')]],
        ];

        return collect($needs)->map(fn ($need) => ['key' => $need['key'], 'label' => $need['label'], 'resources' => collect($need['resources'])->filter()->unique('id')->values()])
            ->filter(fn ($need) => $need['resources']->isNotEmpty())->values()->all();
    }

    /** "Try this now": the interactive tool that suits a guide's topic. */
    public function companion(SelfHelpResource $resource, string $sectionKey): ?SelfHelpResource
    {
        $wanted = match ($sectionKey) {
            'sleep' => 'guided',
            'coping' => 'grounding',
            'stress' => 'relaxation',
            default => 'breathing',
        };

        return SelfHelpResource::published()->whereKeyNot($resource->id)->get()
            ->first(fn ($r) => $this->format($r) === $wanted && ($wanted !== 'guided' || Str::contains(Str::lower($r->title), $sectionKey === 'sleep' ? 'body scan' : '')));
    }

    /** Fixes Markdown that was stored with literal “-style escapes. */
    public function clean(string $content): string
    {
        return preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', fn ($m) => mb_convert_encoding(pack('H*', $m[1]), 'UTF-8', 'UCS-2BE'), str_replace("\r\n", "\n", $content));
    }

    private function senses(string $text): array
    {
        $meta = [
            'see' => ['icon' => 'eye', 'hint' => 'Look around slowly. Colors, shapes, small details.'],
            'touch' => ['icon' => 'hand', 'hint' => 'Notice texture and temperature: your clothes, the chair, the floor.'],
            'hear' => ['icon' => 'microphone', 'hint' => 'Listen for sounds near and far.'],
            'smell' => ['icon' => 'wind', 'hint' => 'Breathe in. If nothing is nearby, think of a favourite scent.'],
            'taste' => ['icon' => 'water', 'hint' => 'Sip some water, or notice the taste in your mouth.'],
        ];
        $found = [];
        if (preg_match_all('/(\d)\s+things?\s+you\s+can\s+(see|touch|hear|smell|taste)/i', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $found[Str::lower($match[2])] = (int) $match[1];
            }
        }
        $defaults = ['see' => 5, 'touch' => 4, 'hear' => 3, 'smell' => 2, 'taste' => 1];

        return collect($defaults)->map(fn ($count, $sense) => ['sense' => $sense, 'count' => $found[$sense] ?? $count] + $meta[$sense])->values()->all();
    }

    private function relaxation(array $sections, string $text): array
    {
        $tense = preg_match('/tense\D{0,20}(\d+)\s*seconds/i', $text, $a) ? (int) $a[1] : 5;
        $release = preg_match('/release\D{0,20}(\d+)\s*seconds/i', $text, $b) ? (int) $b[1] : 15;
        $groups = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                if (preg_match('/^([^:]{2,40}):\s*(.+)$/u', $item, $m)) {
                    $groups[] = ['name' => trim($m[1]), 'instruction' => trim($m[2])];
                }
            }
        }

        return ['tense' => max(3, min(10, $tense)), 'release' => max(5, min(30, $release)), 'groups' => $groups ?: [
            ['name' => 'Hands', 'instruction' => 'make tight fists, then release'], ['name' => 'Shoulders', 'instruction' => 'shrug toward your ears, then drop'],
            ['name' => 'Face', 'instruction' => 'scrunch your face, then smooth it'], ['name' => 'Feet', 'instruction' => 'curl your toes, then release'],
        ]];
    }

    /**
     * Timed cues from the sections; "Minutes 2-3" or "(2-8 minutes)" set the length and numbered
     * lists become one cue each. When some sections are timed, untimed ones are notes for afterwards.
     */
    private function cues(array $sections, SelfHelpResource $resource): array
    {
        $cues = [];
        $notes = [];
        $timed = collect($sections)->contains(fn ($s) => preg_match('/\d+\s*-\s*\d+\s*minutes?|^minutes?\s*\d+/i', $s['title']));
        foreach ($sections as $i => $section) {
            if ($i === 0 && Str::lower($section['title']) === Str::lower($resource->title)) {
                continue;
            }
            $minutes = null;
            if (preg_match('/(\d+)\s*-\s*(\d+)\s*minutes?|minutes?\s*(\d+)\s*-\s*(\d+)/i', $section['title'], $m)) {
                $minutes = ($m[2] !== '' ? (int) $m[2] - (int) $m[1] : (int) $m[4] - (int) $m[3]) + (preg_match('/^minutes?/i', trim($section['title'])) ? 1 : 0);
            } elseif (preg_match('/^minute\s*\d+/i', $section['title'])) {
                $minutes = 1;
            }
            if ($timed && ! $minutes) {
                $notes[] = ['title' => $section['title'], 'text' => implode(' ', array_merge($section['paragraphs'], $section['items']))];
                continue;
            }
            $title = trim(preg_replace('/\(?\s*\d+\s*-\s*\d+\s*minutes?\s*\)?|^minutes?\s*\d+(\s*-\s*\d+)?\s*[-\x{2013}\x{2014}:]?\s*/iu', '', $section['title'])) ?: $section['title'];
            if ($section['items']) {
                $each = $minutes ? (int) round($minutes * 60 / count($section['items'])) : 40;
                if ($section['paragraphs']) {
                    $cues[] = ['title' => $title, 'text' => $section['paragraphs'][0], 'seconds' => 15];
                }
                foreach ($section['items'] as $item) {
                    $cues[] = ['title' => $title, 'text' => $item, 'seconds' => max(20, $each)];
                }
            } elseif ($section['paragraphs']) {
                $cues[] = ['title' => $title, 'text' => implode(' ', $section['paragraphs']), 'seconds' => $minutes ? $minutes * 60 : 30];
            }
        }

        return ['cues' => $cues, 'notes' => $notes];
    }
}
