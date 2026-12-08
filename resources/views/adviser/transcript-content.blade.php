@extends('layouts.app')
@section('title', 'Authorized transcript - COMPASS')
@section('content')
@include('partials.sensitive-guard', ['page' => 'Session transcript', 'target' => $session])
@php
    $helperName = $session->helper?->full_name ?: 'Helper';
    $sessionDate = ($session->created_date ?? $session->created_at)?->copy()->timezone('Asia/Manila');
    $lastDay = null;
    $verifiedAt = $session->transcript_verified_at?->copy()->timezone('Asia/Manila');
    $verifiedBy = $session->transcript_verified_by ? \App\Models\Adviser::find($session->transcript_verified_by)?->full_name : null;
@endphp
<div class="adviser-page-content at-page">
    <x-ui.page-header :title="$session->reference_number.' transcript'" description="Temporary, audited access: this authorization lasts ten minutes and requires current supervision. Dates and message times below use Philippine Time." :back-href="route('adviser.transcripts')" back-label="Back to transcript access" />
    <x-ui.card>
        <dl class="ui-summary">
            <div><dt>Reference</dt><dd>{{ $session->reference_number }}</dd></div>
            <div><dt>Helper</dt><dd>{{ $helperName }}</dd></div>
            <div><dt>Seeker</dt><dd>{{ $transcript['seeker_alias'] }}</dd></div>
            <div><dt>Session date</dt><dd>{{ $sessionDate?->format('M d, Y g:i A') ?? 'Date not recorded' }} PHT</dd></div>
            <div><dt>Verification</dt><dd><x-ui.badge :tone="$session->transcript_verified ? 'green' : 'amber'">{{ $session->transcript_verified ? 'Verified' : 'Not verified' }}</x-ui.badge></dd></div>
        </dl>
    </x-ui.card>
    <x-ui.card class="at-reader" title="Session conversation" :subtitle="count($transcript['messages']).' '.(count($transcript['messages'])===1 ? 'message' : 'messages').' / In recorded order'">
        @if(count($transcript['messages']))
        <div class="at-find" role="search" aria-label="Search this conversation">
            <label class="ui-field at-find-field"><span class="ui-field-label">Search this conversation</span><input type="search" id="at-find-input" autocomplete="off" placeholder="A word or phrase"></label>
            <span id="at-find-status" class="at-find-status" aria-live="polite"></span>
            <span class="at-find-nav">
                <x-ui.icon-button icon="arrow-up" label="Previous match" id="at-find-prev" disabled />
                <x-ui.icon-button icon="arrow-down" label="Next match" id="at-find-next" disabled />
            </span>
        </div>
        @endif
        <div class="at-conversation" role="region" aria-label="Authorized session transcript" tabindex="0">
            <ol class="at-messages">
            @forelse($transcript['messages'] as $message)
                @php
                    $time = !empty($message['timestamp']) ? \Illuminate\Support\Carbon::parse($message['timestamp'], config('app.timezone','UTC'))->timezone('Asia/Manila') : null;
                    $day = $time?->format('Y-m-d');
                    $isHelper = $message['sender_type']==='helper';
                @endphp
                @if($day !== $lastDay && $time)<li class="at-day">{{ $time->format('M d, Y') }}</li>@endif
                @php
                    $lastDay = $day;
                @endphp
                <li class="at-message {{ $isHelper ? 'at-message-helper' : '' }}">
                    <header><strong>{{ $isHelper ? $helperName : $transcript['seeker_alias'] }}</strong><span>{{ $isHelper ? 'Helper' : 'Seeker' }}</span>@if($time)<time datetime="{{ $time->toIso8601String() }}" title="{{ $time->format('M d, Y g:i A') }} PHT">{{ $time->format('g:i A') }}</time>@else<span>Time not recorded</span>@endif</header>
                    <p>{{ $message['message'] }}</p>
                </li>
            @empty<li class="ui-card-sub">No messages were recorded for this session.</li>@endforelse
            </ol>
        </div>
        @if($session->transcript_verified)
        <footer class="at-reader-footer">
            <div>
                <h2>Verified</h2>
                <p class="ui-card-sub">{{ $verifiedBy ?? 'An Adviser' }}@if($verifiedAt) on {{ $verifiedAt->format('M d, Y g:i A') }} PHT @endif. Competency evaluations remain separate.</p>
                @if($session->transcript_verification_note)<p class="at-verify-note">{{ $session->transcript_verification_note }}</p>@endif
            </div>
            <a class="btn-secondary" href="{{ route('adviser.transcripts') }}">Back to transcripts</a>
        </footer>
        @else
        <form method="POST" action="{{ route('adviser.transcript.verify', $session->id) }}" class="at-verify">
            @csrf
            <div class="at-verify-text"><h2>Mark verified</h2><p class="ui-card-sub">Confirm this transcript matches the conversation. Competency evaluations remain separate.</p></div>
            <label class="ui-field at-verify-field" for="verify-note"><span class="ui-field-label">Note (optional)</span>
                <textarea id="verify-note" name="note" rows="2" maxlength="500" aria-describedby="verify-note-hint" placeholder="What you checked, or anything the next reviewer should know"></textarea>
                <span id="verify-note-hint" class="at-verify-hint">Up to 500 characters. Shown on the transcripts list. Avoid identity details.</span>
            </label>
            <div class="at-verify-actions"><button type="submit" class="btn-primary"><x-ui-icon name="check" /> Mark verified</button></div>
        </form>
        @endif
    </x-ui.card>
