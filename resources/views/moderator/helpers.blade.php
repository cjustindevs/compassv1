@extends('layouts.app')

@section('title', 'COMPASS – My Helpers')

@section('content')
<x-ui.page-header title="My Helpers" description="The Helpers paired with you this semester (up to {{ \App\Models\ModeratorPairing::MAX_HELPERS }}). Watch their live peer support, keep private guidance notes, and evaluate their sessions before your duty ends." />

@if(session('success'))<div class="ui-flash ui-flash-success" role="status">{{ session('success') }}</div>@endif
@if(session('info'))<div class="ui-flash ui-flash-info" role="status">{{ session('info') }}</div>@endif
@if($errors->any())<div class="ui-flash ui-flash-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

<p class="mh-duty" role="status">
    On duty now: {{ $onDuty->isNotEmpty() ? $onDuty->pluck('full_name')->join(', ') : 'no Moderator. Requests for help go to every active Moderator.' }}
</p>

@if($evaluations->isNotEmpty())
<x-ui.card title="Sessions to evaluate" :subtitle="$evaluations->count().' waiting · due by the end of your duty'">
    <ul class="mh-list">
        @foreach($evaluations as $report)
            @php($due = app(\App\Services\ModeratorEvaluations::class)->dueAt($report))
            <li>
                <span><strong>{{ $report->session?->helper?->full_name }}</strong> · session with {{ $report->session?->seeker?->generated_alias ?? 'a Seeker' }}
                    · due {{ $due?->copy()->timezone('Asia/Manila')->format('M d, g:i A') }} PHT</span>
                <a class="btn-primary" href="{{ route('moderator.evaluate', $report->id) }}">Evaluate</a>
            </li>
        @endforeach
    </ul>
</x-ui.card>
@endif

<section class="mh-cards" aria-label="Helpers paired with you">
    @forelse($cards as $card)
        @php($helper = $card['helper'])
        <article class="ui-card mh-card" id="helper-{{ $helper->id }}">
            <header class="mh-card__head">
                <h2>{{ $helper->full_name }}</h2>
                @if($card['live'])<x-ui.badge tone="red">In live peer support</x-ui.badge>
                @elseif($card['available'])<x-ui.badge tone="green">Available</x-ui.badge>
                @else<x-ui.badge tone="neutral">Not available</x-ui.badge>@endif
            </header>
            <p class="mh-meta">Adviser: {{ $helper->adviser?->full_name ?? 'not assigned' }} · paired until {{ $card['pairing']->ends_on->format('M d, Y') }} ({{ $card['pairing']->semester }})</p>
            <p class="mh-meta">Competency (1-5): <x-competency-summary :summary="$card['competency']" /></p>
            @if($card['live'])
                <a class="btn-primary" href="{{ route('moderator.live.show', $card['live']->id) }}">Watch live peer support</a>
            @endif
            <details class="mh-notes">
                <summary>Private guidance notes ({{ $card['notes']->count() }})</summary>
                <p class="mh-hint">Only you can read these. Use them to plan how you will guide this Helper.</p>
                <form method="POST" action="{{ route('moderator.guidance.store', $helper->id) }}">
                    @csrf
                    <label class="mh-field" for="note-{{ $helper->id }}">New note
                        <textarea id="note-{{ $helper->id }}" name="body" rows="3" required minlength="5" maxlength="2000" placeholder="For example: practise open questions; check in after emotional sessions."></textarea>
                    </label>
                    <button type="submit" class="btn-secondary">Save note</button>
                </form>
                <ul class="mh-note-list">
                    @foreach($card['notes'] as $note)
                        <li><small>{{ $note->created_at?->timezone('Asia/Manila')->format('M d, g:i A') }}</small> {{ $note->body }}</li>
                    @endforeach
                </ul>
            </details>
        </article>
    @empty
        <x-ui.empty title="No Helpers paired with you yet" text="Pair Helpers below. Each Helper has one Moderator for the semester." />
    @endforelse
</section>

