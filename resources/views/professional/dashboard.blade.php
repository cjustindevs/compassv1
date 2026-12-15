<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-id" content="{{ auth()->id() }}">
    <title>COMPASS – Today</title>

    @vite(['resources/js/app.js'])
    @vite('resources/js/compass-charts.js')
    <style>
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --green-50: #EAF8F0;
            --green-500: #04A052;
            --green-600: #038A45;
            --green-700: #027039;
            --gray-50: #F9FAFB;
            --gray-100: #F3F4F6;
            --gray-200: #E5E7EB;
            --gray-300: #D1D5DB;
            --gray-400: #9CA3AF;
            --gray-500: #6B7280;
            --gray-600: #4B5563;
            --gray-700: #374151;
            --gray-800: #163B2D;
        }

        body { background: #F8FBF9; }

        .main-content {
            margin-left: var(--sidebar-w, 264px);
            padding: 24px 32px 80px;
            min-height: 100vh;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px 24px;
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 30px rgba(0,0,0,0.04); }
        .stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        .stat-number { font-size: 28px; font-weight: 800; color: var(--gray-800); }
        .stat-label { font-size: 13px; color: var(--gray-500); }

        .card {
            background: white;
            border-radius: 20px;
            padding: 24px;
            border: 1px solid var(--gray-200);
            box-shadow: 0 4px 20px rgba(0,0,0,0.01);
        }
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }
        .card-header h3 { font-weight: 700; font-size: 16px; color: var(--gray-800); }

        .referral-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border-bottom: 1px solid var(--gray-100);
            transition: background 0.2s;
        }
        .referral-item:hover { background: var(--gray-50); }
        .referral-item:last-child { border-bottom: none; }
        .referral-item .referral-info .alias { font-weight: 600; color: var(--gray-800); }
        .referral-item .referral-info .details { font-size: 13px; color: var(--gray-500); }
        .referral-item .referral-info .reason { font-size: 13px; color: var(--gray-600); }

        .priority-badge {
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .priority-badge.low { background: var(--gray-200); color: var(--gray-600); }
        .priority-badge.moderate { background: #FEF3C7; color: #D97706; }
        .priority-badge.high { background: #FEE2E2; color: #DC2626; }
        .priority-badge.emergency { background: #FEE2E2; color: #DC2626; animation: pulse-risk 1.5s infinite; }
        @keyframes pulse-risk { 0%,100% { opacity: 1; } 50% { opacity: 0.6; } }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-badge.pending_professional { background: #FEF3C7; color: #D97706; }
        .status-badge.accepted { background: #DBEAFE; color: #1D4ED8; }
        .status-badge.in_progress { background: #E0E7FF; color: #4338CA; }
        .status-badge.completed { background: var(--green-50); color: var(--green-700); }
        .status-badge.closed { background: var(--gray-200); color: var(--gray-600); }
        .status-badge.declined { background: #FEE2E2; color: #DC2626; }

        .btn-primary {
            background: linear-gradient(135deg, var(--green-500), var(--green-600));
            color: white;
            font-weight: 600;
            padding: 8px 18px;
            border-radius: 20px;
            border: none;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-primary:hover { background: var(--green-700); transform: scale(1.02); }

        .btn-outline {
            background: transparent;
            color: var(--gray-600);
            padding: 8px 18px;
            border-radius: 20px;
            border: 1px solid var(--gray-200);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-outline:hover { background: var(--gray-50); border-color: var(--gray-300); }

        .notification-item {
            display: flex;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            transition: background 0.2s;
        }
        .notification-item:hover { background: var(--gray-50); }
        .notification-item .notif-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--green-50);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }
        .notification-item .notif-title { font-weight: 600; font-size: 13px; color: var(--gray-800); }
        .notification-item .notif-msg { font-size: 12px; color: var(--gray-500); }
        .notification-item .notif-time { font-size: 11px; color: var(--gray-400); }

        .hamburger {
            display: none;
            background: none;
            border: none;
            font-size: 24px;
            color: var(--gray-700);
            cursor: pointer;
            padding: 4px;
        }
        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.25);
            z-index: 99;
        }
        .sidebar-overlay.active { display: block; }


        .flash-alert {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            background: white;
            border-left: 4px solid var(--green-500);
            border-radius: 12px;
            padding: 14px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.12);
            font-size: 14px;
            font-weight: 500;
            color: var(--gray-800);
            animation: flashIn 0.3s ease-out;
        }
        .flash-alert.info { border-left-color: #3B82F6; }
        .flash-alert.error { border-left-color: #EF4444; }
        @keyframes flashIn { from { transform: translateY(-10px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

        @media (min-width: 769px) { .sidebar-overlay { display: none !important; } }
        @media (max-width: 1024px) { .main-content { padding: 20px 24px 80px; } }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 16px 16px 100px; }
            .hamburger { display: block; }
            .stat-number { font-size: 20px; }
            .referral-item { flex-direction: column; align-items: flex-start; gap: 10px; }
        }
        @media (max-width: 480px) {
            .stat-number { font-size: 18px; }
            .card { padding: 16px; }
        }
        .today-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 24px; }
        .agenda-day { font-size: 13px; font-weight: 700; color: var(--gray-700); margin: 16px 0 6px; }
        .agenda-day:first-of-type { margin-top: 0; }
        .agenda-list { list-style: none; margin: 0; padding: 0; border-left: 2px solid var(--green-50); }
        .agenda-item { display: grid; grid-template-columns: 84px minmax(0, 1fr); gap: 12px; padding: 8px 0 8px 12px; }
        .agenda-item.is-past { opacity: 0.6; }
        .agenda-time { font-size: 13px; font-weight: 600; color: var(--gray-700); }
        .agenda-body { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: baseline; }
        .agenda-alias { font-size: 14px; font-weight: 600; color: var(--gray-800); text-decoration: none; }
        .agenda-alias:hover { color: var(--green-700); text-decoration: underline; }
        .agenda-kind { font-size: 12px; font-weight: 600; border-radius: 20px; padding: 1px 8px; }
        .agenda-kind.is-appointment { background: var(--green-50); color: var(--green-700); }
        .agenda-kind.is-follow-up { background: #FEF3C7; color: #92400E; }
        .agenda-detail { font-size: 13px; color: var(--gray-500); flex-basis: 100%; }
        .needs-list { list-style: none; margin: 0; padding: 0; }
        .needs-list li { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--gray-100); }
        .needs-list li:last-child { border-bottom: 0; }
        .needs-list strong { display: block; font-size: 14px; color: var(--gray-800); }
        .needs-what { font-size: 13px; color: var(--gray-500); }
        .my-numbers { margin-bottom: 24px; }
        @media (max-width: 1024px) { .today-grid { grid-template-columns: 1fr; } }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
</head>
<body class="compass-compact">

    @include('layouts.partials.professional-sidebar')

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">Today</h1>
                    <p class="text-sm text-gray-500">
                        {{ now('Asia/Manila')->format('l, F j') }} · Welcome back, {{ $professional->title ?? auth()->user()->name }}
                    </p>
                </div>
            </div>
            <a href="{{ route('professional.referrals') }}" class="btn-primary">
                <x-ui-icon name="users"  /> My Seekers
            </a>
        </div>

        <div class="today-grid mb-6">
            <section class="card" id="todayAgenda" aria-labelledby="agenda-heading">
                <div class="card-header">
                    <h3 id="agenda-heading">Your next {{ \App\Services\ProfessionalToday::DAYS_AHEAD }} days</h3>
                    <span class="text-sm text-gray-500">Philippine Time</span>
                </div>
                @forelse($agenda as $date => $day)
                    <h4 class="agenda-day">{{ $day['label'] }}</h4>
                    <ul class="agenda-list">
                        @foreach($day['items'] as $item)
                            <li class="agenda-item {{ $item['past'] ? 'is-past' : '' }}">
                                <span class="agenda-time">{{ $item['time'] }}</span>
                                <div class="agenda-body">
                                    <a href="{{ $item['url'] }}" class="agenda-alias">{{ $item['alias'] }}</a>
                                    <span class="agenda-kind {{ $item['kind'] === 'Appointment' ? 'is-appointment' : 'is-follow-up' }}">{{ $item['kind'] }}</span>
                                    @if($item['detail'])<span class="agenda-detail">{{ $item['detail'] }}</span>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @empty
                    <div class="text-center py-10 text-gray-500">
                        <p class="text-lg font-medium text-gray-600">Nothing scheduled in the next {{ \App\Services\ProfessionalToday::DAYS_AHEAD }} days</p>
                        <p class="text-sm">Set appointments and follow-up dates from a Seeker's page.</p>
                    </div>
                @endforelse
            </section>

            <section class="card" id="needsAnswer" aria-labelledby="needs-heading">
                <div class="card-header">
                    <h3 id="needs-heading">Needs your answer</h3>
                    @if($newReferrals->count() + $reopened->count() > 0)
                        <span class="status-badge pending_professional">{{ $newReferrals->count() + $reopened->count() }}</span>
                    @endif
                </div>
                @if($newReferrals->isEmpty() && $reopened->isEmpty())
                    <div class="text-center py-10 text-gray-500">
                        <p class="text-lg font-medium text-gray-600">Nothing waiting</p>
                        <p class="text-sm">New referrals from your Adviser appear here.</p>
                    </div>
                @else
                    <ul class="needs-list">
                        @foreach($newReferrals as $referral)
                            <li>
                                <div>
                                    <strong>{{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}</strong>
                                    <span class="needs-what">New referral · {{ ucfirst($referral->priority_level) }} priority</span>
                                    <x-referral-overdue :referral="$referral" />
                                </div>
                                <a class="btn-outline" href="{{ route('professional.referral.show', $referral->id) }}#acceptSchedule">Answer</a>
                            </li>
                        @endforeach
                        @foreach($reopened as $referral)
                            <li>
                                <div>
                                    <strong>{{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}</strong>
                                    <span class="needs-what">Reopened by your Adviser</span>
                                </div>
                                <a class="btn-outline" href="{{ route('professional.cases.show', $referral->case_reference) }}">Open</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="my-numbers" id="myNumbers" aria-labelledby="my-numbers-heading">
            <div class="analytics-section-heading"><div><h2 id="my-numbers-heading">My numbers</h2><p>Your referrals and their outcomes for the period you choose.</p></div></div>
            <x-analytics-period :action="route('professional.dashboard')" :dates="$analyticsDates" :report-url="route('professional.reports', $analyticsDates)" />
            <x-performance-cards :cards="$indicators" />

            <div class="analytics-section">
            @if($analytics)
                <div class="analytics-chart-grid">
                    <x-analytics-chart id="professional-referral-trend" title="Referrals received and completed" :description="$analytics['received']['interval'].' events in the selected period. Completed referrals may have been received earlier.'" :chart="['type'=>'line','labels'=>$analytics['received']['labels'],'datasets'=>[['label'=>'Received','data'=>$analytics['received']['values']],['label'=>'Completed','data'=>$analytics['completed']['values']]]]" :link="route('professional.reports', $analyticsDates)" />
                    <x-analytics-chart id="professional-referral-status" title="Status of referrals received" description="Current status of referrals received during this period. Historical, authorized records are included." :chart="['type'=>'bar','labels'=>$analytics['statuses']['labels'],'datasets'=>[['label'=>'Referrals','data'=>$analytics['statuses']['values']]]]" :link="route('professional.reports', $analyticsDates)" />
                    <x-analytics-chart id="professional-referral-outcomes" title="Completed referral outcomes" description="Recorded outcome of referrals completed in this period." :chart="['type'=>'donut','labels'=>collect($analytics['outcomes'] ?? [])->keys()->map(fn ($o) => ucwords(str_replace('_',' ', $o ?: 'unrecorded')))->values()->all(),'datasets'=>[['label'=>'Referrals','data'=>collect($analytics['outcomes'] ?? [])->values()->map(fn ($v) => (int) $v)->all()]]]" />
                    <x-analytics-chart id="professional-acceptance" title="Acceptance rate" :description="($analytics['accepted'] ?? 0).' of '.$analytics['received']['total'].' referrals received in this period were accepted.'" :chart="['type'=>'gauge','unit'=>'%','labels'=>['Acceptance rate'],'datasets'=>[['label'=>'Acceptance rate','data'=>[$analytics['acceptance_rate'] ?? null]]],'caption'=>'accepted']" />
                    <x-chart-group-empty>No referrals were received or completed in the selected period. Try a longer date range.</x-chart-group-empty>
                </div>
                <details class="analytics-definitions"><summary>Referral outcomes and acceptance time</summary><p>Average acceptance time: {{ $avgResponseHours === null ? 'No data' : $avgResponseHours.' hr' }} | {{ $analytics['response_samples'] ?? 0 }} records measured. Notification to recorded acceptance.</p><ul>@forelse(($analytics['outcomes'] ?? []) as $outcome=>$count)<li>{{ $outcome ?: 'Outcome not recorded' }}: {{ $count }}</li>@empty<li>No completed referral outcomes in the selected period.</li>@endforelse</ul><p>Completed means you completed the referral (or, for older referrals, the Adviser confirmed it). Sending a report alone does not count.</p></details>
                <details class="analytics-definitions"><summary>Dates and calculation notes</summary><p>Received uses the recorded professional notification date, with creation date as a labeled fallback for legacy records. Completed uses completed_at, or a recorded closure date only for legacy completed referrals. Closed-only cases are counted separately in Reports. Acceptance time uses notification to acceptance for valid acceptances in this period; edits never affect it. Pending and active workload exclude archived sessions.</p>@if($analytics['legacy_received'])<p>{{ $analytics['legacy_received'] }} received records use the legacy creation-date fallback.</p>@endif @if($analytics['missing_completion_dates'])<p>{{ $analytics['missing_completion_dates'] }} historical finished records have no usable completion date and are excluded from the completion timeline.</p>@endif<p><a href="{{ route('professional.reports', $analyticsDates + ['activity'=>'completed']) }}" class="analytics-button">View completed referral records</a></p></details>
            @else
                <div class="analytics-feedback" role="alert">Unable to load your numbers. <a class="analytics-button" href="{{ route('professional.dashboard', $analyticsDates) }}">Retry</a></div>
            @endif
            </div>
        </section>

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            Professional care, delivered with compassion.
        </div>

    </main>

    <!-- Bottom Navigation -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            // Live badge refresh
            setInterval(function() {
                fetch('{{ route('professional.dashboard.stats') }}')
                    .then(res => res.json())
                    .then(data => {
                        const set = (id, value) => { const el = document.getElementById(id); if (el) el.textContent = value; };
                        set('statPending', data.pending);
                        document.getElementById('statPending')?.closest('[data-attention]')?.classList.toggle('is-attention', Number(data.pending) > 0);
                        set('statActive', data.active);
                        set('statAwaitingReview', data.awaiting_review);
                        set('sidePending', data.pending);
                        set('sideActive', data.active);
                        set('sideCompleted', data.completed);
                    })
                    .catch(() => {});
            }, 30000);

            // Auto-dismiss flash messages
            document.querySelectorAll('.flash-alert').forEach(alert => {
                setTimeout(() => alert.remove(), 5000);
            });
        });
    </script>

    @if(session('success'))
        <div class="flash-alert">{{ session('success') }}</div>
    @endif
    @if(session('info'))
        <div class="flash-alert info">{{ session('info') }}</div>
    @endif
    @if(session('error'))
        <div class="flash-alert error">{{ session('error') }}</div>
    @endif

    @include('layouts.partials.pwa-banner')

</body>
</html>
