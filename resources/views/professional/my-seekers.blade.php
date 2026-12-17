<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – My Seekers</title>

    @vite(['resources/js/app.js'])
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

        .main-content { margin-left: var(--sidebar-w, 264px); padding: 24px 32px 80px; min-height: 100vh; }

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

        .pipeline-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .pipeline-tab {
            padding: 8px 16px;
            border-radius: 20px;
            border: 1px solid var(--gray-200);
            background: white;
            color: var(--gray-500);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        .pipeline-tab:hover { border-color: var(--green-500); color: var(--green-700); }
        .pipeline-tab.active {
            background: linear-gradient(135deg, var(--green-500), var(--green-600));
            color: white;
            border-color: transparent;
        }
        .pipeline-tab .count {
            background: rgba(0,0,0,0.08);
            border-radius: 20px;
            padding: 1px 8px;
            font-size: 11px;
            font-weight: 700;
        }
        .pipeline-tab.active .count { background: rgba(255,255,255,0.25); }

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

        .btn-danger {
            background: #EF4444;
            color: white;
            padding: 8px 18px;
            border-radius: 20px;
            border: none;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-danger:hover { background: #DC2626; transform: scale(1.02); }

        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.4);
            backdrop-filter: blur(4px);
            z-index: 999;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }
        .modal-box {
            background: white;
            border-radius: 24px;
            max-width: 500px;
            width: 92%;
            padding: 32px;
            box-shadow: 0 40px 80px rgba(0,0,0,0.15);
            animation: modalSlide 0.3s ease-out;
            max-height: 90vh;
            overflow-y: auto;
        }
        @keyframes modalSlide { from { transform: scale(0.95) translateY(20px); opacity: 0; } to { transform: scale(1) translateY(0); opacity: 1; } }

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
            .referral-item { flex-direction: column; align-items: flex-start; gap: 10px; }
            .referral-item .actions { width: 100%; }
            .referral-item .actions .btn-primary,
            .referral-item .actions .btn-outline,
            .referral-item .actions .btn-danger { width: 100%; justify-content: center; }
            .modal-box { padding: 24px 20px; }
        }
        @media (max-width: 480px) {
            .card { padding: 16px; }
            .modal-box { padding: 20px 16px; }
        }
        .seeker-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
        .seeker-toolbar .pipeline-tabs { margin-bottom: 0; }
        .seeker-search { position: relative; min-width: 240px; }
        .seeker-search input { width: 100%; padding: 8px 14px; border: 1px solid var(--gray-200); border-radius: 20px; font-size: 14px; background: white; }
        .seeker-search input:focus { outline: none; border-color: var(--green-500); box-shadow: 0 0 0 3px rgba(4,160,82,0.15); }
        .referral-item .next-line { font-size: 13px; color: var(--gray-700); margin-top: 2px; }
        .referral-item .next-line strong { font-weight: 600; }
        .panel-subhead { font-size: 13px; font-weight: 600; color: var(--gray-500); margin: 16px 0 4px; padding: 0 16px; }
        .search-empty { display: none; text-align: center; padding: 24px; color: var(--gray-500); font-size: 14px; }
        .search-empty.show { display: block; }
        @media (max-width: 768px) { .seeker-search { min-width: 0; width: 100%; } }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