<x-ui.card title="Pair a Helper with a Moderator" subtitle="One Moderator per Helper for the semester. A Moderator can have up to {{ \App\Models\ModeratorPairing::MAX_HELPERS }} Helpers.">
    <form method="POST" action="{{ route('moderator.pairings.store') }}" class="mh-pair-form">
        @csrf
        <label class="mh-field" for="pairHelper">Helper
            <select id="pairHelper" name="helper_id" required>
                <option value="">Choose a Helper without a Moderator</option>
                @foreach($unpaired as $helper)<option value="{{ $helper->id }}" @selected((string) old('helper_id') === (string) $helper->id)>{{ $helper->full_name }}</option>@endforeach
            </select>
        </label>
        <label class="mh-field" for="pairModerator">Moderator
            <select id="pairModerator" name="moderator_id" required>
                @foreach($moderators as $option)
                    <option value="{{ $option->id }}" @selected((string) old('moderator_id', $moderator->id) === (string) $option->id) @disabled($option->paired_count >= \App\Models\ModeratorPairing::MAX_HELPERS)>{{ $option->full_name }} · {{ $option->paired_count }} of {{ \App\Models\ModeratorPairing::MAX_HELPERS }}</option>
                @endforeach
            </select>
        </label>
        <label class="mh-field" for="pairSemester">Semester
            <input id="pairSemester" name="semester" required maxlength="60" value="{{ old('semester') }}" placeholder="2nd Semester 2026–2027">
        </label>
        <label class="mh-field" for="pairEnds">Semester ends
            <input id="pairEnds" type="date" name="ends_on" required min="{{ now('Asia/Manila')->toDateString() }}" value="{{ old('ends_on', $semesterEnd) }}">
        </label>
        <button type="submit" class="btn-primary" @disabled($unpaired->isEmpty())>Pair</button>
    </form>
    @if($unpaired->isEmpty())<p class="mh-hint">Every active Helper already has a Moderator.</p>@endif
</x-ui.card>

<x-ui.card title="All pairings this semester" :subtitle="$allPairings->count().' current'">
    @if($allPairings->isNotEmpty())
        <div class="mh-table-wrap">
            <table class="mh-table">
                <thead><tr><th scope="col">Moderator</th><th scope="col">Helper</th><th scope="col">Until</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach($allPairings as $pairing)
                    <tr>
                        <td>{{ $pairing->moderator?->full_name }}</td>
                        <td>{{ $pairing->helper?->full_name }}</td>
                        <td>{{ $pairing->ends_on->format('M d, Y') }}</td>
                        <td>
                            <details><summary>End pairing</summary>
                                <form method="POST" action="{{ route('moderator.pairings.end', $pairing->id) }}">
                                    @csrf
                                    <label class="mh-field" for="endReason-{{ $pairing->id }}">Reason<input id="endReason-{{ $pairing->id }}" name="reason" required minlength="5" maxlength="200" placeholder="For example: Helper moved to another schedule"></label>
                                    <button type="submit" class="btn-secondary">End pairing</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-ui.empty title="No pairings yet" />
    @endif
</x-ui.card>

<style>
.mh-duty{font-size:15px;margin:0 0 16px;color:#334155}
.mh-cards{display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));margin-bottom:20px}
.mh-card{display:grid;gap:10px;align-content:start}
.mh-card__head{display:flex;justify-content:space-between;align-items:center;gap:8px}
.mh-card__head h2{font-size:18px;font-weight:700;margin:0}
.mh-meta,.mh-hint{font-size:14px;color:#475569;margin:0}
.mh-notes summary{cursor:pointer;font-weight:600;font-size:15px;padding:6px 0}
.mh-field{display:grid;gap:4px;font-size:15px;font-weight:600;margin:8px 0}
.mh-field :is(input,select,textarea){font:inherit;font-weight:400;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;min-height:44px}
.mh-note-list{list-style:none;padding:0;margin:10px 0 0;display:grid;gap:8px;font-size:14px}
.mh-note-list small{color:#64748b;margin-right:6px}
.mh-list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.mh-list li{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;font-size:15px}
.mh-pair-form{display:grid;gap:4px 16px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));align-items:end}
.mh-table-wrap{overflow-x:auto}.mh-table{width:100%;border-collapse:collapse;font-size:15px}.mh-table :is(th,td){padding:10px;text-align:left;border-bottom:1px solid #e2e8f0;vertical-align:top}
</style>
@endsection
