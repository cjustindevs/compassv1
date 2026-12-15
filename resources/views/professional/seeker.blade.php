<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – {{ $referral->session->seeker->generated_alias ?? 'Seeker' }}</title>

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
        .status-badge.declined { background: #FEE2E2; color: #DC2626; }
        .status-badge.accepted { background: #DBEAFE; color: #1D4ED8; }
        .status-badge.in_progress { background: #E0E7FF; color: #4338CA; }
        .status-badge.completed { background: var(--green-50); color: var(--green-700); }
        .status-badge.closed { background: var(--gray-200); color: var(--gray-600); }

        .info-row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 10px 0;
            border-bottom: 1px solid var(--gray-100);
        }
        .info-row:last-child { border-bottom: none; }
        .info-row .label { font-size: 12px; color: var(--gray-400); text-transform: uppercase; letter-spacing: 0.03em; }
        .info-row .value { font-size: 14px; font-weight: 500; color: var(--gray-700); text-align: right; }

        .timeline { position: relative; padding-left: 28px; }
        .timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 6px;
            bottom: 6px;
            width: 2px;
            background: var(--gray-100);
        }
        .timeline-item { position: relative; padding-bottom: 20px; }
        .timeline-item:last-child { padding-bottom: 0; }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -24px;
            top: 6px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: var(--green-500);
            border: 2px solid white;
            box-shadow: 0 0 0 2px var(--green-500);
        }
        .timeline-item .note-type {
            display: inline-block;
            background: var(--green-50);
            color: var(--green-700);
            font-size: 11px;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 20px;
            margin-bottom: 6px;
        }
        .timeline-item .note-date { font-size: 12px; color: var(--gray-400); }
        .timeline-item .note-body { font-size: 14px; color: var(--gray-600); line-height: 1.6; margin-top: 6px; }
        .timeline-item .follow-up {
            margin-top: 8px;
            background: #FFFBEB;
            border: 1px solid #FDE68A;
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 12px;
            color: #92400E;
        }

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
            .info-row { flex-direction: column; gap: 2px; }
            .info-row .value { text-align: left; }
            .modal-box { padding: 24px 20px; }
        }
        .case-history-refs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .case-history-ref { display: grid; gap: 2px; padding: 8px 12px; border: 1px solid var(--gray-200, #e5e7eb); border-radius: 10px; text-decoration: none; color: inherit; font-size: 13px; }
        .case-history-ref.is-current { border-color: #04a052; background: #eaf8f0; }
        .case-history-ref span { font-size: 11px; font-weight: 700; color: #027039; }
        .case-history-ref small { color: #6b7280; font-size: 12px; }
        .case-history-timeline { list-style: none; margin: 0; padding: 0 0 0 14px; border-left: 2px solid #dcf5e0; display: grid; gap: 12px; }
        .case-history-timeline li { position: relative; display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 4px 14px; font-size: 13px; }
        .case-history-timeline li::before { content: ""; position: absolute; left: -20px; top: 4px; width: 10px; height: 10px; border-radius: 50%; background: #04a052; }
        .case-history-timeline time { color: #6b7280; font-size: 12px; }
        .case-history-timeline p { margin: 2px 0 0; color: #4b5563; }
        .case-history-tag { font-size: 11px; font-weight: 600; color: #027039; background: #eaf8f0; border-radius: 99px; padding: 1px 8px; }
        @media (max-width: 640px) { .case-history-timeline li { grid-template-columns: 1fr; } }
        .seeker-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--gray-200); margin: 0 0 20px; overflow-x: auto; }
        .seeker-tab { padding: 10px 16px; font-size: 14px; font-weight: 600; color: var(--gray-500); text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px; white-space: nowrap; }
        .seeker-tab:hover { color: var(--green-700); }
        .seeker-tab[aria-selected="true"] { color: var(--green-700); border-bottom-color: var(--green-500); }
        .seeker-tab .count { font-size: 12px; font-weight: 600; color: var(--gray-500); margin-left: 4px; }
        .seeker-panel[hidden] { display: none; }
        .seeker-form { display: grid; gap: 14px; }
        .seeker-form label { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: var(--gray-700); }
        .seeker-form input[type=text], .seeker-form input[type=date], .seeker-form input[type=datetime-local], .seeker-form select, .seeker-form textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--gray-300); border-radius: 12px; font-size: 14px; font-weight: 400; background: white; }
        .seeker-form input:focus, .seeker-form select:focus, .seeker-form textarea:focus { outline: none; border-color: var(--green-500); box-shadow: 0 0 0 3px rgba(4,160,82,0.15); }
        .seeker-form .hint { font-size: 13px; font-weight: 400; color: var(--gray-500); }
        .seeker-form .check { display: flex; gap: 8px; align-items: center; font-weight: 600; }
        .seeker-form .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .seeker-form .next-box { border: 1px solid var(--gray-200); border-radius: 12px; padding: 14px; display: grid; gap: 12px; }
        .seeker-form .next-box[hidden] { display: none; }
        .form-error { color: #B91C1C; font-size: 13px; font-weight: 500; }
        .safety-levels { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; border: 0; padding: 0; margin: 0; }
        .safety-level { display: flex !important; gap: 10px; align-items: flex-start; border: 1px solid var(--gray-200); border-radius: 12px; padding: 12px; cursor: pointer; }
        .safety-level strong { display: block; font-size: 14px; color: var(--gray-800); }
        .safety-level span { display: block; font-size: 13px; font-weight: 400; color: var(--gray-500); }
        .safety-level:has(input:checked) { border-color: var(--green-500); background: var(--green-50); }
        .safety-level.urgent:has(input:checked) { border-color: #DC2626; background: #FEF2F2; }
        .shared-summary { border-top: 1px solid var(--gray-100); padding: 12px 0; font-size: 14px; color: var(--gray-600); }
        .shared-summary:first-of-type { border-top: 0; }
        .shared-summary time { display: block; font-size: 12px; color: var(--gray-500); margin-bottom: 4px; }
        @media (max-width: 640px) { .seeker-form .grid-2, .safety-levels { grid-template-columns: 1fr; } }
    </style>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('css/professional-referral.css') }}?v={{ filemtime(public_path('css/professional-referral.css')) }}">
    @include('partials.ui-assets')
</head>
<body class="compass-compact professional-referral-page">
@include('partials.sensitive-guard', ['page' => 'Seeker page', 'target' => $referral])

    @include('layouts.partials.professional-sidebar')

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    @php
        $alias = $referral->session->seeker->generated_alias ?? 'Anonymous';
        $statusLabels = ['pending_professional' => 'New', 'accepted' => 'Accepted', 'in_progress' => 'In your care', 'completed' => 'Completed', 'closed' => 'Closed', 'declined' => 'Declined'];
        $isCompleted = in_array($referral->status, \App\Models\Referral::COMPLETED_STATUSES, true);
        $canWrite = $isActive && ! $referral->hasPendingCompletion();
        $canRaise = $referral->status === \App\Models\Referral::STATUS_PENDING_PROFESSIONAL || $isActive;
        $listTab = $referral->status === \App\Models\Referral::STATUS_PENDING_PROFESSIONAL ? 'new' : ($isActive ? 'active' : 'completed');
        $noteFields = ['intervention_type', 'intervention_other', 'notes', 'follow_up_plan', 'follow_up_date', 'next_starts_at', 'next_ends_at', 'next_meeting_format', 'next_meeting_details'];
        if ($errors->hasAny($noteFields)) { $tab = 'notes'; }
        if ($errors->hasAny(['level', 'details', 'reason'])) { $tab = 'safety'; }
        $raised = $notes->whereIn('intervention_type', ['safety_concern', 'handoff_request']);
        $tabs = ['overview' => 'Overview', 'notes' => 'Notes', 'history' => 'History', 'safety' => 'Hand-off & safety'];
    @endphp

    <main class="main-content">
        @if($linkedEmergency)
            <section class="card" id="emergency-context" style="border-left:4px solid #d6293c;margin-bottom:16px"><h2 style="font-weight:700">Linked emergency case #{{ $linkedEmergency->id }}</h2><p>{{ ucfirst($linkedEmergency->status) }} · Reported {{ $linkedEmergency->triggered_at?->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT.</p><p>Emergency resolution stays with the responsible Adviser. Keep working with the Seeker here.</p></section>
        @endif
        @if ($referral->session && app(\App\Services\IdentityVaultService::class)->canEmergencyRead(auth()->user(), $referral->session))
            <form method="POST" action="{{ route('identity.emergency', $referral->session) }}" class="mb-4">
                @csrf
                <label>Life-threatening emergency justification <textarea name="reason" required minlength="20" maxlength="1000" class="block w-full"></textarea></label>
                <button class="bg-red-700 text-white p-3 rounded">Open emergency identity (audited)</button>
            </form>
        @endif

        <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">
                        {{ $alias }}
                        <span class="priority-badge {{ $referral->priority_level }} ml-2">{{ ucfirst($referral->priority_level) }}</span>
                        <span class="status-badge {{ $referral->status }} ml-1">{{ $statusLabels[$referral->status] ?? ucfirst(str_replace('_', ' ', $referral->status)) }}</span>
                    </h1>
                    <p class="text-sm text-gray-500">
                        Referral #{{ $referral->id }} · Received {{ ($referral->professional_notified_at ?? $referral->created_at)->timezone('Asia/Manila')->format('M d, Y') }}
                        @if($nextFollowUp) · Follow-up due {{ \Carbon\Carbon::parse($nextFollowUp)->format('M d, Y') }} @endif
                    </p>
                </div>
            </div>
            <a href="{{ route('professional.referrals', ['tab' => $listTab]) }}" class="btn-outline">
                <x-ui-icon name="arrow-left" class="mr-1" /> Back to My Seekers
            </a>
        </div>

        @include('partials.referral-tracker')

        <nav class="seeker-tabs" role="tablist" aria-label="Seeker page">
            @foreach($tabs as $key => $label)
                <a href="?tab={{ $key }}" class="seeker-tab" role="tab" id="tab-{{ $key }}" data-seeker-tab="{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}">
                    {{ $label }}@if($key === 'notes')<span class="count">{{ $notes->count() }}</span>@endif
                </a>
            @endforeach
        </nav>

        {{-- Overview --}}
        <section class="seeker-panel" id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" @if($tab !== 'overview') hidden @endif>
            <div class="professional-actions mb-6">
                @if ($referral->identity_disclosed && $referral->help_seeker_consent && $isActive)
                    <a href="{{ route('identity.show', $referral) }}" class="btn-outline identity-link">View released identity</a>
                @endif

                @if($referral->status === \App\Models\Referral::STATUS_PENDING_PROFESSIONAL)
                    @include('partials.referral-ui-styles')
                    <form class="referral-ui" id="acceptSchedule" method="POST" action="{{ route('professional.referral.accept', $referral->id) }}" style="padding:18px;border:1px solid #dce8df;border-radius:14px">
                        <h3 class="font-semibold mb-3">Schedule the first appointment</h3>
                        <p class="text-sm mb-3">Required before acceptance. Times are Philippine Time (Asia/Manila).</p>
                        @foreach(['starts_at' => 'Start', 'ends_at' => 'End'] as $field => $label)
                            <label class="block mb-3">{{ $label }}<input type="datetime-local" name="{{ $field }}" value="{{ old($field) }}" min="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" required class="block w-full rounded-lg border-gray-300"></label>
                        @endforeach
                        <label class="block mb-3">Meeting format<select name="meeting_format" required class="block w-full rounded-lg border-gray-300"><option value="in_person">In person</option><option value="video">Video call</option><option value="phone">Phone call</option></select></label>
                        <label class="block mb-3">Location or secure meeting instructions<textarea name="meeting_details" required maxlength="2000" class="block w-full rounded-lg border-gray-300">{{ old('meeting_details') }}</textarea></label>
                        @if($errors->hasAny(['starts_at', 'ends_at', 'meeting_format', 'meeting_details']))<p role="alert" class="text-red-700">{{ $errors->first() }}</p>@endif
                        @csrf
                        <button type="submit" class="btn-primary">
                            <x-ui-icon name="check" class="mr-1" /> Schedule and accept
                        </button>
                    </form>
                    <button type="button" class="btn-danger" onclick="openDeclineModal()">
                        <x-ui-icon name="close" class="mr-1" /> Decline
                    </button>
                @endif

                @if($referral->status === \App\Models\Referral::STATUS_ACCEPTED && ! $referral->hasPendingCompletion())
                    <form method="POST" action="{{ route('professional.referral.start', $referral->id) }}">
                        @csrf
                        <button type="submit" class="btn-primary">
                            <x-ui-icon name="play" class="mr-1" /> Start
                        </button>
                    </form>
                @endif
            </div>

            @include('partials.professional-completion')

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                @include('partials.referral-recommendation')
                <div class="card">
                    <div class="card-header"><h3>Referral information</h3></div>
                    <div class="info-row"><span class="label">Seeker</span><span class="value">{{ $alias }}</span></div>
                    <div class="info-row"><span class="label">Recommended by (Helper)</span><span class="value">{{ optional($referral->helper)->full_name ?? 'Unknown' }}</span></div>
                    <div class="info-row"><span class="label">Approved by (Adviser)</span><span class="value">{{ optional($referral->adviser)->full_name ?? 'Unassigned' }}</span></div>
                    <div class="info-row"><span class="label">Area of concern</span><span class="value">{{ optional($referral->session?->concern)->concern_name ?? 'General' }}</span></div>
                    <div class="info-row"><span class="label">Contact details released</span><span class="value">{{ $referral->identity_disclosed ? 'Yes' : 'No' }}</span></div>
                    <div class="info-row"><span class="label">Seeker consent</span><span class="value">{{ $referral->help_seeker_consent ? 'Given' : 'Not recorded' }}</span></div>
                    @if($referral->decline_reason)
                        <div class="info-row"><span class="label">Decline reason</span><span class="value text-red-500">{{ $referral->decline_reason }}</span></div>
                    @endif
                </div>

                <div class="card lg:col-span-2">
                    <div class="card-header"><h3>Referral reason</h3></div>
                    <p class="text-sm text-gray-600 leading-relaxed">{{ $referral->referral_reason }}</p>
                    <div class="mt-6 border-t border-gray-100 pt-4">
                        <h4 class="text-sm font-semibold text-gray-600 mb-3">Helper's notes from the chat that led to this referral</h4>
                        @forelse($sessionReports as $report)
                            <div class="bg-gray-50 rounded-xl p-4 mb-3">
                                <div class="text-xs font-semibold text-gray-500 mb-2">{{ $report->created_at->timezone('Asia/Manila')->format('M d, Y') }}</div>
                                <p class="text-sm text-gray-600 leading-relaxed">{{ $report->session_summary ? \Illuminate\Support\Str::limit($report->session_summary, 400) : 'No summary was written.' }}</p>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No Helper notes for this chat.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            @include('partials.referral-appointments')
        </section>

        {{-- Notes --}}
        <section class="seeker-panel" id="panel-notes" role="tabpanel" aria-labelledby="tab-notes" @if($tab !== 'notes') hidden @endif>
            @if(! $isActive && ! $isCompleted)
                <div class="card"><p class="text-sm text-gray-600">Notes open once you accept this referral.</p></div>
            @else
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
                    <div class="card lg:col-span-3">
                        <div class="card-header">
                            <h3>Session notes</h3>
                            <span class="text-sm text-gray-500">{{ $notes->count() }} {{ \Illuminate\Support\Str::plural('note', $notes->count()) }}</span>
                        </div>
                        @if($notes->isNotEmpty())
                            <div class="timeline">
                                @foreach($notes as $note)
                                    <div class="timeline-item">
                                        <div class="flex items-center justify-between flex-wrap gap-2">
                                            <span class="note-type">{{ $note->intervention_type_label }}</span>
                                            <span class="note-date">{{ $note->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }}</span>
                                        </div>
                                        <div class="note-body">{{ $note->notes }}</div>
                                        @if($note->follow_up_plan || $note->follow_up_date)
                                            <div class="follow-up">
                                                <strong>Next:</strong>
                                                @if($note->follow_up_date) {{ $note->follow_up_date->format('M d, Y') }} @endif
                                                @if($note->follow_up_plan) – {{ $note->follow_up_plan }} @endif
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center py-10 text-gray-500">
                                <p class="text-lg font-medium text-gray-600">No notes yet</p>
                                <p class="text-sm">Write your first note after you meet the Seeker.</p>
                            </div>
                        @endif
                    </div>

                    @if($canWrite)
                        <div class="card lg:col-span-2">
                            <div class="card-header"><h3>Add a note</h3></div>
                            <form method="POST" action="{{ route('professional.cases.notes', $referral->case_reference) }}" class="seeker-form" id="noteForm">
                                @csrf
                                <label>Type of intervention
                                    <select name="intervention_type" required data-intervention-type>
                                        <option value="">Select a type</option>
                                        @foreach(\App\Models\ProfessionalNote::NOTE_TYPES as $type)
                                            <option value="{{ $type }}" @selected(old('intervention_type') === $type)>{{ $type === 'other' ? 'Other (name it)' : \App\Models\ProfessionalNote::NOTE_LABELS[$type] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label data-intervention-other @if(old('intervention_type') !== 'other') hidden @endif>Name the intervention
                                    <input type="text" name="intervention_other" maxlength="120" value="{{ old('intervention_other') }}" @if(old('intervention_type') === 'other') required @endif>
                                </label>
                                <label>What happened
                                    <textarea name="notes" rows="4" maxlength="5000" required>{{ old('notes') }}</textarea>
                                    <span class="hint">What you did, what you noticed and how the Seeker is doing.</span>
                                </label>
                                <label>Plan for next time <span class="hint">(optional)</span>
                                    <textarea name="follow_up_plan" rows="2" maxlength="5000">{{ old('follow_up_plan') }}</textarea>
                                </label>
                                <label>Follow-up date <span class="hint">(optional)</span>
                                    <input type="date" name="follow_up_date" min="{{ now('Asia/Manila')->toDateString() }}" value="{{ old('follow_up_date') }}">
                                </label>
                                <label class="check"><input type="checkbox" name="schedule_next" value="1" data-schedule-next @checked(old('schedule_next'))> Schedule the next appointment now</label>
                                <div class="next-box" data-next-box @unless(old('schedule_next')) hidden @endunless>
                                    <div class="grid-2">
                                        <label>Starts (PHT)<input type="datetime-local" name="next_starts_at" min="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" value="{{ old('next_starts_at') }}" data-next-field></label>
                                        <label>Ends (PHT)<input type="datetime-local" name="next_ends_at" min="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" value="{{ old('next_ends_at') }}" data-next-field></label>
                                    </div>
                                    <label>Meeting format
                                        <select name="next_meeting_format">
                                            @foreach(['in_person' => 'In person', 'video' => 'Video call', 'phone' => 'Phone call'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('next_meeting_format') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>Where or how to join
                                        <textarea name="next_meeting_details" rows="2" maxlength="2000" data-next-field placeholder="Meeting place or how to join the call. Do not include clinical notes.">{{ old('next_meeting_details') }}</textarea>
                                    </label>
                                    <p class="hint">The Seeker is told the new time. It replaces any upcoming appointment.</p>
                                </div>
                                @if($errors->hasAny($noteFields))
                                    <div role="alert">@foreach($noteFields as $field)@error($field)<p class="form-error">{{ $message }}</p>@enderror @endforeach</div>
                                @endif
                                <button type="submit" class="btn-primary w-full justify-center">
                                    <x-ui-icon name="save" class="mr-1" /> Save note
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            @endif
        </section>

        {{-- History --}}
        <section class="seeker-panel" id="panel-history" role="tabpanel" aria-labelledby="tab-history" @if($tab !== 'history') hidden @endif>
            <div class="card mb-6" id="seeker-case-history">
                <div class="card-header">
                    <h3>Case history with this Seeker</h3>
                    <span class="text-sm text-gray-500">{{ $history['referrals']->count() }} {{ \Illuminate\Support\Str::plural('referral', $history['referrals']->count()) }} · one record per Seeker</span>
                </div>
                <div class="case-history-refs">
                    @foreach($history['referrals'] as $i => $ref)
                        @php($refUrl = in_array($ref->status, array_merge(\App\Models\Referral::ACTIVE_STATUSES, \App\Models\Referral::COMPLETED_STATUSES), true) ? route('professional.cases.show', [$ref->case_reference, 'tab' => 'history']) : route('professional.referral.show', [$ref->id, 'tab' => 'history']))
                        <a href="{{ $refUrl }}" class="case-history-ref {{ $ref->id === $referral->id ? 'is-current' : '' }}" @if($ref->id === $referral->id) aria-current="page" @endif>
                            <strong>Referral #{{ $ref->id }}</strong>@if($i > 0) <span>Follow-up {{ $i }}</span>@endif
                            <small>{{ $ref->referral_date?->timezone('Asia/Manila')->format('M d, Y') }} · {{ $statusLabels[$ref->status] ?? ucwords(str_replace('_', ' ', $ref->status)) }}</small>
                        </a>
                    @endforeach
                </div>
                <ol class="case-history-timeline">
                    @forelse($history['events'] as $event)
                        <li>
                            <time>{{ \Illuminate\Support\Carbon::parse($event['at'])->timezone('Asia/Manila')->format('M d, Y g:i A') }}</time>
                            <div><strong>{{ $event['title'] }}</strong> <span class="case-history-tag">{{ $event['referral'] }}</span>@if($event['detail'])<p>{{ $event['detail'] }}</p>@endif</div>
                        </li>
                    @empty
                        <li><div>No recorded events yet.</div></li>
                    @endforelse
                </ol>
            </div>

            <div class="card" id="earlier-chat-summaries">
                <div class="card-header"><h3>Earlier peer chats</h3></div>
                @if($earlierSummaries === null)
                    <p class="text-sm text-gray-600">The Seeker has not shared summaries of their earlier COMPASS chats. They can choose to when they send their contact details.</p>
                @elseif($earlierSummaries->isEmpty())
                    <p class="text-sm text-gray-600">The Seeker chose to share their earlier chat summaries. There are none from before this referral.</p>
                @else
                    <p class="text-sm text-gray-500 mb-2">Shared by the Seeker on {{ $referral->seeker_history_shared_at->timezone('Asia/Manila')->format('M d, Y') }}. Written by Helpers after each chat.</p>
                    @foreach($earlierSummaries as $summary)
                        <article class="shared-summary">
                            <time>{{ $summary->created_at->timezone('Asia/Manila')->format('M d, Y') }}@if($summary->session?->concern) · {{ $summary->session->concern->concern_name }}@endif</time>
                            <p>{{ \Illuminate\Support\Str::limit($summary->session_summary, 600) }}</p>
                        </article>
                    @endforeach
                @endif
            </div>
        </section>

        {{-- Hand-off & safety --}}
        <section class="seeker-panel" id="panel-safety" role="tabpanel" aria-labelledby="tab-safety" @if($tab !== 'safety') hidden @endif>
            @if($canRaise)
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="card" id="raiseConcern">
                        <div class="card-header"><h3>Raise a safety concern</h3></div>
                        <p class="text-sm text-gray-600 mb-4">If the Seeker is in immediate danger, call 911 first, then report it here.</p>
                        <form method="POST" action="{{ route('professional.cases.concern', $referral->case_reference) }}" class="seeker-form"
                              data-confirm data-confirm-message="Send this safety concern? An urgent concern alerts the emergency responders straight away." data-confirm-text="Send concern">
                            @csrf
                            <fieldset class="safety-levels">
                                <legend class="sr-only">How urgent is it?</legend>
                                <label class="safety-level urgent"><input type="radio" name="level" value="urgent" required @checked(old('level') === 'urgent')><div><strong>Urgent</strong><span>The Seeker may be at risk now. Opens an emergency case for the responders.</span></div></label>
                                <label class="safety-level"><input type="radio" name="level" value="concern" @checked(old('level', 'concern') === 'concern')><div><strong>Concern</strong><span>Not immediate, but the Adviser should know. Saved in the notes.</span></div></label>
                            </fieldset>
                            <label>What you noticed
                                <textarea name="details" rows="4" minlength="10" maxlength="2000" required>{{ old('details') }}</textarea>
                            </label>
                            @if($errors->hasAny(['level', 'details']))<p class="form-error" role="alert">{{ $errors->first('level') ?: $errors->first('details') }}</p>@endif
                            <button type="submit" class="btn-danger justify-center">Send concern</button>
                        </form>
                    </div>

                    @if($isActive)
                        <div class="card" id="requestHandoff">
                            <div class="card-header"><h3>Hand to another Professional</h3></div>
                            <p class="text-sm text-gray-600 mb-4">Ask the Adviser to move this Seeker to another Professional. The Adviser chooses who. You stay responsible until they accept.</p>
                            <form method="POST" action="{{ route('professional.cases.handoff', $referral->case_reference) }}" class="seeker-form"
                                  data-confirm data-confirm-message="Ask the Adviser to hand this Seeker to another Professional?" data-confirm-text="Send request">
                                @csrf
                                <label>Why
                                    <textarea name="reason" rows="4" minlength="10" maxlength="1000" required placeholder="For example: the Seeker needs a specialist in eating disorders">{{ old('reason') }}</textarea>
                                </label>
                                @error('reason')<p class="form-error" role="alert">{{ $message }}</p>@enderror
                                <button type="submit" class="btn-outline justify-center">Ask the Adviser</button>
                            </form>
                            <p class="text-sm text-gray-500 mt-4">When you complete the referral, you can also say what support comes next: peer support with a Helper or another service.</p>
                        </div>
                    @endif
                </div>
            @else
                <div class="card"><p class="text-sm text-gray-600">Safety concerns and hand-offs are available while the referral is open. For a new emergency, contact the Adviser or call 911.</p></div>
            @endif

            @if($raised->isNotEmpty())
                <div class="card mt-6">
                    <div class="card-header"><h3>Concerns and hand-off requests you sent</h3></div>
                    @foreach($raised as $note)
                        <article class="shared-summary">
                            <time>{{ $note->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} · {{ $note->intervention_type_label }}</time>
                            <p>{{ $note->notes }}</p>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="mt-8 text-center text-sm text-gray-500 border-t border-gray-200 pt-6">
            Clinical documentation, kept confidential.
        </div>
    </main>

    @if($referral->status === \App\Models\Referral::STATUS_PENDING_PROFESSIONAL)
    <div class="modal-overlay" id="declineModal">
        <div class="modal-box">
            <h3 class="text-xl font-bold text-gray-800 mb-4">Decline referral</h3>
            <p class="text-gray-500 text-sm mb-4">Tell the Adviser why you are declining. They will choose another Professional.</p>
            <form method="POST" action="{{ route('professional.referral.decline', $referral->id) }}">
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
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('[data-seeker-tab]');
            function showTab(name) {
                tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.seekerTab === name ? 'true' : 'false'));
                document.querySelectorAll('.seeker-panel').forEach(p => { p.hidden = p.id !== 'panel-' + name; });
            }
            tabs.forEach(tab => tab.addEventListener('click', function (e) {
                e.preventDefault();
                showTab(this.dataset.seekerTab);
                const url = new URL(window.location.href);
                url.searchParams.set('tab', this.dataset.seekerTab);
                url.hash = '';
                history.replaceState(null, '', url);
            }));
            // Links that point at the accept form open the Overview.
            if (window.location.hash === '#acceptSchedule') showTab('overview');

            const type = document.querySelector('[data-intervention-type]');
            if (type) type.addEventListener('change', function () {
                const box = document.querySelector('[data-intervention-other]');
                box.hidden = this.value !== 'other';
                box.querySelector('input').required = this.value === 'other';
            });
            const next = document.querySelector('[data-schedule-next]');
            function syncNext() {
                const box = document.querySelector('[data-next-box]');
                box.hidden = !next.checked;
                box.querySelectorAll('[data-next-field]').forEach(f => { f.required = next.checked; });
            }
            if (next) { next.addEventListener('change', syncNext); syncNext(); }

            document.querySelectorAll('.flash-alert').forEach(alert => setTimeout(() => alert.remove(), 6000));
        });

        function openDeclineModal() { document.getElementById('declineModal').classList.add('active'); }
        function closeDeclineModal() { document.getElementById('declineModal').classList.remove('active'); }
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function (e) { if (e.target === this) this.classList.remove('active'); });
        });
    </script>

    @if(session('success'))
        <div class="flash-alert" role="status">{{ session('success') }}</div>
    @endif
    @if(session('info'))
        <div class="flash-alert info" role="status">{{ session('info') }}</div>
    @endif

    @include('partials.workflow-notice')
    @include('layouts.partials.pwa-banner')

</body>
</html>
