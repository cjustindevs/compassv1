@extends('layouts.app')
@section('title', 'COMPASS - About P-DAF')

@push('styles')
<style>
    .pdaf-about { display: grid; gap: 20px; max-width: 1100px; }
    .pdaf-intro { display: grid; grid-template-columns: minmax(0, 1fr) minmax(180px, 280px); align-items: center; gap: 24px; padding: 28px 32px; border-radius: 20px; border: 1px solid #d0f0d8; background: #f0f8f2; }
    .pdaf-intro-label { margin: 0 0 8px; font-size: 13px; font-weight: 600; color: #087341; }
    .pdaf-intro q { display: block; margin: 0; font-size: 28px; line-height: 1.25; font-weight: 700; letter-spacing: -.02em; color: #183d2e; quotes: "“" "”"; }
    .pdaf-intro p { margin: 14px 0 0; font-size: 15px; line-height: 1.7; color: #4b5563; max-width: 60ch; }
    .pdaf-intro img { width: 100%; height: auto; }
    .pdaf-card { padding: 24px 28px; border-radius: 16px; border: 1px solid var(--compass-border, #e5e7eb); background: #fff; }
    .compass-ui .pdaf-card h2 { margin: 0 0 18px; font-size: 18px; font-weight: 700; color: var(--compass-text, #1f2937); }
    .pdaf-history { position: relative; margin: 0; padding: 0; list-style: none; }
    .pdaf-history::before { content: ""; position: absolute; left: 7px; top: 8px; bottom: 8px; width: 3px; border-radius: 3px; background: linear-gradient(180deg, #7b4fd0, #04a052 40%, #087341); }
    .pdaf-history li { position: relative; padding: 0 0 24px 36px; }
    .pdaf-history li:last-child { padding-bottom: 0; }
    .pdaf-history li::before { content: ""; position: absolute; left: 0; top: 2px; width: 17px; height: 17px; border-radius: 50%; background: #fff; border: 3px solid #087341; }
    .pdaf-history b { font-size: 13px; font-weight: 600; color: #087341; }
    .compass-ui .pdaf-history h3 { margin: 4px 0 4px; font-size: 16px; font-weight: 600; color: var(--compass-text, #1f2937); }
    .pdaf-history p { margin: 0; font-size: 14px; line-height: 1.7; color: #4b5563; max-width: 72ch; }
    .pdaf-links { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
    .pdaf-links a { display: flex; align-items: center; gap: 12px; min-height: 56px; padding: 12px 16px; border-radius: 14px; border: 1px solid #e1efe6; background: #f6faf7; color: #183d2e; text-decoration: none; }
    .pdaf-links a:hover { background: #eaf8f0; border-color: #cdebd7; }
    .pdaf-links a:focus-visible { outline: 2px solid #087341; outline-offset: 2px; }
    .pdaf-links svg { flex: none; width: 22px; height: 22px; color: #087341; }
    .pdaf-links strong { display: block; font-size: 15px; font-weight: 600; }
    .pdaf-links small { display: block; font-size: 13px; color: #6b7280; overflow-wrap: anywhere; }
    .pdaf-links-note { margin: 12px 0 0; font-size: 13px; color: #6b7280; }
    @media (max-width: 767px) {
        .pdaf-intro { grid-template-columns: minmax(0, 1fr); padding: 22px 20px; }
        .pdaf-intro img { width: 160px; order: -1; }
        .pdaf-intro q { font-size: 24px; }
        .pdaf-card { padding: 20px; }
    }
</style>
@endpush

@section('content')
    <x-ui.page-header title="About P-DAF" description="Project Dial-a-Friend, the peer-support program behind COMPASS." />

    <div class="pdaf-about">
        <section class="pdaf-intro" aria-labelledby="pdafMotto">
            <div>
                <p class="pdaf-intro-label">The P-DAF motto</p>
                <q id="pdafMotto">Making a difference, one conversation at a time.</q>
                <p>A student-led peer-support program, now managed by the DWCC Psychology Society. Trained student volunteers listen; advisers supervise every step.</p>
            </div>
            <img src="{{ asset('images/pdaf/pdaf-logo-full.webp') }}" alt="Project Dial-a-Friend, established 2021" width="720" height="606">
        </section>

        <section class="pdaf-card" aria-labelledby="pdafStory">
            <h2 id="pdafStory">Our story</h2>
            @include('partials.pdaf-history', ['class' => 'pdaf-history'])
        </section>

        <section class="pdaf-card" aria-labelledby="pdafOnline">
            <h2 id="pdafOnline">Find P-DAF online</h2>
            @include('partials.pdaf-links', ['class' => 'pdaf-links'])
            <p class="pdaf-links-note">Facebook and TikTok open in a new tab. To talk with a helper, use <a href="{{ route('request.screening') }}" class="text-green-700 underline">Request Help</a> here in COMPASS.</p>
        </section>
    </div>
@endsection
