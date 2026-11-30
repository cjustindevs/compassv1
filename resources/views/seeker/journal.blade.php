@extends('layouts.app')
@section('title', 'COMPASS - Mood Journal')

@push('styles')
<style>
    .journal { display: grid; grid-template-columns: minmax(240px, 300px) minmax(0, 1fr); gap: 20px; align-items: start; }
    .journal-strip { display: flex; align-items: center; gap: 6px; margin: 0 0 18px; padding: 12px 14px; border: 1px solid var(--compass-border, #e5e7eb); border-radius: 14px; background: #fff; overflow-x: auto; }
    .journal-strip-label { flex: none; margin-right: 6px; font-size: 13px; font-weight: 600; color: var(--compass-muted, #6b7280); }
    .journal-day { flex: none; display: grid; justify-items: center; gap: 3px; width: 34px; font-size: 11px; color: var(--compass-muted, #6b7280); }
    .journal-day i { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: #f3f5f4; font-style: normal; }
    .journal-day i .compass-icon { width: 16px; height: 16px; }
    .journal-list { border: 1px solid var(--compass-border, #e5e7eb); border-radius: 16px; background: #fff; padding: 8px; max-height: calc(100vh - 220px); overflow-y: auto; }
    .compass-ui .journal-list .journal-group { margin: 10px 8px 4px; font-size: 12px; line-height: 1.4; font-weight: 700; letter-spacing: 0; color: var(--compass-muted, #6b7280); }
    .compass-ui .journal-list .journal-group:first-child { margin-top: 4px; }
    .journal-item { display: grid; gap: 3px; padding: 10px 12px; border-radius: 12px; color: inherit; text-decoration: none; border: 1px solid transparent; }
    .journal-item:hover { background: #f6faf7; }
    .journal-item[aria-current="page"] { background: #eaf8f0; border-color: #cdebd7; }
    .journal-item strong { font-size: 14px; color: var(--compass-text, #1f2937); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .journal-item-meta { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--compass-muted, #6b7280); }
    .journal-item p { margin: 0; font-size: 13px; color: var(--compass-muted, #6b7280); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .journal-empty { padding: 18px 12px; font-size: 14px; color: var(--compass-muted, #6b7280); }
    .mood-pill { display: inline-flex; align-items: center; gap: 4px; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .mood-pill .compass-icon { width: 13px; height: 13px; }
    .mood--good { --mood-bg: #e3f4e8; --mood-fg: #087341; } .mood--okay { --mood-bg: #eef2f6; --mood-fg: #475569; }
    .mood--anxious { --mood-bg: #fff4e0; --mood-fg: #b45309; } .mood--sad { --mood-bg: #e8efff; --mood-fg: #1d4ed8; }
    .mood--angry { --mood-bg: #fdecea; --mood-fg: #b42318; } .mood--tired { --mood-bg: #f1ebff; --mood-fg: #6d28d9; }
    .mood--none { --mood-bg: #f3f5f4; --mood-fg: #374151; }
    .mood-pill, .journal-day i[class] { background: var(--mood-bg, #f3f5f4); color: var(--mood-fg, #6b7280); }
    .journal-editor { border: 1px solid var(--compass-border, #e5e7eb); border-radius: 16px; background: #fff; padding: 20px; display: grid; gap: 14px; }
    .journal-editor-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .journal-when { margin: 0; font-size: 13px; color: var(--compass-muted, #6b7280); }
    .journal-back { display: none; font-size: 14px; font-weight: 600; color: #087341; text-decoration: none; }
    .journal-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: var(--compass-text, #1f2937); }
    .journal-optional { font-weight: 400; color: var(--compass-muted, #6b7280); }
    .journal-field input[type="text"], .journal-field textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--compass-border, #e5e7eb); border-radius: 12px; font: inherit; font-size: 15px; font-weight: 400; background: #fff; }
    .journal-field textarea { min-height: 220px; line-height: 1.6; resize: vertical; }
    .journal-moods { display: flex; flex-wrap: wrap; gap: 8px; border: 0; margin: 0; padding: 0; }
    .journal-moods legend { margin-bottom: 6px; padding: 0; font-size: 14px; font-weight: 600; color: var(--compass-text, #1f2937); }
    .journal-mood { position: relative; }
    .journal-mood input { position: absolute; opacity: 0; inset: 0; margin: 0; cursor: pointer; }
    .journal-mood span { display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 8px 12px; border: 1px solid var(--compass-border, #e5e7eb); border-radius: 999px; font-size: 14px; font-weight: 600; color: #475569; background: #fff; }
    .journal-mood input:checked + span { background: var(--mood-bg); color: var(--mood-fg); border-color: var(--mood-fg); }
    .journal-mood input:focus-visible + span { outline: 2px solid #087341; outline-offset: 2px; }
    .journal-intensity { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 12px; }
    .journal-intensity input { accent-color: #087341; width: 100%; }
    .journal-intensity output { min-width: 48px; font-size: 14px; font-weight: 700; color: #087341; }
    .journal-intensity[aria-disabled="true"] { opacity: .5; }
    .journal-prompts summary { cursor: pointer; font-size: 14px; font-weight: 600; color: #087341; }
    .journal-prompts ul { list-style: none; margin: 8px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px; }
    .journal-prompts button { padding: 6px 10px; border: 1px dashed #b8d7bd; border-radius: 10px; background: #f6faf7; color: #163b2d; font: inherit; font-size: 13px; text-align: left; cursor: pointer; }
    .journal-error { margin: 0; font-size: 13px; font-weight: 500; color: #b91c1c; }
    .journal-actions { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
    .journal-actions .journal-actions-end { margin-left: auto; display: flex; gap: 8px; }
    .journal-private { margin: 0; font-size: 13px; color: var(--compass-muted, #6b7280); display: flex; align-items: center; gap: 6px; }
    .journal-delete { border: 1px solid #f3c6c2; background: #fff; color: #b42318; border-radius: 12px; padding: 8px 14px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
    @media (max-width: 900px) {
        .journal { grid-template-columns: minmax(0, 1fr); }
        .journal-list { max-height: none; }
        .journal[data-viewing="true"] .journal-list { display: none; }
        .journal[data-viewing="false"] .journal-editor { display: none; }
        .journal-back { display: inline-flex; align-items: center; gap: 4px; }
    }
    @media (max-width: 480px) { .journal-editor { padding: 16px; } .journal-mood span { padding: 8px 10px; } }
</style>
@endpush

@section('content')
    <x-ui.page-header title="Mood Journal" description="Write about how you feel. Only you can read your entries.">
        <x-slot:actions>
            <a href="{{ route('seeker.journal', ['entry' => 'new']) }}" class="btn-primary"><x-ui-icon name="plus" /> New entry</a>
        </x-slot:actions>
    </x-ui.page-header>

    <section class="journal-strip" aria-label="Your mood over the last 14 days">
        <span class="journal-strip-label">Last 14 days</span>
        @foreach($strip as $day)
            <span class="journal-day" title="{{ $day['date']->format('D, M j') }}: {{ $day['label'] ?? 'no mood recorded' }}">
                <i class="{{ $day['mood'] ? 'mood--'.$day['mood'] : '' }}">@if($day['icon'])<x-ui-icon :name="$day['icon']" />@endif</i>
                {{ $day['date']->format('j') }}
            </span>
        @endforeach
    </section>

    <div class="journal" data-viewing="{{ $viewing ? 'true' : 'false' }}">
        <nav class="journal-list" aria-label="Journal entries">
            @forelse($groups as $label => $items)
                <p class="journal-group" role="heading" aria-level="2">{{ $label }}</p>
                @foreach($items as $item)
                    <a href="{{ route('seeker.journal', ['entry' => $item->id]) }}" class="journal-item" @if($selected?->id === $item->id) aria-current="page" @endif>
                        <strong>{{ $item->title ?: \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $item->content), 40) }}</strong>
                        <span class="journal-item-meta">
                            {{ $item->created_at->timezone('Asia/Manila')->format('g:i A') }}
                            @if($item->mood)<span class="mood-pill mood--{{ $item->mood }}"><x-ui-icon :name="$item->moodIcon()" /> {{ $item->moodLabel() }}</span>@endif
                        </span>
                        @if($item->title)<p>{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $item->content), 70) }}</p>@endif
                    </a>
                @endforeach
            @empty
                <p class="journal-empty">No entries yet. Your first one is open on the right.</p>
            @endforelse
        </nav>

        @php
            $entry = $selected;
            $mood = old('mood', $entry?->mood);
            $intensity = (int) old('intensity', $entry?->intensity ?? 5);
        @endphp
        <form method="POST" action="{{ $entry ? route('seeker.journal.update', $entry->id) : route('seeker.journal.store') }}" class="journal-editor" data-journal-form>
            @csrf
            @if($entry) @method('PATCH') @endif
            <div class="journal-editor-head">
                <a href="{{ route('seeker.journal') }}" class="journal-back"><x-ui-icon name="arrow-left" /> All entries</a>
                <p class="journal-when">{{ $entry ? 'Written '.$entry->created_at->timezone('Asia/Manila')->format('M j, Y \a\t g:i A').($entry->updated_at->gt($entry->created_at->copy()->addMinute()) ? ' · edited' : '') : 'New entry · '.now('Asia/Manila')->format('M j, Y g:i A') }}</p>
            </div>

            <label class="journal-field" for="journalTitle"><span>Title <span class="journal-optional">(optional)</span></span>
                <input id="journalTitle" type="text" name="title" maxlength="120" value="{{ old('title', $entry?->title) }}" placeholder="For example: Rough exam day" autocomplete="off">
            </label>
            @error('title')<p class="journal-error" role="alert">{{ $message }}</p>@enderror

            <fieldset class="journal-moods">
                <legend>How do you feel?</legend>
                <label class="journal-mood"><input type="radio" name="mood" value="" @checked(! $mood)><span class="mood--none">Skip</span></label>
                @foreach(\App\Models\SeekerJournalEntry::MOODS as $key => [$label, $icon])
                    <label class="journal-mood"><input type="radio" name="mood" value="{{ $key }}" @checked($mood === $key)><span class="mood--{{ $key }}"><x-ui-icon :name="$icon" /> {{ $label }}</span></label>
                @endforeach
            </fieldset>
            @error('mood')<p class="journal-error" role="alert">{{ $message }}</p>@enderror

            <div class="journal-field">
                <label for="journalIntensity">How strong is this feeling?</label>
                <div class="journal-intensity" data-journal-intensity>
                    <input id="journalIntensity" type="range" name="intensity" min="1" max="10" value="{{ $intensity }}">
                    <output for="journalIntensity" data-journal-intensity-value>{{ $intensity }}/10</output>
                </div>
            </div>
            @error('intensity')<p class="journal-error" role="alert">{{ $message }}</p>@enderror

            <label class="journal-field" for="journalContent"><span>Your note</span>
                <textarea id="journalContent" name="content" maxlength="10000" required placeholder="Write about what happened and how it felt...">{{ old('content', $entry?->content) }}</textarea>
            </label>
            @error('content')<p class="journal-error" role="alert">{{ $message }}</p>@enderror

            <details class="journal-prompts">
                <summary>Need a prompt?</summary>
                <ul>
                    @foreach(\App\Models\SeekerJournalEntry::PROMPTS as $prompt)
                        <li><button type="button" data-journal-prompt="{{ $prompt }}">{{ $prompt }}</button></li>
                    @endforeach
                </ul>
            </details>

            <p class="journal-private"><x-ui-icon name="lock" /> Private: Helpers, Advisers and Administrators cannot see your journal.</p>

            <div class="journal-actions">
                @if($entry)
                    <button type="submit" class="journal-delete" form="journalDelete">Delete</button>
                @endif
                <div class="journal-actions-end">
                    @if($entry)<a href="{{ route('seeker.journal', ['entry' => 'new']) }}" class="btn-outline">New entry</a>@endif
                    <button type="submit" class="btn-primary">{{ $entry ? 'Save changes' : 'Save entry' }}</button>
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
    const strip = document.querySelector('.journal-strip');
    if (strip) strip.scrollLeft = strip.scrollWidth;
    const form = document.querySelector('[data-journal-form]');
    if (!form) return;
    const text = form.querySelector('textarea[name="content"]');
    const range = form.querySelector('input[name="intensity"]');
    const out = form.querySelector('[data-journal-intensity-value]');
    const box = form.querySelector('[data-journal-intensity]');
    let dirty = false, saving = false;
    const syncIntensity = () => {
        const mood = form.querySelector('input[name="mood"]:checked')?.value || '';
        range.disabled = !mood;
        box.setAttribute('aria-disabled', String(!mood));
        out.textContent = mood ? `${range.value}/10` : 'Pick a mood';
    };
    form.addEventListener('input', () => { dirty = true; syncIntensity(); });
    form.addEventListener('change', syncIntensity);
    form.addEventListener('submit', () => { saving = true; });
    syncIntensity();
    // A prompt is added to the note at the cursor, on its own line.
    form.querySelectorAll('[data-journal-prompt]').forEach((button) => button.addEventListener('click', () => {
        const prompt = button.dataset.journalPrompt;
        const start = text.selectionStart ?? text.value.length, end = text.selectionEnd ?? start;
        const before = text.value.slice(0, start), after = text.value.slice(end);
        const insert = (before && !before.endsWith('\n') ? '\n\n' : '') + prompt + '\n';
        text.value = before + insert + after;
        const caret = (before + insert).length;
        text.focus(); text.setSelectionRange(caret, caret);
        dirty = true;
    }));
    window.addEventListener('beforeunload', (event) => { if (dirty && !saving) { event.preventDefault(); event.returnValue = ''; } });
})();
</script>
@endpush
