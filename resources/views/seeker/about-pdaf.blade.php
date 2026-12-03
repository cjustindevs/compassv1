@extends('layouts.app')
@section('title', 'COMPASS - About P-DAF')

@push('styles')
<style>
    .pdaf-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 340px); gap: 20px; align-items: start; }
    .pdaf-main, .pdaf-aside { display: grid; gap: 20px; min-width: 0; }
    .pdaf-main > .ui-card, .pdaf-aside > .ui-card { margin: 0; }

    /* Overview: mint card with the full P-DAF logo fading in on the right (as on the Seeker home). */
    .pdaf-overview { position: relative; overflow: hidden; padding: 28px 30px; border-radius: 20px; border: 1px solid #d5eedc; background: linear-gradient(135deg, #f0f8f2 0%, #e2f5e7 55%, #f5f8f6 100%); }
    .pdaf-overview::after { content: ""; position: absolute; top: 50%; right: 3%; height: 88%; aspect-ratio: 720 / 606; max-width: 40%; transform: translateY(-50%);
        background: url('/images/pdaf/pdaf-logo-full.png') center / contain no-repeat;
        background-image: image-set(url('/images/pdaf/pdaf-logo-full.webp') type('image/webp'), url('/images/pdaf/pdaf-logo-full.png') type('image/png'));
        opacity: .3; -webkit-mask-image: linear-gradient(to right, transparent 0%, #000 55%); mask-image: linear-gradient(to right, transparent 0%, #000 55%); pointer-events: none; }
    .pdaf-overview-copy { position: relative; z-index: 1; max-width: 62%; }
    .pdaf-org { display: flex; align-items: center; gap: 12px; }
    .pdaf-org img { flex: none; width: 44px; height: 44px; border-radius: 50%; }
    .pdaf-org strong { display: block; font-size: 15px; font-weight: 600; color: #163b2d; }
    .pdaf-org small { display: block; font-size: 13px; color: #4b6355; }
    .compass-ui .pdaf-overview .pdaf-motto { margin: 18px 0 0; font-size: 28px; line-height: 1.25; font-weight: 700; letter-spacing: -.02em; color: #0f3a24; }
    .pdaf-overview p:not(.pdaf-motto) { margin: 12px 0 0; font-size: 15px; line-height: 1.65; color: #3d5246; }

    /* History: dated timeline, dots in the P-DAF logo colours; the 2023 pause is hollow and dashed. */
    .pdaf-tone-teal { --tone: #0F8A93; } .pdaf-tone-blue { --tone: #2350C9; } .pdaf-tone-purple { --tone: #6B35C9; }
    .pdaf-tone-green { --tone: #087341; } .pdaf-tone-muted { --tone: #9aa3ae; }
    .pdaf-history { margin: 0; padding: 0; list-style: none; }
    .pdaf-history li { position: relative; display: grid; grid-template-columns: 128px 22px minmax(0, 1fr); column-gap: 14px; padding-bottom: 22px; }
    .pdaf-history li:last-child { padding-bottom: 0; }
    .pdaf-history li:not(:last-child)::before { content: ""; position: absolute; left: 152px; top: 18px; bottom: 0; width: 2px; background: #e3e8ec; }
    .pdaf-history li.pdaf-paused::before { background: repeating-linear-gradient(to bottom, #c4cad1 0 5px, transparent 5px 10px); }
    .pdaf-when { padding-top: 1px; font-size: 13px; font-weight: 600; color: var(--tone); text-align: right; }
    .pdaf-dot { justify-self: center; width: 14px; height: 14px; margin-top: 3px; border-radius: 50%; background: var(--tone); box-shadow: 0 0 0 4px #fff, 0 0 0 5px #e3e8ec; }
    .pdaf-paused .pdaf-dot { background: #fff; border: 2px solid var(--tone); }
    .compass-ui .pdaf-history h3 { margin: 0; font-size: 15px; font-weight: 600; color: #111827; }
    .pdaf-history p { margin: 4px 0 0; font-size: 14px; line-height: 1.65; color: #4b5563; }
    .pdaf-paused h3, .pdaf-paused p { color: #6b7280; }

    /* At a glance. */
    .pdaf-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin: 0 0 16px; }
    .pdaf-stats div { display: grid; align-content: start; padding: 14px; border-radius: 14px; background: #eef8f1; border: 1px solid #d5eedc; }
    .pdaf-stats dd { order: -1; margin: 0; font-size: 28px; line-height: 1.1; font-weight: 700; letter-spacing: -.02em; color: #0f3a24; font-variant-numeric: tabular-nums; }
    .pdaf-stats dt { margin-top: 4px; font-size: 12px; line-height: 1.35; color: #4b6355; }
    .pdaf-facts { margin: 0; }
    .pdaf-facts div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-top: 1px solid #edf0f2; }
    .pdaf-facts dt { font-size: 13px; color: #6b7280; }
    .pdaf-facts dd { margin: 0; font-size: 14px; font-weight: 600; color: #111827; text-align: right; }

    /* Contact. */
    .pdaf-contact { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
    .pdaf-contact a { display: grid; grid-template-columns: 38px minmax(0, 1fr) 16px; align-items: center; gap: 12px; padding: 10px 12px 10px 10px; border-radius: 14px; border: 1px solid #edf0f2; color: #111827; text-decoration: none; }
    .pdaf-contact a:hover { background: #f6faf7; border-color: #d5eedc; }
    .pdaf-contact a:focus-visible { outline: 2px solid #087341; outline-offset: 2px; }
    .pdaf-chip { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 50%; color: #fff; }
    .pdaf-chip svg { width: 18px; height: 18px; }
    .pdaf-chip--facebook { background: #1877F2; } .pdaf-chip--tiktok { background: #111827; } .pdaf-chip--instagram { background: #C13584; } .pdaf-chip--mail { background: #087341; }
    .pdaf-contact strong { display: block; font-size: 14px; font-weight: 600; }
    .pdaf-contact small { display: block; font-size: 12px; color: #6b7280; overflow-wrap: anywhere; }
    .pdaf-contact .pdaf-go { width: 16px; height: 16px; color: #9ca3af; }
    .pdaf-help { margin: 14px 0 0; font-size: 13px; line-height: 1.6; color: #6b7280; }
    .pdaf-help a { color: #087341; font-weight: 600; }

    @media (max-width: 1023px) {
        .pdaf-layout { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 600px) {
        .pdaf-overview { padding: 22px 18px 96px; }
        .pdaf-overview::after { top: auto; bottom: 12px; right: 14px; height: 84px; max-width: none; transform: none; opacity: .22; -webkit-mask-image: none; mask-image: none; }
        .pdaf-overview-copy { max-width: none; }
        .compass-ui .pdaf-overview .pdaf-motto { font-size: 24px; }
        .pdaf-history li { grid-template-columns: 22px minmax(0, 1fr); column-gap: 12px; }
        .pdaf-history li:not(:last-child)::before { left: 10px; }
        .pdaf-when { grid-column: 2; grid-row: 1; text-align: left; margin-bottom: 2px; }
        .pdaf-dot { grid-column: 1; grid-row: 1; }
        .pdaf-history li > div { grid-column: 2; }
    }
</style>
@endpush

@section('content')
    <x-ui.page-header title="About P-DAF" description="Project Dial-a-Friend, the peer-support program behind COMPASS." />

    <div class="pdaf-layout">
        <div class="pdaf-main">
            <section class="pdaf-overview" aria-labelledby="pdafMotto">
                <div class="pdaf-overview-copy">
                    <div class="pdaf-org">
                        <img src="{{ asset('images/pdaf/pdaf-seal-160.webp') }}" alt="" width="44" height="44">
                        <div><strong>Project Dial-a-Friend (P-DAF)</strong><small>Divine Word College of Calapan</small></div>
                    </div>
                    <p class="pdaf-motto" id="pdafMotto" role="heading" aria-level="2">{{ config('pdaf.motto') }}</p>
                    <p>A student-led peer-support program, now managed by the DWCC Psychology Society. Trained student volunteers listen; advisers supervise every step.</p>
                </div>
            </section>

            <x-ui.card title="History">
                <ol class="pdaf-history">
                    @foreach(config('pdaf.history') as $step)
                        <li class="pdaf-tone-{{ $step['tone'] }} {{ $step['state'] === 'paused' ? 'pdaf-paused' : '' }}">
                            <span class="pdaf-when">{{ $step['label'] }}</span>
                            <span class="pdaf-dot" aria-hidden="true"></span>
                            <div><h3>{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        </div>

        <div class="pdaf-aside">
            <x-ui.card title="At a glance">
                <dl class="pdaf-stats">
                    @foreach(config('pdaf.stats') as $stat)
                        <div><dt>{{ ucfirst($stat['label']) }}</dt><dd>{{ $stat['value'] }}</dd></div>
                    @endforeach
                </dl>
                <dl class="pdaf-facts">
                    <div><dt>Founded</dt><dd>November 28, 2021</dd></div>
                    <div><dt>Managed by</dt><dd>DWCC Psychology Society</dd></div>
                    <div><dt>Platform</dt><dd>COMPASS</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card title="Contact P-DAF">
                <ul class="pdaf-contact" aria-label="Project Dial-a-Friend accounts">
                    @foreach(config('pdaf.links') as $link)
                        <li><a href="{{ $link['url'] }}" @if($link['external']) target="_blank" rel="noopener noreferrer" @endif>
                            <span class="pdaf-chip pdaf-chip--{{ $link['icon'] }}" aria-hidden="true">@include('partials.pdaf-icon', ['name' => $link['icon']])</span>
                            <span><strong>{{ $link['name'] }}</strong><small>{!! str_replace('@', '<wbr>@', e($link['handle'])) !!}</small></span>
                            <x-ui-icon :name="$link['external'] ? 'external-link' : 'arrow-right'" class="pdaf-go" />
                            @if($link['external'])<span class="sr-only">(opens in a new tab)</span>@endif
                        </a></li>
                    @endforeach
                </ul>
                <p class="pdaf-help">To talk with a helper, use <a href="{{ route('request.screening') }}">Request Help</a>.</p>
            </x-ui.card>
        </div>
    </div>
@endsection
