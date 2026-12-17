<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – Referrals and Appointments</title>

    <!-- Tailwind -->
    <!-- Google Fonts -->
    <style>
        *{font-family:Inter,sans-serif;box-sizing:border-box}body{margin:0;background:#f8fbf9;color:#163b2d}
        .main-content{margin-left: var(--sidebar-w, 264px);padding:24px 32px 48px;min-height:100vh}.referrals-content{width:100%;max-width:none;margin:0}
        .referrals-intro{font-size:14px;line-height:1.6;color:#64748b;margin:0 0 18px;max-width:760px}
        .referrals-wait-note{display:flex;gap:8px;align-items:flex-start;margin:-6px 0 18px;padding:10px 12px;border-radius:10px;background:#f0fdf4;color:#14532d;font-size:14px;line-height:1.5;max-width:760px}.referrals-wait-note .compass-icon{flex:none;margin-top:2px}
        .referral-card{background:#fff;border:1px solid #dfe8e2;border-radius:14px;padding:20px;margin-bottom:16px;min-width:0}
        .referral-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:16px}.referral-heading h2{font-size:18px;font-weight:700;margin:0 0 4px}.referral-meta{font-size:12px;color:#64748b;margin:0}
        .referral-wait{margin-top:10px;background:#f2f8ff;border:1px solid #c9ddf5;border-radius:10px;padding:10px 12px}.referral-wait strong{color:#1c4f8a;font-size:14px}.referral-wait p{margin:4px 0 0;font-size:13px;color:#33506e;line-height:1.5}
        .status-badge{display:inline-flex;align-items:center;white-space:nowrap;font-size:12px;font-weight:600;border-radius:20px;background:#eaf8f0;color:#027039;padding:5px 10px}.status-badge.muted{background:#f1f5f3;color:#52645a}
        .referral-overview{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,1fr);gap:20px;align-items:start}.referral-overview>*{min-width:0}
        .referral-card h3{font-size:14px;font-weight:700;margin:0 0 8px}.referral-card p{font-size:14px;line-height:1.6;overflow-wrap:anywhere}.referral-summary{white-space:pre-wrap;margin:0 0 16px;color:#475569}
        .referral-facts{display:flex;gap:24px;flex-wrap:wrap;margin:0}.referral-facts dt{font-size:12px;color:#64748b;margin-bottom:4px}.referral-facts dd{margin:0;font-size:14px;font-weight:600}
        .referral-decision{padding:16px;border:1px solid #cce7d6;background:#f6fcf8;border-radius:10px}.referral-decision p{margin:0 0 10px}
        .referral-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}.referral-actions form{margin:0}.page-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 16px;min-height:42px;border:1px solid #049b50;border-radius:9px;background:#049b50;color:white;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer}.page-button:hover{background:#037d41}.page-button.light{background:white;color:#08763f;border-color:#cce3d5}.page-button.danger{background:white;color:#b42332;border-color:#eabdc2}.page-button:focus-visible,summary:focus-visible{outline:2px solid #078749;outline-offset:3px}
        .referral-decision .rv-consent-terms__list{list-style:disc;padding-left:18px;margin:12px 0 0;font-size:13px;color:#475569;line-height:1.6}.referral-decision .rv-consent-terms__list li+li{margin-top:6px}
        .referral-details{border-top:1px solid #e6ede8;margin-top:18px;padding-top:14px}.referral-details summary{cursor:pointer;font-size:13px;font-weight:600;color:#08763f}.referral-details[open]>summary{margin-bottom:12px}.referral-details>section{margin:0;border:0;padding:0}.referral-details dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.referral-details dl>div{min-width:0;margin:0!important}.referral-details dt{font-size:12px;color:#64748b;margin-bottom:4px}.referral-details dd{margin:0;font-size:14px;line-height:1.6;overflow-wrap:anywhere}
        .referral-coordination{background:#f5f9f7;border-radius:10px;padding:14px;margin:14px 0}.referral-coordination p{margin:0}.referral-empty{text-align:center;padding:36px 16px}.referral-empty h2{font-size:18px}.referral-flash{padding:12px 16px;border:1px solid #cce7d6;background:#eaf8f0;border-radius:10px;margin-bottom:16px;font-size:14px}
        .hamburger{display:none;background:none;border:0;font-size:24px;color:#374151;cursor:pointer;padding:4px}.sidebar-overlay{display:none;position:fixed;inset:0;background:#0004;z-index:99}.sidebar-overlay.active{display:block}
        @media(min-width:769px){.sidebar-overlay{display:none!important}}@media(max-width:1100px){.referral-overview{grid-template-columns:1fr}.main-content{padding-left:24px;padding-right:24px}}@media(max-width:768px){.main-content{margin-left:0;padding:16px 16px 40px}.hamburger{display:block}.referral-card{padding:16px}.referral-details dl{grid-template-columns:1fr}.referral-actions>*{flex:1 1 auto}.referral-actions form .page-button{width:100%}.referral-heading{flex-wrap:wrap}}
        /* QA Dec 12: tidier cards, less text at once. */
        .referrals-group-title{font-size:15px;font-weight:700;color:#163b2d;margin:22px 0 10px}
        .referral-heading h2{font-size:18px}.referral-heading .referral-meta+.referral-meta{margin-top:2px}
        .referral-card .referral-facts{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px}
        .referral-card .referral-facts>div{display:inline-flex;align-items:baseline;gap:6px;padding:4px 10px;border-radius:999px;background:#f1f6f3}
        .referral-card .referral-facts dt{margin:0;font-size:12px;color:#5f7168}.referral-card .referral-facts dd{margin:0;font-size:13px;font-weight:600;color:#163b2d}
        .referral-card h3,.referral-card .referral-decision h3{font-size:15px!important;font-weight:700;line-height:1.35;margin:0 0 6px}.referral-card .referral-summary{margin:0}
        .referral-more{margin-top:6px}.referral-more summary{cursor:pointer;font-size:13px;font-weight:600;color:#08763f}.referral-more p{margin:8px 0 0;color:#475569;white-space:pre-wrap}
        .referral-status{display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border-radius:12px;border:1px solid #c9ddf5;background:#f4f8fe}.referral-status.is-done{border-color:#bfe3cc;background:#f1faf4}.referral-status-icon{display:inline-grid;place-items:center;flex:none;width:36px;height:36px;border-radius:50%;background:#dbe8fb;color:#1c4f8a}.referral-status.is-done .referral-status-icon{background:#d7f0df;color:#087341}.referral-status strong{display:block;font-size:15px;color:#163b5e}.referral-status.is-done strong{color:#0b4a2a}.referral-status p{margin:4px 0 0!important;color:#334155}.referral-status .referral-status-meanwhile{font-size:13px;color:#5f7168}
        .referral-step{padding:14px 16px;border:1px solid #e3ebe6;border-radius:12px}.referral-step h3{margin:0 0 4px}.referral-step>p{margin:0;color:#475569}.referral-optional{font-weight:500;color:#64748b;font-size:13px}.referral-required{display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#fff4e5;color:#8a4b00;font-size:12px;font-weight:600;vertical-align:middle}
        .referral-status.is-action{border-color:#f3d19c;background:#fffaf1}.referral-status.is-action .referral-status-icon{background:#fdebc8;color:#8a4b00}.referral-status.is-action strong{color:#6b3a00}.referral-step .referral-actions{margin-top:12px}
        .referral-next{display:grid;gap:12px;margin-top:16px}.referral-next>p{margin:0;color:#334155}.referral-next .referral-actions{margin-top:0}.referral-next .referral-coordination{margin:0}
        .referral-decision .rv-consent-terms__list{font-size:13px}
        .referral-past{margin-top:8px}.referral-past>.page-button{margin-top:6px}
        .referral-past-item{background:#fff;border:1px solid #dfe8e2;border-radius:12px;margin-bottom:8px}
        .referral-past-item>summary{display:flex;align-items:center;gap:12px;padding:12px 16px;cursor:pointer;list-style:none}
        .referral-past-item>summary::-webkit-details-marker{display:none}
        .referral-past-item>summary::before{content:"";width:8px;height:8px;border-right:2px solid #5f7168;border-bottom:2px solid #5f7168;transform:rotate(-45deg);transition:transform .15s;flex:none}
        .referral-past-item[open]>summary::before{transform:rotate(45deg)}
        .referral-past-item>summary .status-badge{margin-left:auto}
        .referral-past-item>.referral-card{border:0;border-top:1px solid #edf2ef;border-radius:0 0 12px 12px;margin:0}
        .back-to-chat{white-space:nowrap}.back-to-chat .compass-icon{width:18px;height:18px}
        @media(max-width:768px){.referrals-topbar{flex-wrap:wrap;row-gap:12px}.referrals-topbar>:last-child:not(:empty){width:100%}.back-to-chat{width:auto;padding:8px 14px;min-height:40px}}
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
</head>
<body>

    @include('partials.sidebar', [
        'active' => ['seeker.referrals'],
        'role'   => 'Help Seeker',
    ])

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <div class="referrals-content">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-6 referrals-topbar">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">Referrals and Appointments</h1>
                    <p class="text-sm text-gray-500 hidden sm:block">Review recommendations for professional support. You decide whether to proceed.</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                @if($chatUrl)
                    {{-- QA Dec 12: return to the live chat without hunting through the menu. --}}
                    <a href="{{ $chatUrl }}" class="page-button back-to-chat" data-back-to-chat><x-ui-icon name="arrow-left" /> Back to Chat</a>
                @endif
            </div>
        </div>

            <p class="referrals-wait-note"><x-ui-icon name="clock" /> After you agree, please wait for the Professional to contact you. You will get a notification when they do.</p>
            @if(session('success'))<div role="status" class="referral-flash">{{ session('success') }}</div>@endif
            @if($errors->any())<div role="alert" class="referral-flash">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

            @php
                // Open referrals first; closed, declined and completed ones fold into "Past referrals" (QA Dec 12: less text at once).
                [$pastReferrals, $openReferrals] = $referrals->partition(fn ($r) => in_array($r->status, ['closed', 'declined', 'completed', 'withdrawn'], true));
            @endphp
            @if($openReferrals->isNotEmpty())
                <h2 class="referrals-group-title">Needs your attention</h2>
            @endif
            @forelse($openReferrals as $referral)
                @include('seeker.partials.referral-card', ['referral' => $referral, 'referrals' => $referrals, 'past' => false])
            @empty
                <div class="referral-card referral-empty">@if($pastReferrals->isEmpty())<h2>No referral decisions yet</h2><p>Recommendations will appear here when they are ready for review.</p>@else<h2>Nothing needs your decision right now</h2><p>Your earlier referrals are listed below.</p>@endif</div>
            @endforelse

            @if($pastReferrals->isNotEmpty())
                <section class="referral-past" aria-labelledby="past-referrals-title">
                    <h2 class="referrals-group-title" id="past-referrals-title">Past referrals</h2>
                    @foreach($pastReferrals as $referral)
                        <details class="referral-past-item">
                            <summary><strong>Referral #{{ $referral->id }}</strong><span class="referral-meta">{{ $referral->referral_date?->timezone('Asia/Manila')->format('M d, Y') }}</span><span class="status-badge muted">{{ \App\Models\Referral::statusLabel($referral->status) }}</span></summary>
                            @include('seeker.partials.referral-card', ['referral' => $referral, 'referrals' => $referrals, 'past' => true])
                        </details>
                    @endforeach
                    <a href="{{ url('/selfhelp') }}" class="page-button light">Open self-help tools</a>
                </section>
            @endif


        </div>
    </main>

    @include('partials.workflow-notice', ['inlineNotices'=>['success'], 'inlineErrors'=>true])
    @include('layouts.partials.pwa-banner')

</body>
</html>
