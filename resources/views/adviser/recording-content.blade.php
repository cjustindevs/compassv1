@extends('layouts.app')
@section('title', 'Call recordings - COMPASS')
@section('content')
@include('partials.sensitive-guard', ['page' => 'Call recording', 'target' => $session])
@php
    $helperName = $session->helper?->full_name ?: 'Helper';
    $sessionDate = ($session->created_date ?? $session->created_at)?->copy()->timezone('Asia/Manila');
    $clock = fn (?int $seconds) => $seconds === null ? '—' : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
@endphp
<div class="adviser-page-content at-page">
    <x-ui.page-header :title="$session->reference_number.' call recordings'" description="Temporary, audited access: this authorization lasts ten minutes and requires current supervision. Each recording you play is logged. Times are Philippine Time." :back-href="route('adviser.transcripts')" back-label="Back to transcript access" />
    <x-ui.card>
        <dl class="ui-summary">
            <div><dt>Reference</dt><dd>{{ $session->reference_number }}</dd></div>
            <div><dt>Helper</dt><dd>{{ $helperName }}</dd></div>
            <div><dt>Seeker</dt><dd>{{ $session->seeker?->generated_alias ?? 'Seeker' }}</dd></div>
            <div><dt>Session date</dt><dd>{{ $sessionDate?->format('M d, Y g:i A') ?? 'Date not recorded' }} PHT</dd></div>
        </dl>
    </x-ui.card>
    <x-ui.card title="Recordings" :subtitle="$recordings->count().' '.($recordings->count() === 1 ? 'recording' : 'recordings').'. A new recording starts if the call reconnects or the Helper reloads the page.'">
        <ol class="rc-list">
        @foreach($recordings as $recording)
            @php $start = $recording->started_at?->copy()->timezone('Asia/Manila'); @endphp
            <li class="rc-item">
                <div class="rc-meta">
                    <strong>Recording {{ $loop->iteration }}</strong>
                    <span>@if($start)<time datetime="{{ $start->toIso8601String() }}">{{ $start->format('M d, Y g:i A') }}</time>@endif · {{ $clock($recording->durationSeconds()) }} long</span>
                    <span class="rc-expiry">Deleted automatically on {{ $recording->expires_at?->copy()->timezone('Asia/Manila')->format('M d, Y') }}</span>
                </div>
                <audio class="rc-player" controls preload="none" controlsList="nodownload" src="{{ route('adviser.recording.audio', [$session->id, $recording->id]) }}">Your browser cannot play this recording.</audio>
            </li>
        @endforeach
        </ol>
    </x-ui.card>
</div>
<style>
.rc-list{list-style:none;margin:0;padding:0;display:grid;gap:12px}
.rc-item{display:grid;gap:8px;padding:12px 14px;border:1px solid #dfe8e2;border-radius:12px;background:#fbfdfc}
.rc-meta{display:flex;flex-wrap:wrap;gap:4px 14px;align-items:baseline;font-size:14px;color:#2f3f35}
.rc-meta strong{font-size:15px;color:#14261b}
.rc-expiry{font-size:12px;color:#53665a}
.rc-player{width:100%}
</style>
@endsection
