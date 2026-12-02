@extends('layouts.app')
@section('title', 'COMPASS - About P-DAF')

@push('styles')
<style>
    .pdaf-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 340px); gap: 20px; align-items: start; }
    .pdaf-main, .pdaf-aside { display: grid; gap: 20px; min-width: 0; }
    .pdaf-main > .ui-card, .pdaf-aside > .ui-card { margin: 0; }
    .pdaf-org { display: flex; align-items: center; gap: 14px; }
    .pdaf-org img { flex: none; width: 56px; height: 56px; border-radius: 50%; }
    .pdaf-org strong { display: block; font-size: 18px; font-weight: 600; color: #111827; }
    .pdaf-org .pdaf-nowrap { display: inline; margin: 0; font-size: inherit; color: inherit; white-space: nowrap; }
    .pdaf-org div > span { display: block; margin-top: 2px; font-size: 13px; color: #6b7280; }
    .pdaf-overview p { margin: 16px 0 0; font-size: 15px; line-height: 1.7; color: #374151; }
    .pdaf-motto { margin: 18px 0 0; padding: 2px 0 2px 16px; border-left: 3px solid #087341; font-size: 20px; line-height: 1.4; font-weight: 600; color: #163b2d; }

    .pdaf-history { margin: 0; padding: 0; list-style: none; }
    .pdaf-history li { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 20px; padding: 16px 0; border-top: 1px solid #edf0f2; }
    .pdaf-history li:first-child { padding-top: 0; border-top: 0; }
    .pdaf-history li:last-child { padding-bottom: 0; }
    .pdaf-history .pdaf-when { font-size: 13px; font-weight: 600; color: #087341; padding-top: 2px; }
    .compass-ui .pdaf-history h3 { margin: 0; font-size: 15px; font-weight: 600; color: #111827; }
    .pdaf-history p { margin: 4px 0 0; font-size: 14px; line-height: 1.65; color: #4b5563; }

    .pdaf-facts { margin: 0; }
    .pdaf-facts div { display: flex; justify-content: space-between; gap: 16px; padding: 11px 0; border-top: 1px solid #edf0f2; }
    .pdaf-facts div:first-child { border-top: 0; padding-top: 0; }
    .pdaf-facts dt { font-size: 13px; color: #6b7280; }
    .pdaf-facts dd { margin: 0; font-size: 14px; font-weight: 600; color: #111827; text-align: right; }
    .pdaf-facts .pdaf-num { font-variant-numeric: tabular-nums; }

    .pdaf-contact { margin: 0; padding: 0; list-style: none; }
    .pdaf-contact li + li { border-top: 1px solid #edf0f2; }
    .pdaf-contact a { display: grid; grid-template-columns: 20px minmax(0, 1fr) 16px; align-items: center; gap: 12px; padding: 12px 0; color: #111827; text-decoration: none; }
    .pdaf-contact li:first-child a { padding-top: 0; }
    .pdaf-contact li:last-child a { padding-bottom: 0; }
    .pdaf-contact a:hover strong { color: #087341; text-decoration: underline; text-underline-offset: 2px; }
    .pdaf-contact a:focus-visible { outline: 2px solid #087341; outline-offset: 4px; border-radius: 4px; }
    .pdaf-contact svg { width: 18px; height: 18px; color: #4b5563; }
    .pdaf-contact strong { display: block; font-size: 14px; font-weight: 600; }
    .pdaf-contact small { display: block; font-size: 13px; color: #6b7280; overflow-wrap: anywhere; }
    .pdaf-contact .pdaf-go { width: 16px; height: 16px; color: #9ca3af; }
    .pdaf-help { margin: 0; font-size: 13px; line-height: 1.6; color: #6b7280; }
    .pdaf-help a { color: #087341; font-weight: 600; }

    @media (max-width: 1023px) {
        .pdaf-layout { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 600px) {
        .pdaf-history li { grid-template-columns: minmax(0, 1fr); gap: 4px; }
        .pdaf-motto { font-size: 18px; }
    }
</style>
@endpush

@section('content')
    <x-ui.page-header title="About P-DAF" description="Project Dial-a-Friend, the peer-support program behind COMPASS." />

    <div class="pdaf-layout">
        <div class="pdaf-main">
            <x-ui.card class="pdaf-overview">
                <div class="pdaf-org">
                    <img src="{{ asset('images/pdaf/pdaf-seal-160.webp') }}" alt="" width="56" height="56">
                    <div><strong>Project Dial-a-Friend <span class="pdaf-nowrap">(P-DAF)</span></strong><span>Divine Word College of Calapan</span></div>
                </div>
                <p>A student-led peer-support program, now managed by the DWCC Psychology Society. Trained student volunteers listen; advisers supervise every step.</p>
                <blockquote class="pdaf-motto">{{ config('pdaf.motto') }}</blockquote>
            </x-ui.card>

            <x-ui.card title="History">
                <ol class="pdaf-history">
                    @foreach(config('pdaf.history') as $step)
                        <li>
                            <span class="pdaf-when">{{ $step['label'] }}</span>
                            <div><h3>{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        </div>

        <div class="pdaf-aside">
            <x-ui.card title="At a glance">
                <dl class="pdaf-facts">
                    <div><dt>Founded</dt><dd>November 28, 2021</dd></div>
                    <div><dt>Managed by</dt><dd>DWCC Psychology Society</dd></div>
                    <div><dt>Platform</dt><dd>COMPASS</dd></div>
                    @foreach(config('pdaf.stats') as $stat)
                        <div><dt>{{ ucfirst($stat['label']) }}</dt><dd class="pdaf-num">{{ $stat['value'] }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Contact P-DAF">
                <ul class="pdaf-contact" aria-label="Project Dial-a-Friend accounts">
                    @foreach(config('pdaf.links') as $link)
                        <li><a href="{{ $link['url'] }}" @if($link['external']) target="_blank" rel="noopener noreferrer" @endif>
                            @include('partials.pdaf-icon', ['name' => $link['icon']])
                            <span><strong>{{ $link['name'] }}</strong><small>{{ $link['handle'] }}</small></span>
                            <x-ui-icon :name="$link['external'] ? 'external-link' : 'arrow-right'" class="pdaf-go" />
                            @if($link['external'])<span class="sr-only">(opens in a new tab)</span>@endif
                        </a></li>
                    @endforeach
                </ul>
            </x-ui.card>

            <p class="pdaf-help">To talk with a helper, use <a href="{{ route('request.screening') }}">Request Help</a>.</p>
        </div>
    </div>
@endsection
