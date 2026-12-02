@extends('layouts.app')
@section('title', 'COMPASS - About P-DAF')

@push('styles')
<style>
    /* P-DAF's own space inside COMPASS: the teal, blue and purple of the P-DAF logo, a phone-cord
       history (the line goes quiet in 2023 and reconnects in 2025) and speed-dial contact keys. */
    .pdaf-page { --pdaf-teal: #0F7C86; --pdaf-blue: #2350C9; --pdaf-purple: #6B35C9; --pdaf-green: #2F7D32; --pdaf-muted: #98A2AE;
        --pdaf-ink: #172033; --pdaf-text: #4A5465; display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 360px); gap: 18px; align-items: start; }
    .pdaf-tone-teal { --tone: var(--pdaf-teal); --tone-soft: #E3F4F5; }
    .pdaf-tone-blue { --tone: var(--pdaf-blue); --tone-soft: #E8EEFC; }
    .pdaf-tone-purple { --tone: var(--pdaf-purple); --tone-soft: #EFE8FB; }
    .pdaf-tone-green { --tone: var(--pdaf-green); --tone-soft: #E6F3E6; }
    .pdaf-tone-muted { --tone: var(--pdaf-muted); --tone-soft: #F1F3F5; }

    /* Band in the P-DAF logo colours. */
    .pdaf-band { grid-column: 1 / -1; position: relative; overflow: hidden; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 28px;
        padding: 24px 28px; border-radius: 22px; color: #fff; background: linear-gradient(115deg, #0F7C86 0%, #1F48B8 55%, #5A2DB8 100%); }
    .pdaf-band-cord { position: absolute; right: 300px; bottom: -34px; width: 420px; height: 120px; color: rgba(255, 255, 255, .1); pointer-events: none; }
    .pdaf-band-logo { position: relative; display: grid; place-items: center; width: 132px; height: 112px; border-radius: 18px; background: #fff; }
    .pdaf-band-logo img { width: 112px; height: auto; }
    .pdaf-band-copy { position: relative; min-width: 0; }
    .compass-ui .pdaf-page .pdaf-band .pdaf-motto { margin: 0; font-size: 32px; line-height: 1.15; font-weight: 800; letter-spacing: -.025em; color: #fff; }
    .pdaf-band-copy p:not(.pdaf-motto) { margin: 10px 0 0; font-size: 14px; line-height: 1.55; color: rgba(255, 255, 255, .86); }
    .pdaf-band-stats { position: relative; display: grid; gap: 2px; margin: 0; padding-left: 24px; border-left: 1px solid rgba(255, 255, 255, .28); }
    .pdaf-band-stats div { display: flex; align-items: baseline; gap: 10px; }
    .pdaf-band-stats dd { margin: 0; min-width: 40px; font-size: 24px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
    .pdaf-band-stats dt { font-size: 13px; color: rgba(255, 255, 255, .86); }

    .pdaf-panel { padding: 22px 24px; border-radius: 18px; border: 1px solid #E4E8EE; background: #fff; }
    .compass-ui .pdaf-page .pdaf-panel h2 { margin: 0; font-size: 18px; font-weight: 700; color: var(--pdaf-ink); }
    .pdaf-panel-sub { margin: 2px 0 18px; font-size: 13px; color: var(--pdaf-text); }

    /* The line so far: year | node and cord | story. */
    .pdaf-line { margin: 0; padding: 0; list-style: none; }
    .pdaf-line li { position: relative; display: grid; grid-template-columns: 76px 34px minmax(0, 1fr); column-gap: 10px; padding-bottom: 22px; }
    .pdaf-line li:last-child { padding-bottom: 0; }
    .pdaf-year { text-align: right; padding-top: 1px; }
    .pdaf-year strong { display: block; font-size: 20px; line-height: 1.1; font-weight: 800; letter-spacing: -.02em; color: var(--tone); font-variant-numeric: tabular-nums; }
    .pdaf-year small { display: block; margin-top: 2px; font-size: 12px; font-weight: 600; color: var(--pdaf-text); }
    .pdaf-node { position: relative; z-index: 1; justify-self: center; display: grid; place-items: center; width: 22px; height: 22px; margin-top: 1px; border-radius: 50%; background: var(--tone); box-shadow: 0 0 0 4px var(--tone-soft); }
    .pdaf-node::after { content: ""; width: 8px; height: 8px; border-radius: 50%; background: #fff; }
    .pdaf-node--phone { width: 30px; height: 30px; margin-top: -3px; color: #fff; }
    .pdaf-node--phone::after { display: none; }
    .pdaf-node--phone .compass-icon { width: 16px; height: 16px; }
    .pdaf-state-paused .pdaf-node { background: #fff; border: 3px dashed var(--pdaf-muted); box-shadow: none; }
    .pdaf-state-paused .pdaf-node::after { display: none; }
    /* Coiled phone cord from each node down to the next one. */
    .pdaf-line li:not(:last-child)::after { content: ""; position: absolute; left: 86px; width: 34px; top: 30px; bottom: -6px; background: var(--tone);
        -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='34' height='18'%3E%3Cpath d='M17 0c8 1 8 8 0 9s-8 8 0 9' fill='none' stroke='%23000' stroke-width='2.2' stroke-linecap='round'/%3E%3C/svg%3E") repeat-y center top / 34px 18px;
        mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='34' height='18'%3E%3Cpath d='M17 0c8 1 8 8 0 9s-8 8 0 9' fill='none' stroke='%23000' stroke-width='2.2' stroke-linecap='round'/%3E%3C/svg%3E") repeat-y center top / 34px 18px; }
    /* The hiatus: the line goes quiet (a dashed, grey segment). */
    .pdaf-line li.pdaf-state-paused:not(:last-child)::after { left: 102px; width: 2px; -webkit-mask: none; mask: none;
        background: repeating-linear-gradient(to bottom, var(--pdaf-muted) 0 6px, transparent 6px 12px); }
    .compass-ui .pdaf-page .pdaf-line h3 { margin: 0; font-size: 16px; font-weight: 700; color: var(--pdaf-ink); }
    .pdaf-state-paused h3, .pdaf-state-paused p { color: #6B7480; }
    .pdaf-line p { margin: 4px 0 0; font-size: 14px; line-height: 1.6; color: var(--pdaf-text); }
    .pdaf-flag { display: inline-flex; align-items: center; gap: 6px; margin-left: 8px; padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; vertical-align: 2px; color: var(--tone); background: var(--tone-soft); }

    /* Speed dial: phone-keypad keys for P-DAF's accounts. */
    .pdaf-side { position: sticky; top: 16px; }
    .pdaf-dial { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
    .pdaf-dial a { display: grid; grid-template-columns: 52px minmax(0, 1fr) auto; align-items: center; gap: 12px; padding: 8px 12px 8px 8px; border-radius: 16px; border: 1px solid #E4E8EE; color: var(--pdaf-ink); text-decoration: none; }
    .pdaf-dial a:hover { border-color: var(--tone); background: var(--tone-soft); }
    .pdaf-dial a:focus-visible { outline: 2px solid var(--tone); outline-offset: 2px; }
    .pdaf-key { display: grid; place-items: center; align-content: center; gap: 1px; width: 52px; height: 52px; border-radius: 14px; color: var(--tone); background: var(--tone-soft);
        border: 1px solid color-mix(in srgb, var(--tone) 25%, transparent); border-bottom-width: 3px; }
    .pdaf-key b { font-size: 18px; line-height: 1; font-weight: 800; }
    .pdaf-key svg { width: 14px; height: 14px; }
    .pdaf-dial strong { display: block; font-size: 15px; font-weight: 700; }
    .pdaf-dial small { display: block; font-size: 12px; color: var(--pdaf-text); overflow-wrap: anywhere; }
    .pdaf-dial span:has(> small) { min-width: 0; }
    .pdaf-dial .pdaf-go { width: 16px; height: 16px; color: #8A94A3; }
    .pdaf-talk { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; margin-top: 16px; }
    .pdaf-side-note { margin: 10px 0 0; font-size: 12px; line-height: 1.5; color: var(--pdaf-text); text-align: center; }

    @media (max-width: 1100px) {
        .pdaf-band { grid-template-columns: auto minmax(0, 1fr); }
        .pdaf-band-stats { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px 28px; padding: 14px 0 0; border-left: 0; border-top: 1px solid rgba(255, 255, 255, .28); }
    }
    @media (max-width: 1023px) {
        .pdaf-page { grid-template-columns: minmax(0, 1fr); }
        .pdaf-side { position: static; }
    }
    @media (max-width: 600px) {
        .pdaf-band { grid-template-columns: minmax(0, 1fr); gap: 16px; padding: 20px; }
        .pdaf-band-logo { width: 96px; height: 82px; border-radius: 14px; }
        .pdaf-band-logo img { width: 80px; }
        .compass-ui .pdaf-page .pdaf-band .pdaf-motto { font-size: 24px; }
        .pdaf-band-stats { gap: 6px 18px; }
        .pdaf-band-stats dd { font-size: 20px; min-width: 0; }
        .pdaf-panel { padding: 18px 16px; }
        .pdaf-line li { grid-template-columns: 66px 30px minmax(0, 1fr); column-gap: 8px; }
        .pdaf-line li:not(:last-child)::after { left: 74px; width: 30px; }
        .pdaf-line li.pdaf-state-paused:not(:last-child)::after { left: 88px; width: 2px; }
        .pdaf-year small { font-size: 11px; letter-spacing: -.01em; }
        .pdaf-year strong { font-size: 16px; }
        .pdaf-flag { margin: 4px 0 0; }
        .pdaf-flag-wrap { display: block; }
    }
</style>
@endpush

@section('content')
    <x-ui.page-header title="About P-DAF" description="Project Dial-a-Friend, the peer-support program behind COMPASS." />

    <div class="pdaf-page">
        <section class="pdaf-band" aria-labelledby="pdafMotto">
            <svg class="pdaf-band-cord" viewBox="0 0 420 120" aria-hidden="true" focusable="false"><path d="M0 96c30-2 40-40 70-40s30 46 60 46 34-60 66-60 30 60 62 60 32-66 64-66 34 52 98 40" fill="none" stroke="currentColor" stroke-width="10" stroke-linecap="round"/></svg>
            <div class="pdaf-band-logo"><img src="{{ asset('images/pdaf/pdaf-logo-full.webp') }}" alt="Project Dial-a-Friend, established 2021" width="720" height="606"></div>
            <div class="pdaf-band-copy">
                <p class="pdaf-motto" id="pdafMotto" role="heading" aria-level="2">{{ config('pdaf.motto') }}</p>
                <p>A student-led peer-support program, now managed by the DWCC Psychology Society. Trained student volunteers listen; advisers supervise every step.</p>
            </div>
            <dl class="pdaf-band-stats" aria-label="Project Dial-a-Friend as of 2026">
                @foreach(array_slice(config('pdaf.stats'), 0, 3) as $stat)
                    <div><dd>{{ $stat['value'] }}</dd><dt>{{ $stat['label'] }}</dt></div>
                @endforeach
            </dl>
        </section>

        <section class="pdaf-panel" aria-labelledby="pdafStory">
            <h2 id="pdafStory">The line so far</h2>
            <p class="pdaf-panel-sub">How P-DAF grew from a pandemic hotline to COMPASS.</p>
            <ol class="pdaf-line">
                @foreach(config('pdaf.history') as $step)
                    <li class="pdaf-tone-{{ $step['tone'] }} {{ $step['state'] ? 'pdaf-state-'.$step['state'] : '' }}">
                        <div class="pdaf-year">
                            @if($step['year'])<strong>{{ $step['year'] }}</strong>@endif
                            @if($step['note'])<small>{{ $step['note'] }}</small>@endif
                        </div>
                        @if($loop->last)
                            <span class="pdaf-node pdaf-node--phone" aria-hidden="true"><x-ui-icon name="phone" /></span>
                        @else
                            <span class="pdaf-node" aria-hidden="true"></span>
                        @endif
                        <div>
                            <h3>{{ $step['title'] }}
                                @if($step['state'] === 'paused')<span class="pdaf-flag-wrap"><span class="pdaf-flag">The line went quiet</span></span>@endif
                                @if($step['state'] === 'reconnected')<span class="pdaf-flag-wrap"><span class="pdaf-flag">Back on the line</span></span>@endif
                            </h3>
                            <p>{{ $step['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <aside class="pdaf-panel pdaf-side" aria-labelledby="pdafDial">
            <h2 id="pdafDial">Speed dial</h2>
            <p class="pdaf-panel-sub">Reach Project Dial-a-Friend directly.</p>
            <ul class="pdaf-dial" aria-label="Project Dial-a-Friend accounts">
                @foreach(config('pdaf.links') as $link)
                    <li class="pdaf-tone-{{ $link['tone'] }}"><a href="{{ $link['url'] }}" @if($link['external']) target="_blank" rel="noopener noreferrer" @endif>
                        <span class="pdaf-key" aria-hidden="true"><b>{{ $loop->iteration }}</b>@include('partials.pdaf-icon', ['name' => $link['icon']])</span>
                        <span><strong>{{ $link['name'] }}</strong><small>{!! str_replace('@', '<wbr>@', e($link['handle'])) !!}</small></span>
                        <x-ui-icon :name="$link['external'] ? 'external-link' : 'arrow-right'" class="pdaf-go" />
                        @if($link['external'])<span class="sr-only">(opens in a new tab)</span>@endif
                    </a></li>
                @endforeach
            </ul>
            <a href="{{ route('request.screening') }}" class="btn-primary pdaf-talk"><x-ui-icon name="message" /> Talk with a helper</a>
            <p class="pdaf-side-note">Requests go to a P-DAF helper on duty here in COMPASS.</p>
        </aside>
    </div>
@endsection