</head>
<body class="compass-compact">

    @include('layouts.partials.professional-sidebar')

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">My Seekers</h1>
                    <p class="text-sm text-gray-500 hidden sm:block">
                        New referrals, Seekers in your care and completed referrals in one list
                    </p>
                </div>
            </div>
        </div>

        @foreach($withdrawalReviews ?? [] as $review)
            <section class="card mb-4" style="border-left:4px solid #d03b3b" role="alert">
                <h3 style="font-weight:700;color:#982e2e">Safety review needed: referral #{{ $review->id }}</h3>
                <p class="text-sm">The Seeker withdrew this emergency referral {{ $review->withdrawn_at?->diffForHumans() }}. Check on their safety and record the outcome before it closes.</p>
                <a href="{{ route('professional.withdrawals.show', $review->id) }}" class="btn-primary" style="display:inline-flex;margin-top:8px">Record safety assessment</a>
            </section>
        @endforeach

        <div class="seeker-toolbar">
            <div class="pipeline-tabs" role="tablist" aria-label="My Seekers">
                <a href="#new" class="pipeline-tab {{ $tab === 'new' ? 'active' : '' }}" data-tab="new" role="tab">
                    <x-ui-icon name="clock"  /> New <span class="count">{{ $pending->count() }}</span>
                </a>
                <a href="#active" class="pipeline-tab {{ $tab === 'active' ? 'active' : '' }}" data-tab="active" role="tab">
                    <x-ui-icon name="user-check"  /> Active <span class="count">{{ $active->count() }}</span>
                </a>
                <a href="#completed" class="pipeline-tab {{ $tab === 'completed' ? 'active' : '' }}" data-tab="completed" role="tab">
                    <x-ui-icon name="check-circle"  /> Completed <span class="count">{{ $completed->count() }}</span>
                </a>
            </div>
            <div class="seeker-search">
                <input type="search" id="seekerSearch" placeholder="Search by alias" aria-label="Search by alias" autocomplete="off">
            </div>
        </div>

        {{-- New: referrals waiting for an answer --}}
        <div class="card mb-6 tab-panel {{ $tab === 'new' ? '' : 'hidden' }}" id="panel-new" data-seeker-panel="new">
            <div class="card-header">
                <h3>New referrals</h3>
                <span class="text-sm text-gray-500">Waiting for your answer</span>
            </div>

            @if($pending->isNotEmpty())
                <div class="space-y-1">
                    @foreach($pending as $referral)
                        <div class="referral-item" data-alias="{{ strtolower($referral->session->seeker->generated_alias ?? 'anonymous') }}">
                            <div class="referral-info">
                                <div class="alias">
                                    {{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}
                                    <span class="priority-badge {{ $referral->priority_level }}">{{ ucfirst($referral->priority_level) }}</span>
                                    <span class="status-badge pending_professional">New</span> <x-referral-overdue :referral="$referral" />
                                </div>
                                <div class="details">
                                    Referral #{{ $referral->id }} · Helper: {{ optional($referral->helper)->first_name ?? 'Unknown' }}
                                    · Adviser: {{ optional($referral->adviser)->last_name ?? 'Unassigned' }}
                                    · {{ $referral->created_at->timezone('Asia/Manila')->format('M d, Y') }}
                                </div>
                                <div class="reason">
                                    {{ \Illuminate\Support\Str::limit($referral->referral_reason, 70) }}
                                </div>
                            </div>
                            <div class="actions flex gap-2 flex-wrap">
                                <a href="{{ route('professional.referral.show', $referral->id) }}" class="btn-outline">
                                    <x-ui-icon name="eye" class="mr-1" /> View
                                </a>
                                <a class="btn-primary" href="{{ route('professional.referral.show', $referral->id) }}#acceptSchedule">Schedule and accept</a>
                                <button type="button" class="btn-danger" onclick="openDeclineModal({{ $referral->id }})">
                                    <x-ui-icon name="close" class="mr-1" /> Decline
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="search-empty">No new referral matches that alias.</div>
            @else
                <div class="text-center py-12 text-gray-500">
                    <p class="text-lg font-medium text-gray-600">No new referrals</p>
                    <p class="text-sm">Referrals your Adviser sends you appear here.</p>
                </div>
            @endif
        </div>

        {{-- Active: Seekers in this Professional's care --}}
        <div class="card mb-6 tab-panel {{ $tab === 'active' ? '' : 'hidden' }}" id="panel-active" data-seeker-panel="active">
            <div class="card-header">
                <h3>In your care</h3>
                <span class="text-sm text-gray-500">{{ $active->count() }} {{ \Illuminate\Support\Str::plural('Seeker', $active->count()) }}</span>
            </div>

            @if($active->isNotEmpty())
                <div class="space-y-1">
                    @foreach($active as $referral)
                        <div class="referral-item" data-alias="{{ strtolower($referral->session->seeker->generated_alias ?? 'anonymous') }}">
                            <div class="referral-info">
                                <div class="alias">
                                    {{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}
                                    <span class="priority-badge {{ $referral->priority_level }}">{{ ucfirst($referral->priority_level) }}</span>
                                    <span class="status-badge {{ $referral->status }}">{{ $referral->status === 'accepted' ? 'Accepted, not started' : 'In your care' }}</span>
                                </div>
                                <div class="details">
                                    Referral #{{ $referral->id }} · Since {{ ($referral->accepted_at ?? $referral->updated_at)->timezone('Asia/Manila')->format('M d, Y') }}
                                </div>
                                <div class="next-line">
                                    @if($referral->next_appointment)
                                        <strong>Next appointment:</strong> {{ $referral->next_appointment->starts_at->timezone('Asia/Manila')->format('D, M j, g:i A') }}
                                    @else
                                        No appointment set
                                    @endif
                                    @if($referral->next_follow_up)
                                        · <strong>Follow-up due:</strong> {{ \Carbon\Carbon::parse($referral->next_follow_up)->format('M j, Y') }}
                                    @endif
                                </div>
                            </div>
                            <div class="actions flex gap-2 flex-wrap">
                                <a href="{{ route('professional.cases.show', $referral->case_reference) }}" class="btn-outline">
                                    <x-ui-icon name="arrow-right" class="mr-1" /> Open
                                </a>
                                @if($referral->status === 'accepted')
                                    <form method="POST" action="{{ route('professional.referral.start', $referral->id) }}">
                                        @csrf
                                        <button type="submit" class="btn-primary">
                                            <x-ui-icon name="play" class="mr-1" /> Start
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="search-empty">No Seeker in your care matches that alias.</div>
            @else
                <div class="text-center py-12 text-gray-500">
                    <p class="text-lg font-medium text-gray-600">No Seekers in your care yet</p>
                    <p class="text-sm">Accept a new referral to start working with a Seeker.</p>
                </div>
            @endif
        </div>

        {{-- Completed: finished referrals, then any declined ones --}}
        <div class="card mb-6 tab-panel {{ $tab === 'completed' ? '' : 'hidden' }}" id="panel-completed" data-seeker-panel="completed">
            <div class="card-header">
                <h3>Completed</h3>
                <span class="text-sm text-gray-500">{{ $completed->count() }} total</span>
            </div>

            @if($completed->isNotEmpty() || $declined->isNotEmpty())
                <div class="space-y-1">
                    @foreach($completed as $referral)
                        <div class="referral-item" data-alias="{{ strtolower($referral->session->seeker->generated_alias ?? 'anonymous') }}">
                            <div class="referral-info">
                                <div class="alias">
                                    {{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}
                                    <span class="status-badge {{ $referral->status }}">{{ ucfirst(str_replace('_', ' ', $referral->status)) }}</span>
                                </div>
                                <div class="details">
                                    Referral #{{ $referral->id }} ·
                                    Completed {{ ($referral->completed_at ?? $referral->closed_date ?? $referral->updated_at)->timezone('Asia/Manila')->format('M d, Y') }}
                                </div>
                                <div class="reason">
                                    {{ \Illuminate\Support\Str::limit($referral->referral_reason, 70) }}
                                </div>
                            </div>
                            <a href="{{ route('professional.referral.show', $referral->id) }}" class="btn-outline">
                                <x-ui-icon name="eye" class="mr-1" /> View
                            </a>
                        </div>
                    @endforeach
                </div>

                @if($declined->isNotEmpty())
                    <div class="panel-subhead">Declined ({{ $declined->count() }})</div>
                    <div class="space-y-1">
                        @foreach($declined as $referral)
                            <div class="referral-item" data-alias="{{ strtolower($referral->session->seeker->generated_alias ?? 'anonymous') }}">
                                <div class="referral-info">
                                    <div class="alias">
                                        {{ $referral->session->seeker->generated_alias ?? 'Anonymous' }}
                                        <span class="status-badge declined">Declined</span>
                                    </div>
                                    <div class="details">
                                        Referral #{{ $referral->id }} · {{ $referral->created_at->timezone('Asia/Manila')->format('M d, Y') }}
                                    </div>
                                    @if($referral->decline_reason)
                                        <div class="reason">
                                            {{ \Illuminate\Support\Str::limit($referral->decline_reason, 70) }}
                                        </div>
                                    @endif
                                </div>
                                <a href="{{ route('professional.referral.show', $referral->id) }}" class="btn-outline">
                                    <x-ui-icon name="eye" class="mr-1" /> View
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="search-empty">No completed referral matches that alias.</div>
            @else
                <div class="text-center py-12 text-gray-500">
                    <p class="text-lg font-medium text-gray-600">No completed referrals</p>
                    <p class="text-sm">Referrals you complete are listed here.</p>
                </div>
            @endif
            @if(($withdrawn ?? collect())->isNotEmpty())
                <div class="withdrawn-history" style="border-top:1px solid #e5ede8;margin-top:16px;padding-top:12px">
                    <h4 style="font-weight:700;margin-bottom:4px">Withdrawn by Seeker</h4>
                    <p class="text-sm text-gray-500" style="margin-bottom:8px">Only the referral ID and dates are kept for these referrals.</p>
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:14px">
                            <thead><tr style="text-align:left"><th style="padding:8px">Referral ID</th><th style="padding:8px">Referral date</th><th style="padding:8px">Withdrawal date</th><th style="padding:8px">Status</th></tr></thead>
                            <tbody>
                            @foreach($withdrawn as $record)
                                <tr style="border-top:1px solid #e5ede8">
                                    <td style="padding:8px"><a href="{{ route('professional.withdrawals.show', $record->id) }}">#{{ $record->id }}</a></td>
                                    <td style="padding:8px">{{ ($record->referral_date ?? $record->created_at)?->timezone('Asia/Manila')->format('M j, Y') }}</td>
                                    <td style="padding:8px">{{ $record->withdrawn_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}</td>
                                    <td style="padding:8px">{{ \App\Models\Referral::statusLabel($record->status) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

    </main>

    <div class="modal-overlay" id="declineModal">
        <div class="modal-box">
            <h3 class="text-xl font-bold text-gray-800 mb-4">Decline referral</h3>
            <p class="text-gray-500 text-sm mb-4">Tell the Adviser why you are declining. They will choose another Professional.</p>

            <form id="declineForm" method="POST">
                @csrf
                <div class="mb-4">
                    <label for="declineReason" class="block text-sm font-medium text-gray-700 mb-2">Reason <span class="text-red-500">*</span></label>
                    <textarea id="declineReason" name="decline_reason" class="w-full p-3 border border-gray-300 rounded-xl focus:border-red-500 focus:ring-2 focus:ring-red-200 outline-none" rows="4" placeholder="For example: this is outside my area of practice" required></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="button" class="btn-outline flex-1" onclick="closeDeclineModal()">Cancel</button>
                    <button type="submit" class="btn-danger flex-1">Decline referral</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('.pipeline-tab');
            const panels = document.querySelectorAll('.tab-panel');
            const legacy = { pending: 'new', accepted: 'active', in_progress: 'active', declined: 'completed' };

            function activateTab(name) {
                tabs.forEach(t => t.classList.toggle('active', t.dataset.tab === name));
                panels.forEach(p => p.classList.toggle('hidden', p.id !== 'panel-' + name));
            }

            tabs.forEach(tab => {
                tab.addEventListener('click', function (e) {
                    e.preventDefault();
                    activateTab(this.dataset.tab);
                    history.replaceState(null, '', '#' + this.dataset.tab);
                });
            });

            let fromHash = window.location.hash.replace('#', '');
            fromHash = legacy[fromHash] || fromHash;
            if (['new', 'active', 'completed'].includes(fromHash)) {
                activateTab(fromHash);
            }

            const search = document.getElementById('seekerSearch');
            search.addEventListener('input', function () {
                const term = this.value.trim().toLowerCase();
                panels.forEach(panel => {
                    const rows = panel.querySelectorAll('.referral-item[data-alias]');
                    let shown = 0;
                    rows.forEach(row => {
                        const match = term === '' || row.dataset.alias.includes(term);
                        row.style.display = match ? '' : 'none';
                        if (match) shown++;
                    });
                    const empty = panel.querySelector('.search-empty');
                    if (empty) empty.classList.toggle('show', rows.length > 0 && shown === 0);
                });
            });

            document.querySelectorAll('.flash-alert').forEach(alert => {
                setTimeout(() => alert.remove(), 5000);
            });
        });

        function openDeclineModal(id) {
            document.getElementById('declineModal').classList.add('active');
            document.getElementById('declineForm').action = '{{ route('professional.referral.decline', ['id' => '__ID__']) }}'.replace('__ID__', id);
        }

        function closeDeclineModal() {
            document.getElementById('declineModal').classList.remove('active');
        }

        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function (e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
    </script>

    @if(session('success'))
        <div class="flash-alert">{{ session('success') }}</div>
    @endif
    @if(session('info'))
        <div class="flash-alert info">{{ session('info') }}</div>
    @endif

    @include('partials.workflow-notice')
    @include('layouts.partials.pwa-banner')

</body>
</html>
