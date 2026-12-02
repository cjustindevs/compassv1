@extends('layouts.app')
@section('title', 'COMPASS - Mood Journal')

@push('styles')
<style>
    /* Mood Journal: a calendar and diary on the left, a quiet writing page on the right. */
    .mood--good { --mood: #0f7a43; --mood-soft: #e3f4e8; } .mood--okay { --mood: #5b6b7e; --mood-soft: #edf1f5; }
    .mood--anxious { --mood: #b45309; --mood-soft: #fff3df; } .mood--sad { --mood: #2350c9; --mood-soft: #e8eefc; }
    .mood--angry { --mood: #b42318; --mood-soft: #fdeceb; } .mood--tired { --mood: #6b35c9; --mood-soft: #f0e9fc; }

    .jr { display: grid; grid-template-columns: minmax(280px, 330px) minmax(0, 1fr); gap: 20px; align-items: start; }
    .jr-side { display: grid; gap: 16px; min-width: 0; }
    .jr-card { padding: 16px 18px; border-radius: 18px; border: 1px solid #e4e8ee; background: #fff; }

    /* Month calendar */
    .jr-cal-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
    .jr-cal-head p { margin: 0; font-size: 15px; font-weight: 700; color: #111827; }
    .jr-cal-nav { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: 10px; color: #4b5563; text-decoration: none; }
    .jr-cal-nav:hover { background: #f3f6f4; }
    .jr-cal-nav[aria-disabled="true"] { opacity: .3; pointer-events: none; }
    .jr-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 2px; margin: 0; padding: 0; list-style: none; text-align: center; }
    .jr-cal-wd { font-size: 11px; font-weight: 600; color: #9aa3ae; padding-bottom: 4px; }
    .jr-day { position: relative; display: grid; justify-items: center; align-content: start; gap: 3px; min-height: 40px; padding-top: 4px; border-radius: 10px; font-size: 13px; color: #374151; text-decoration: none; }
    a.jr-day:hover { background: #f3f6f4; }
    .jr-day--out { color: #c8ced6; }
    .jr-day--future { color: #c8ced6; }
    .jr-day--today { font-weight: 700; color: #087341; box-shadow: inset 0 0 0 2px #cdebd7; }
    .jr-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--mood, #c8ced6); }
    .jr-legend { display: flex; flex-wrap: wrap; gap: 6px 12px; margin: 10px 0 0; padding: 0; list-style: none; font-size: 12px; color: #6b7280; }
    .jr-legend li { display: inline-flex; align-items: center; gap: 5px; }

    /* Gentle monthly insight */
    .jr-insight { margin: 0; font-size: 14px; line-height: 1.6; color: #374151; }
    .jr-insight strong { color: #111827; }

    /* Diary list */
    .jr-list { max-height: calc(100vh - 160px); overflow-y: auto; padding: 8px; }
    .jr-group { margin: 12px 8px 6px; font-size: 12px; font-weight: 700; color: #6b7280; }
    .jr-group:first-child { margin-top: 4px; }
    .jr-item { position: relative; display: grid; gap: 2px; padding: 10px 12px 10px 16px; border-radius: 12px; color: inherit; text-decoration: none; }
    .jr-item::before { content: ""; position: absolute; left: 6px; top: 12px; bottom: 12px; width: 3px; border-radius: 3px; background: var(--mood, #dfe4ea); }
    .jr-item:hover { background: #f6faf7; }
    .jr-item[aria-current="page"] { background: #eef8f1; }
    .jr-item strong { font-size: 14px; font-weight: 600; color: #111827; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .jr-item span { font-size: 12px; color: #6b7280; }
    .jr-empty { margin: 8px; font-size: 14px; line-height: 1.55; color: #6b7280; }

    /* Writing page */
    .jw { display: grid; gap: 18px; padding: 26px 30px; border-radius: 20px; border: 1px solid #e4e8ee; background: #fff; }
    .jw-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 16px; }
    .jw-date { margin: 0; font-size: 24px; line-height: 1.2; font-weight: 700; letter-spacing: -.015em; color: #111827; }
    .jw-meta { margin: 4px 0 0; font-size: 13px; color: #6b7280; }
    .jw-status { font-size: 13px; color: #6b7280; display: inline-flex; align-items: center; gap: 6px; }
    .jw-status[data-state="saved"] { color: #087341; }
    .jw-status[data-state="error"] { color: #b42318; }
    .jw-back { display: none; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; color: #087341; text-decoration: none; }
    .jw-label { margin: 0 0 8px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .jw-moods { display: flex; flex-wrap: wrap; gap: 8px; border: 0; margin: 0; padding: 0; }
    .jw-mood input, .jw-strength input { position: absolute; opacity: 0; pointer-events: none; }
    .jw-mood span { display: inline-flex; align-items: center; gap: 7px; min-height: 42px; padding: 8px 14px; border-radius: 999px; border: 1px solid #e4e8ee; font-size: 14px; font-weight: 600; color: #374151; cursor: pointer; transition: background-color .12s ease, border-color .12s ease; }
    .jw-mood span .compass-icon { width: 18px; height: 18px; color: var(--mood); }
    .jw-mood:hover span { border-color: var(--mood); }
    .jw-mood input:checked + span { background: var(--mood-soft); border-color: var(--mood); color: var(--mood); }
    .jw-mood input:focus-visible + span, .jw-strength input:focus-visible + span { outline: 2px solid #087341; outline-offset: 2px; }
    .jw-strength { display: inline-flex; gap: 4px; padding: 4px; margin-top: 10px; border-radius: 12px; background: #f3f5f7; }
    .jw-strength[hidden] { display: none; }
    .jw-strength label { position: relative; }
    .jw-strength span { display: inline-block; padding: 6px 14px; border-radius: 9px; font-size: 13px; font-weight: 600; color: #4b5563; cursor: pointer; }
    .jw-strength input:checked + span { background: #fff; color: #111827; box-shadow: 0 1px 2px rgba(17, 24, 39, .08); }
    .jw-title { width: 100%; border: 0; border-bottom: 1px solid #edf0f2; padding: 4px 0 10px; font: inherit; font-size: 20px; font-weight: 600; color: #111827; background: transparent; }
    .jw-title::placeholder { color: #b5bdc7; font-weight: 500; }
    .jw-title:focus { outline: none; border-bottom-color: #087341; }
    .jw-text { width: 100%; min-height: 300px; resize: vertical; border: 0; padding: 0; font: inherit; font-size: 16px; line-height: 1.85; color: #1f2937; background: transparent; }
    .jw-text::placeholder { color: #a7b0bb; }
    .jw-text:focus { outline: none; }
    .jw-paper { padding: 18px 20px; border-radius: 14px; background: #fbfcfb; border: 1px solid #eef1f3; }
    .jw-paper:focus-within { border-color: #087341; background: #fff; box-shadow: 0 0 0 3px rgba(8, 115, 65, .12); }
    /* The paper shows focus as a whole, so the fields inside drop the app-wide focus outline. */
    .compass-ui .jr .jw-paper :is(.jw-text, .jw-title):is(:focus, :focus-visible) { outline: none; box-shadow: none; }
    .compass-ui .jr .jw-paper .jw-text { border: 0; box-shadow: none; }
    .jw-prompts { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
    .jw-prompts button { padding: 6px 12px; border-radius: 999px; border: 1px dashed #c9d3db; background: #fff; font: inherit; font-size: 13px; color: #374151; cursor: pointer; }
    .jw-prompts button:hover { border-style: solid; border-color: #087341; color: #087341; }
    .jw-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-top: 14px; border-top: 1px solid #edf0f2; }
    .jw-private { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 13px; color: #6b7280; }
    .jw-private .compass-icon { width: 15px; height: 15px; }
    .jw-actions { display: flex; align-items: center; gap: 10px; }
    .jw-delete { border: 0; background: none; padding: 8px 4px; font: inherit; font-size: 14px; font-weight: 600; color: #b42318; cursor: pointer; }
    .jw-error { margin: 0; font-size: 13px; font-weight: 500; color: #b42318; }
    .jw-checkin-note { margin: 0; padding: 10px 14px; border-radius: 12px; background: #f6faf7; font-size: 14px; color: #3d5246; }

    @media (max-width: 1023px) {
        .jr { grid-template-columns: minmax(0, 1fr); }
        .jr[data-viewing="true"] .jr-side { display: none; }
        .jr[data-viewing="false"] .jw { display: none; }
        .jw-back { display: inline-flex; }
        .jr-list { max-height: none; }
    }
    @media (max-width: 600px) {
        .jw { padding: 20px 16px; gap: 16px; }
        .jw-date { font-size: 20px; }
        .jw-text { min-height: 240px; }
    }
    @media (prefers-reduced-motion: reduce) { .jw-mood span { transition: none; } }
</style>
@endpush

@section('content')
    <x-ui.page-header title="Mood Journal" description="Write about your day and how you feel. Only you can read your journal.">
        <x-slot:actions>
            <a href="{{ route('seeker.journal', ['entry' => 'new']) }}" class="btn-primary"><x-ui-icon name="plus" /> New entry</a>
        </x-slot:actions>
    </x-ui.page-header>

    @php
        $entry = $selected;
        $mood = old('mood', $entry?->mood);
        $strength = (int) old('intensity', $entry?->intensity ? ['A little' => 3, 'Quite' => 6, 'Very' => 9][$entry->strengthLabel()] : 6);
        $written = $entry?->created_at?->timezone('Asia/Manila') ?? $today;
        $prevMonth = $month->subMonth()->format('Y-m');
        $nextMonth = $month->addMonth();
        $canGoNext = $nextMonth->lte($today->startOfMonth());
    @endphp

    <div class="jr" data-viewing="{{ $viewing ? 'true' : 'false' }}">
        <div class="jr-side">
            <section class="jr-card" aria-labelledby="jrMonth">
                <div class="jr-cal-head">
                    <a class="jr-cal-nav" href="{{ route('seeker.journal', ['month' => $prevMonth]) }}" aria-label="Previous month"><x-ui-icon name="chevron-left" /></a>
                    <p id="jrMonth" role="heading" aria-level="2">{{ $month->format('F Y') }}</p>
                    <a class="jr-cal-nav" href="{{ $canGoNext ? route('seeker.journal', ['month' => $nextMonth->format('Y-m')]) : '#' }}" aria-label="Next month" @unless($canGoNext) aria-disabled="true" tabindex="-1" @endunless><x-ui-icon name="chevron-right" /></a>
                </div>
                <ul class="jr-cal" aria-label="Days in {{ $month->format('F Y') }}">
                    @foreach(['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $wd)<li class="jr-cal-wd" aria-hidden="true">{{ $wd }}</li>@endforeach
                    @foreach($calendar as $week)
                        @foreach($week as $day)
                            @php
                                $classes = 'jr-day'.($day['inMonth'] ? '' : ' jr-day--out').($day['future'] ? ' jr-day--future' : '').($day['isToday'] ? ' jr-day--today' : '').($day['mood'] ? ' mood--'.$day['mood'] : '');
                                $label = $day['date']->format('l, F j').': '.($day['count'] ? ($day['moodLabel'] ?? 'entry written') : 'nothing written');
                            @endphp
                            <li>
                                @if($day['link'])
                                    <a class="{{ $classes }}" href="{{ $day['link'] }}" aria-label="{{ $label }}">{{ $day['date']->format('j') }}<span class="jr-dot" aria-hidden="true"></span></a>
                                @else
                                    <span class="{{ $classes }}" aria-label="{{ $label }}">{{ $day['date']->format('j') }}</span>
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ul>
                <ul class="jr-legend" aria-label="Mood colors">
                    @foreach(\App\Models\SeekerJournalEntry::MOODS as $key => [$label])
                        <li class="mood--{{ $key }}"><span class="jr-dot" aria-hidden="true"></span>{{ $label }}</li>
                    @endforeach
                </ul>
            </section>

            <section class="jr-card" aria-label="This month">
                <p class="jr-insight">
                    @if($insights['days'] || $insights['checkIns'])
                        In {{ $month->format('F') }} you wrote on <strong>{{ $insights['days'] }} {{ $insights['days'] === 1 ? 'day' : 'days' }}</strong>
                        and checked in <strong>{{ $insights['checkIns'] }} {{ $insights['checkIns'] === 1 ? 'time' : 'times' }}</strong>.
                        @if($insights['topMood'])Your most common mood was <strong>{{ $insights['topMood'] }}</strong>.@endif
                    @else
                        Nothing written in {{ $month->format('F') }} yet. A few words are enough.
                    @endif
                </p>
            </section>

            <nav class="jr-card jr-list" aria-label="Journal entries">
                @forelse($groups as $label => $items)
                    <p class="jr-group" role="heading" aria-level="2">{{ $label }}</p>
                    @foreach($items as $item)
                        <a href="{{ route('seeker.journal', ['entry' => $item->id]) }}" class="jr-item {{ $item->mood ? 'mood--'.$item->mood : '' }}" @if($selected?->id === $item->id) aria-current="page" @endif>
                            <strong>{{ $item->headline() }}</strong>
                            <span>{{ $item->created_at->timezone('Asia/Manila')->format('g:i A') }}@if($item->mood) · {{ $item->moodLabel() }}@endif @if($item->isCheckIn()) · Check-in @endif</span>
                        </a>
                    @endforeach
                @empty
                    <p class="jr-empty">Your journal is empty. Your first page is open, so start whenever you are ready.</p>
                @endforelse
            </nav>
        </div>

        <form method="POST" action="{{ $entry ? route('seeker.journal.update', $entry->id) : route('seeker.journal.store') }}" class="jw" data-journal-form>
            @csrf
            @if($entry) @method('PATCH') @endif
            <a href="{{ route('seeker.journal') }}" class="jw-back"><x-ui-icon name="arrow-left" /> All entries</a>
            <div class="jw-head">
                <div>
                    <p class="jw-date" role="heading" aria-level="2">{{ $written->format($written->isSameYear($today) ? 'l, F j' : 'l, F j, Y') }}</p>
                    <p class="jw-meta">{{ $written->isSameDay($today) ? 'Today · ' : '' }}{{ $entry ? ($entry->isCheckIn() ? 'Checked in at ' : 'Written at ').$written->format('g:i A').($entry->updated_at->gt($entry->created_at->copy()->addMinute()) ? ' · edited' : '') : 'New page' }}</p>
                </div>
                <span class="jw-status" data-journal-status role="status" aria-live="polite">{{ $entry ? 'Saved' : 'Saves automatically as you write' }}</span>
            </div>

            @if($entry?->isCheckIn() && ! $entry->content)
                <p class="jw-checkin-note">You checked in from Home. Add a few words about it if you like.</p>
            @endif

            <div>
                <p class="jw-label" id="jwMoodLabel">How are you feeling?</p>
                <div class="jw-moods" role="radiogroup" aria-labelledby="jwMoodLabel">
                    <input type="radio" name="mood" value="" @checked(! $mood) hidden data-journal-no-mood>
                    @foreach(\App\Models\SeekerJournalEntry::MOODS as $key => [$label, $icon])
                        <label class="jw-mood mood--{{ $key }}"><input type="radio" name="mood" value="{{ $key }}" @checked($mood === $key)><span><x-ui-icon :name="$icon" /> {{ $label }}</span></label>
                    @endforeach
                </div>
                <div class="jw-strength" role="radiogroup" aria-label="How strong is the feeling?" data-journal-strength @unless($mood) hidden @endunless>
                    @foreach(\App\Models\SeekerJournalEntry::STRENGTHS as $value => $label)
                        <label><input type="radio" name="intensity" value="{{ $value }}" @checked($strength === $value)><span>{{ $label }}</span></label>
                    @endforeach
                </div>
                @error('mood')<p class="jw-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="jw-paper">
                <label class="sr-only" for="journalTitle">Title (optional)</label>
                <input id="journalTitle" class="jw-title" type="text" name="title" maxlength="120" value="{{ old('title', $entry?->title) }}" placeholder="Title (optional)" autocomplete="off">
                <label class="sr-only" for="journalContent">Your page</label>
                <textarea id="journalContent" class="jw-text" name="content" maxlength="10000" placeholder="What happened today, and how did it feel? Write as much or as little as you like…">{{ old('content', $entry?->content) }}</textarea>
            </div>
            @error('content')<p class="jw-error" role="alert">{{ $message }}</p>@enderror
            @error('title')<p class="jw-error" role="alert">{{ $message }}</p>@enderror

            <div>
                <p class="jw-label">Need a starting point?</p>
                <ul class="jw-prompts">
                    @foreach(\App\Models\SeekerJournalEntry::PROMPTS as $prompt)
                        <li><button type="button" data-journal-prompt="{{ $prompt }}">{{ $prompt }}</button></li>
                    @endforeach
                </ul>
            </div>

            <div class="jw-foot">
                <p class="jw-private"><x-ui-icon name="lock" /> Private. Helpers, Advisers and Administrators cannot see your journal.</p>
                <div class="jw-actions">
                    @if($entry)<button type="submit" class="jw-delete" form="journalDelete">Delete</button>@endif
                    <button type="submit" class="btn-primary">Done</button>
                </div>
            </div>
        </form>
        @if($entry)
            <form id="journalDelete" method="POST" action="{{ route('seeker.journal.destroy', $entry->id) }}" hidden
                  data-confirm="Delete this entry?" data-confirm-message="It will be removed from your journal for good." data-confirm-text="Delete" data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-journal-form]');
    if (!form) return;
    const text = form.querySelector('textarea[name="content"]');
    const strength = form.querySelector('[data-journal-strength]');
    const noMood = form.querySelector('[data-journal-no-mood]');
    const status = form.querySelector('[data-journal-status]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let dirty = false, submitting = false, saving = false, queued = false, timer = null;

    const say = (message, state) => { status.textContent = message; status.dataset.state = state || ''; };
    const mood = () => form.querySelector('input[name="mood"]:checked')?.value || '';
    const sync = () => { strength.hidden = !mood(); };

    // Tapping the chosen mood again clears it.
    form.querySelectorAll('.jw-mood input').forEach((input) => {
        input.closest('label').addEventListener('pointerdown', () => { input.dataset.was = input.checked ? '1' : ''; });
        input.addEventListener('click', () => { if (input.dataset.was) { noMood.checked = true; input.dataset.was = ''; } sync(); schedule(); });
    });

    // Autosave: a short pause after typing saves the page; the first save turns it into an entry.
    const save = async () => {
        if (saving) { queued = true; return; }
        if (!text.value.trim() && !mood()) return;
        saving = true; say('Saving…', 'saving');
        try {
            const response = await fetch(form.action, { method: 'POST', credentials: 'same-origin', body: new FormData(form),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error(String(response.status));
            const data = await response.json();
            if (!form.querySelector('input[name="_method"]')) {
                form.action = data.update_url;
                const method = document.createElement('input');
                method.type = 'hidden'; method.name = '_method'; method.value = 'PATCH';
                form.prepend(method);
                history.replaceState(null, '', data.view_url);
            }
            dirty = false;
            say('Saved · ' + data.saved_at, 'saved');
        } catch {
            say('Not saved yet. Check your connection; tap Done to try again.', 'error');
        } finally {
            saving = false;
            if (queued) { queued = false; save(); }
        }
    };
    const schedule = () => { dirty = true; clearTimeout(timer); timer = setTimeout(save, 1500); };
    form.addEventListener('input', (event) => { if (event.target.name !== 'mood') schedule(); });
    form.addEventListener('change', (event) => { if (event.target.name === 'intensity') schedule(); });
    form.addEventListener('submit', () => { submitting = true; clearTimeout(timer); });
    sync();

    // A prompt is added to the page at the cursor, on its own line.
    form.querySelectorAll('[data-journal-prompt]').forEach((button) => button.addEventListener('click', () => {
        const prompt = button.dataset.journalPrompt;
        const start = text.selectionStart ?? text.value.length, end = text.selectionEnd ?? start;
        const before = text.value.slice(0, start), after = text.value.slice(end);
        const insert = (before && !before.endsWith('\n') ? '\n\n' : '') + prompt + '\n';
        text.value = before + insert + after;
        const caret = (before + insert).length;
        text.focus(); text.setSelectionRange(caret, caret);
        schedule();
    }));
    window.addEventListener('beforeunload', (event) => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
})();
</script>
@endpush
