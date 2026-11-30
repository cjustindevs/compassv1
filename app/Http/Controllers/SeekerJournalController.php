<?php

namespace App\Http\Controllers;

use App\Models\SeekerJournalEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * QA: the Mood Journal is a real journal, not a slide resource. Seekers add entries (each like its own
 * tab), edit and delete them; entries are private to the Seeker and encrypted at rest.
 */
class SeekerJournalController extends Controller
{
    public function index(Request $request): View
    {
        $seeker = $this->seeker($request);
        $entries = SeekerJournalEntry::where('seeker_id', $seeker->id)->latest()->latest('id')->limit(500)->get();

        $asked = (string) $request->query('entry', '');
        $selected = null;
        if ($asked !== '' && $asked !== 'new') {
            $selected = $entries->firstWhere('id', (int) $asked);
            abort_unless($selected, 404);
        }

        return view('seeker.journal', [
            'entries' => $entries,
            'groups' => $entries->groupBy(fn (SeekerJournalEntry $e) => $this->dayLabel($e->created_at)),
            // The editor shows the chosen entry, or a blank new entry.
            'selected' => $selected,
            // Phones show one pane: the editor when an entry is open, a new one was asked for or there
            // are no entries yet; otherwise the list.
            'viewing' => (bool) $selected || $asked === 'new' || $entries->isEmpty(),
            'strip' => $this->moodStrip($entries),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $seeker = $this->seeker($request);
        $entry = SeekerJournalEntry::create(['seeker_id' => $seeker->id] + $this->validated($request));

        return redirect()->route('seeker.journal', ['entry' => $entry->id])->with('success', 'Entry saved.');
    }

    public function update(Request $request, int $entry): RedirectResponse
    {
        $record = $this->owned($request, $entry);
        $record->update($this->validated($request));

        return redirect()->route('seeker.journal', ['entry' => $record->id])->with('success', 'Entry updated.');
    }

    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $this->owned($request, $entry)->delete();

        return redirect()->route('seeker.journal')->with('success', 'Entry deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:120',
            'mood' => ['nullable', Rule::in(array_keys(SeekerJournalEntry::MOODS))],
            'intensity' => 'nullable|integer|between:1,10',
            'content' => 'required|string|max:10000',
        ], [
            'content.required' => 'Write something before saving.',
        ]);
        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['content'] = rtrim($data['content']);
        if (empty($data['mood'])) {
            $data['mood'] = null;
            $data['intensity'] = null;
        }

        return $data;
    }

    private function seeker(Request $request)
    {
        $seeker = $request->user()?->helpSeeker;
        abort_unless($request->user()?->role === 'seeker' && $request->user()->is_active && $seeker, 403);

        return $seeker;
    }

    /** Another Seeker's entry is reported as missing, never as forbidden. */
    private function owned(Request $request, int $entry): SeekerJournalEntry
    {
        return SeekerJournalEntry::where('seeker_id', $this->seeker($request)->id)->whereKey($entry)->firstOrFail();
    }

    private function dayLabel(Carbon $at): string
    {
        $day = $at->copy()->timezone('Asia/Manila');
        $today = now('Asia/Manila');

        return $day->isSameDay($today) ? 'Today' : ($day->isSameDay($today->copy()->subDay()) ? 'Yesterday' : $day->format('M j, Y'));
    }

    /** The last 14 days: the mood of each day's latest entry (or none). */
    private function moodStrip($entries): array
    {
        $today = now('Asia/Manila')->startOfDay();
        $byDay = $entries->filter(fn ($e) => $e->mood)->groupBy(fn ($e) => $e->created_at->copy()->timezone('Asia/Manila')->toDateString());

        return collect(range(13, 0))->map(function ($ago) use ($today, $byDay) {
            $day = $today->copy()->subDays($ago);
            $entry = $byDay->get($day->toDateString())?->first();

            return ['date' => $day, 'mood' => $entry?->mood, 'label' => $entry?->moodLabel(), 'icon' => $entry?->moodIcon()];
        })->all();
    }
}