</div>
<style>
.at-find{display:flex;flex-wrap:wrap;align-items:end;gap:8px 12px;margin-bottom:12px}
.at-find-field{flex:1 1 260px;min-width:0;margin:0}
.at-find-status{font-size:13px;color:#53665a;min-height:20px;padding-bottom:10px}
.at-find-nav{display:inline-flex;gap:6px;padding-bottom:2px}
.at-messages mark{background:#fff1b8;color:inherit;border-radius:3px;padding:0 1px}
.at-messages mark.is-current{background:#f5b700;box-shadow:0 0 0 2px #f5b700}
.at-verify{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.4fr) auto;gap:12px 20px;align-items:start;padding-top:20px}
.at-verify-actions{align-self:center}
.at-verify-text h2,.at-reader-footer h2{font-size:16px;margin:0 0 4px}
.at-verify-field{margin:0}
.at-verify-field textarea{resize:vertical;min-height:64px}
.at-verify-hint{display:block;margin-top:4px;font-size:12px;color:#53665a}
.at-verify-note{margin:8px 0 0;padding:8px 12px;border-left:3px solid #00994f;background:#f4faf6;font-size:13px;white-space:pre-wrap;overflow-wrap:anywhere}
@media(max-width:900px){.at-verify{grid-template-columns:1fr}.at-verify-actions .btn-primary{width:100%;justify-content:center}}
</style>
<script>
(() => {
    const input = document.getElementById('at-find-input');
    if (!input) return;
    const box = document.querySelector('.at-conversation');
    const bodies = Array.from(document.querySelectorAll('.at-messages .at-message > p'));
    bodies.forEach((p) => { p.dataset.text = p.textContent; });
    const status = document.getElementById('at-find-status');
    const prev = document.getElementById('at-find-prev');
    const next = document.getElementById('at-find-next');
    let marks = [];
    let current = -1;
    const show = (i) => {
        marks[current]?.classList.remove('is-current');
        current = (i + marks.length) % marks.length;
        const mark = marks[current];
        mark.classList.add('is-current');
        const top = mark.getBoundingClientRect().top - box.getBoundingClientRect().top + box.scrollTop;
        box.scrollTo({ top: Math.max(0, top - box.clientHeight / 3), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        status.textContent = (current + 1) + ' of ' + marks.length + (marks.length === 1 ? ' match' : ' matches');
    };
    const search = () => {
        const term = input.value.trim().toLowerCase();
        marks = []; current = -1;
        bodies.forEach((p) => {
            const text = p.dataset.text;
            p.textContent = '';
            if (!term) { p.textContent = text; return; }
            const lower = text.toLowerCase();
            let from = 0; let at;
            while ((at = lower.indexOf(term, from)) !== -1) {
                p.append(text.slice(from, at));
                const mark = document.createElement('mark');
                mark.textContent = text.slice(at, at + term.length);
                p.append(mark); marks.push(mark);
                from = at + term.length;
            }
            p.append(text.slice(from));
        });
        prev.disabled = next.disabled = marks.length < 2;
        if (!term) { status.textContent = ''; return; }
        if (!marks.length) { status.textContent = 'No matches'; return; }
        show(0);
    };
    let timer;
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 150); });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && marks.length) { event.preventDefault(); show(current + (event.shiftKey ? -1 : 1)); }
    });
    prev.addEventListener('click', () => marks.length && show(current - 1));
    next.addEventListener('click', () => marks.length && show(current + 1));
})();
</script>
@endsection
