<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A private Mood Journal entry. Only its Seeker can read it; title and note are encrypted at rest. */
class SeekerJournalEntry extends Model
{
    /** Mood choices: key => [label, icon from the COMPASS icon sprite]. */
    public const MOODS = [
        'good' => ['Good', 'smile'],
        'okay' => ['Okay', 'neutral'],
        'anxious' => ['Anxious', 'alert-circle'],
        'sad' => ['Sad', 'frown'],
        'angry' => ['Angry', 'fire'],
        'tired' => ['Tired', 'bed'],
    ];

    /** Home "Daily check-in" levels mapped to journal moods (null: the Seeker picks a feeling). */
    public const CHECK_IN_MOODS = [
        'great' => 'good',
        'good' => 'good',
        'okay' => 'okay',
        'not-great' => null,
        'struggling' => null,
    ];

    /** "How strong?" answers stored on the 1-10 intensity scale. */
    public const STRENGTHS = [3 => 'A little', 6 => 'Quite', 9 => 'Very'];

    /** Questions from the original Mood Journal guide, offered while writing. */
    public const PROMPTS = [
        'What was my main mood today, in one word?',
        'What was the most noticeable thing that happened today?',
        'Did anything make it better or worse? What?',
        'What do I want to carry into tomorrow?',
        'Looking back at this week, what patterns do I notice?',
    ];

    protected $fillable = ['seeker_id', 'title', 'mood', 'intensity', 'content', 'source'];

    protected $hidden = ['title', 'content'];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'content' => 'encrypted',
            'intensity' => 'integer',
        ];
    }

    public function seeker(): BelongsTo
    {
        return $this->belongsTo(HelpSeeker::class, 'seeker_id');
    }

    public function moodLabel(): ?string
    {
        return self::MOODS[$this->mood][0] ?? null;
    }

    public function moodIcon(): ?string
    {
        return self::MOODS[$this->mood][1] ?? null;
    }

    public function isCheckIn(): bool
    {
        return $this->source === 'check-in';
    }

    /** Closest "A little / Quite / Very" label for the stored intensity. */
    public function strengthLabel(): ?string
    {
        if (! $this->intensity) {
            return null;
        }

        return $this->intensity <= 4 ? 'A little' : ($this->intensity <= 7 ? 'Quite' : 'Very');
    }

    /** Short text for lists: the title, else the start of the note, else the check-in. */
    public function headline(int $length = 48): string
    {
        if ($this->title) {
            return $this->title;
        }
        $text = trim(preg_replace('/\s+/', ' ', (string) $this->content));

        return $text !== '' ? \Illuminate\Support\Str::limit($text, $length) : 'Checked in'.($this->mood ? ': '.$this->moodLabel() : '');
    }
}
