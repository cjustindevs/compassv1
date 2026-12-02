<?php

namespace App\Http\Controllers;

use App\Models\SeekerJournalEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The Seeker's private Mood Journal: a dated writing page (saved automatically), a month calendar
 * with a mood dot per day, gentle monthly insights, and the entries listed like a diary. The Home
 * "Daily check-in" can save a mood here too. Title and note are encrypted at rest; only the Seeker
 * can see their entries.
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

        $today = CarbonImmutable::now('Asia/Manila');
        $month = $this->month($request, $today);

        return view('seeker.journal', [
            'entries' => $entries,
            'groups' => $entries->groupBy(fn (SeekerJournalEntry $e) => $this->dayLabel($e->created_at)),
            // The writing page shows the chosen entry, or a blank page for today.
            'selected' => $selected,
            // Phones show one pane: the writing page when an entry is open, a new one was asked for or
            // there are no entries yet; otherwise the list.
            'viewing' => (bool) $selected || $asked === 'new' || $entries->isEmpty(),
            'calendar' => $this->calendar($entries, $month, $today),
            'insights' => $this->insights($entries, $month),
            'month' => $month,
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $seeker = $this->seeker($request);
        $entry = SeekerJournalEntry::create(['seeker_id' => $seeker->id, 'source' => 'entry'] + $this->validated($request));

        return $this->saved($request, $entry, 'Entry saved.');
    }

    public function update(Request $request, int $entry): RedirectResponse|JsonResponse
    {
        $record = $this->owned($request, $entry);
        $record->update($this->validated($request) + ['source' => 'entry']);

        return $this->saved($request, $record, 'Entry updated.');
    }

    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $this->owned($request, $entry)->delete();

        return redirect()->route('seeker.journal')->with('success', 'Entry deleted.');
    }

    /**
     * Home "Daily check-in": saves the mood to today's check-in (one per day; choosing again replaces
     * it). Low and very low check-ins carry the feeling the Seeker picked (anxious, sad, angry, tired).
     */
    public function checkIn(Request $request): JsonResponse
    {
        $seeker = $this->seeker($request);
        $data = $request->validate([
            'level' => ['required', Rule::in(array_keys(SeekerJournalEntry::CHECK_IN_MOODS))],
            'feeling' => ['nullable', Rule::in(['anxious', 'sad', 'angry', 'tired'])],
        ]);
        $mood = SeekerJournalEntry::CHECK_IN_MOODS[$data['level']] ?? ($data['feeling'] ?? null);
        if (! $mood) {
            throw ValidationException::withMessages(['feeling' => 'Choose the feeling that fits best.']);
        }
        $intensity = ['great' => 9, 'good' => 6, 'okay' => 3, 'not-great' => 6, 'struggling' => 9][$data['level']];
        $start = CarbonImmutable::now('Asia/Manila')->startOfDay()->utc();
        $entry = SeekerJournalEntry::where('seeker_id', $seeker->id)->where('source', 'check-in')
            ->where('created_at', '>=', $start)->latest('id')->first();
        $entry
            ? $entry->update(['mood' => $mood, 'intensity' => $intensity])
            : $entry = SeekerJournalEntry::create(['seeker_id' => $seeker->id, 'source' => 'check-in', 'mood' => $mood, 'intensity' => $intensity, 'content' => null]);

        return response()->json([
            'message' => 'Saved to your Mood Journal.',
            'mood' => $entry->moodLabel(),
            'write_url' => route('seeker.journal', ['entry' => 'new']),
        ]);
    }

    private function saved(Request $request, SeekerJournalEntry $entry, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'id' => $entry->id,
                'update_url' => route('seeker.journal.update', $entry->id),
                'view_url' => route('seeker.journal', ['entry' => $entry->id]),
                'saved_at' => $entry->updated_at->timezone('Asia/Manila')->format('g:i A'),
            ]);
        }

        return redirect()->route('seeker.journal', ['entry' => $entry->id])->with('success', $message);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:120',
            'mood' => ['nullable', Rule::in(array_keys(SeekerJournalEntry::MOODS))],
            'intensity' => 'nullable|integer|between:1,10',
            'content' => 'nullable|string|max:10000',
        ]);
        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['content'] = rtrim((string) ($data['content'] ?? '')) ?: null;
        if (empty($data['mood'])) {
            $data['mood'] = null;
            $data['intensity'] = null;
        }
        if ($data['content'] === null && $data['mood'] === null) {
            throw ValidationException::withMessages(['content' => 'Write something or pick how you feel before saving.']);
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

        return $day->isSameDay($today) ? 'Today' : ($day->isSameDay($today->copy()->subDay()) ? 'Yesterday' : $day->format('l, M j'));
    }

    /** The month shown in the calendar: ?month=YYYY-MM, never after the current month. */
    private function month(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $asked = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-\d{2}$/', $asked) ? CarbonImmutable::createFromFormat('!Y-m', $asked, 'Asia/Manila') : null;

        return ($month && $month->lte($today->startOfMonth()) && $month->year >= 2020) ? $month->startOfMonth() : $today->startOfMonth();
    }

    /**
     * Calendar weeks (Monday first) for the month. Each day: its date, whether it is in the month,
     * today or in the future, and the mood and link of that day's latest entry.
     */
    private function calendar($entries, CarbonImmutable $month, CarbonImmutable $today): array
    {
        $byDay = $entries->groupBy(fn ($e) => $e->created_at->copy()->timezone('Asia/Manila')->toDateString());
        $start = $month->startOfWeek(CarbonImmutable::MONDAY);
        $end = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $weeks = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $dayEntries = $byDay->get($day->toDateString(), collect());
            $withMood = $dayEntries->first(fn ($e) => $e->mood);
            $weeks[intdiv($start->diffInDays($day), 7)][] = [
                'date' => $day,
                'inMonth' => $day->month === $month->month,
                'isToday' => $day->isSameDay($today),
                'future' => $day->gt($today),
                'count' => $dayEntries->count(),
                'mood' => $withMood?->mood,
                'moodLabel' => $withMood?->moodLabel(),
                'link' => $dayEntries->first() ? route('seeker.journal', ['entry' => $dayEntries->first()->id, 'month' => $month->format('Y-m')]) : null,
            ];
        }

        return $weeks;
    }

    /** Gentle monthly summary: days written, check-ins, most common mood. No streaks. */
    private function insights($entries, CarbonImmutable $month): array
    {
        $inMonth = $entries->filter(fn ($e) => $e->created_at->copy()->timezone('Asia/Manila')->format('Y-m') === $month->format('Y-m'));
        $common = $inMonth->filter(fn ($e) => $e->mood)->countBy('mood')->sortDesc();
        $top = $common->keys()->first();

        return [
            'days' => $inMonth->filter(fn ($e) => ! $e->isCheckIn())->map(fn ($e) => $e->created_at->copy()->timezone('Asia/Manila')->toDateString())->unique()->count(),
            'checkIns' => $inMonth->filter(fn ($e) => $e->isCheckIn())->count(),
            'topMood' => $top ? SeekerJournalEntry::MOODS[$top][0] : null,
            'topMoodKey' => $top,
            'topMoodCount' => $top ? $common->first() : 0,
        ];
    }
}
