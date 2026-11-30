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

    /** Questions from the original Mood Journal guide, offered while writing. */
    public const PROMPTS = [
        'What was my main mood today, in one word?',
        'What was the most noticeable thing that happened today?',
        'Did anything make it better or worse? What?',
        'What do I want to carry into tomorrow?',
        'Looking back at this week, what patterns do I notice?',
    ];

    protected $fillable = ['seeker_id', 'title', 'mood', 'intensity', 'content'];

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
}
