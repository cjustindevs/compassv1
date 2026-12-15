<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – Case #{{ $case->id }}</title>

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
    </style>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('css/professional-referral.css') }}?v={{ filemtime(public_path('css/professional-referral.css')) }}">
    @include('partials.ui-assets')
</head>
<body class="compass-compact professional-referral-page">
@include('partials.sensitive-guard', ['page' => 'Case details', 'target' => $case])

    @include('layouts.partials.professional-sidebar')

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">
                        Case #{{ $case->id }}
                        <span class="priority-badge {{ $case->priority_level }} ml-2">{{ ucfirst($case->priority_level) }}</span>
                        <span class="status-badge {{ $case->status }} ml-1">{{ ucfirst(str_replace('_', ' ', $case->status)) }}</span>
                    </h1>
                    <p class="text-sm text-gray-500 hidden sm:block">
                        {{ $case->session->seeker->generated_alias ?? 'Anonymous' }} · Since {{ $case->created_at->timezone('Asia/Manila')->format('M d, Y') }}
                    </p>
                </div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('professional.cases') }}" class="btn-outline">
                    <x-ui-icon name="arrow-left" class="mr-1" /> Back
                </a>
                @if(in_array($case->status, \App\Models\Referral::ACTIVE_STATUSES, true) && !$case->hasPendingCompletion())
                    <button class="btn-outline" onclick="openStatusModal()">
                        <x-ui-icon name="connection" class="mr-1" /> Update Status
                    </button>
                @endif
            </div>
        </div>

        @include('partials.professional-completion', ['referral' => $case])
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <!-- Case Details -->
            <div class="lg:col-span-1 space-y-6">
                <section class="card">
                    <div class="card-header"><h3>Released contact details</h3></div>
                    @if($case->identity_disclosed && $case->help_seeker_consent && in_array($case->status, \App\Models\Referral::ACTIVE_STATUSES, true))
                        <p class="text-sm text-gray-500 mb-3">View the name and contact fields authorized by the Adviser. Each access is recorded.</p>
                        <a class="btn-primary" href="{{ route('identity.show', $case) }}">View released identity</a>
                    @else
                        <p class="text-sm text-gray-500">Identity access requires current consent and Adviser authorization. The case uses the Seeker's alias until details are released.</p>
                    @endif
                </section>

                <div class="card">
                    <div class="card-header">
                        <h3>Case Details</h3>
                    </div>
                    <div class="info-row">
                        <span class="label">Seeker</span>
                        <span class="value">{{ $case->session->seeker->generated_alias ?? 'Anonymous' }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Helper</span>
                        <span class="value">{{ optional($case->helper)->full_name ?? 'Unknown' }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Adviser</span>
                        <span class="value">{{ optional($case->adviser)->full_name ?? 'Unassigned' }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Area of Concern</span>
                        <span class="value">{{ optional($case->session->concern)->concern_name ?? 'General' }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Referral Date</span>
                        <span class="value">{{ $case->created_at->timezone('Asia/Manila')->format('M d, Y') }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Last Update</span>
                        <span class="value">{{ $case->updated_at->diffForHumans() }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Next Follow-up</span>
                        <span class="value">{{ $nextFollowUp ? \Carbon\Carbon::parse($nextFollowUp)->format('M d, Y') : '—' }}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Interventions</span>
                        <span class="value">{{ $notes->count() }}</span>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3>Referral Reason</h3>
                    </div>
                    <p class="text-sm text-gray-600 leading-relaxed">
                        {{ $case->referral_reason }}
                    </p>
                </div>
            </div>

            <!-- Case history with this Seeker (all referrals and follow-ups in one timeline) -->
            @if(isset($history))
            <div class="card mb-6" id="seeker-case-history">
                <div class="card-header">
                    <h3>Case history with this Seeker</h3>
                    <span class="text-sm text-gray-500">{{ $history['referrals']->count() }} {{ \Illuminate\Support\Str::plural('referral', $history['referrals']->count()) }} · one record per Seeker</span>
                </div>
                <div class="case-history-refs">
                    @foreach($history['referrals'] as $i => $ref)
                        <a href="{{ route('professional.cases.show', $ref->case_reference) }}" class="case-history-ref {{ $ref->id === $case->id ? 'is-current' : '' }}" @if($ref->id === $case->id) aria-current="page" @endif>
                            <strong>Referral #{{ $ref->id }}</strong>@if($i > 0) <span>Follow-up {{ $i }}</span>@endif
                            <small>{{ $ref->referral_date?->timezone('Asia/Manila')->format('M d, Y') }} · {{ ucwords(str_replace('_', ' ', $ref->status)) }}</small>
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
            @endif

            <!-- Intervention History -->
            <div class="lg:col-span-2 space-y-6">
                <div class="card">
                    <div class="card-header">
                        <h3>Intervention History</h3>
                        <span class="text-sm text-gray-400">{{ $notes->count() }} note(s)</span>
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

                                            <strong>Follow-up:</strong>
                                            @if($note->follow_up_date) {{ $note->follow_up_date->format('M d, Y') }} @endif
                                            @if($note->follow_up_plan) – {{ $note->follow_up_plan }} @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-center py-10 text-gray-400">
                            <p class="text-lg font-medium text-gray-600">No intervention notes yet</p>
                            <p class="text-sm">Document your first intervention below</p>
                        </div>
                    @endif
                </div>

                @if(in_array($case->status, \App\Models\Referral::ACTIVE_STATUSES, true) && !$case->hasPendingCompletion())
                    <!-- Add Intervention Notes -->
                    <div class="card">
                        <div class="card-header">
                            <h3>Add Intervention Note</h3>
                        </div>

                        <form method="POST" action="{{ route('professional.cases.notes', $case->case_reference) }}" class="space-y-4">
                            @csrf
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Intervention Type <span class="text-red-500">*</span></label>
                                <select name="intervention_type" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" required>
                                    <option value="">Select type...</option>
                                    <option value="initial_assessment">Initial Assessment</option>
                                    <option value="individual_therapy">Individual Therapy</option>
                                    <option value="group_therapy">Group Therapy</option>
                                    <option value="counseling_session">Counseling Session</option>
                                    <option value="crisis_intervention">Crisis Intervention</option>
                                    <option value="psychoeducation">Psychoeducation</option>
                                    <option value="family_therapy">Family Therapy</option>
                                    <option value="telehealth_session">Telehealth Session</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Session Summary <span class="text-red-500">*</span></label>
                                <textarea name="notes" rows="4" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" placeholder="Document the intervention, observations, and progress..." required></textarea>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Follow-up Plan</label>
                                <textarea name="follow_up_plan" rows="2" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" placeholder="Planned next steps for this case..."></textarea>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Follow-up Date</label>
                                <input type="date" name="follow_up_date" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none">
                            </div>

                            <button type="submit" class="btn-primary w-full justify-center">
                                <x-ui-icon name="save" class="mr-1" /> Save Intervention Note
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            Clinical documentation, kept confidential.
        </div>

    </main>

    <!-- Update Status Modal -->
    <div class="modal-overlay" id="statusModal">
        <div class="modal-box">
            <div class="flex items-center gap-3 mb-4">

                <h3 class="text-xl font-bold text-gray-800">Update Case Status</h3>
            </div>
            <p class="text-gray-500 text-sm mb-4">Change the status of case #{{ $case->id }}. Use Complete referral when the work is finished; it closes the referral and the Adviser can reopen it within 7 days.</p>

            <form method="POST" action="{{ route('professional.cases.status', $case->case_reference) }}">
                @csrf
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">New Status <span class="text-red-500">*</span></label>
                    <select name="status" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" required>
                        <option value="{{ \App\Models\Referral::STATUS_IN_PROGRESS }}" {{ $case->status === \App\Models\Referral::STATUS_IN_PROGRESS ? 'selected' : '' }}>In Progress</option>


                    </select>
                </div>
                <div class="flex gap-3">
                    <button type="button" class="btn-outline flex-1" onclick="closeStatusModal()">Cancel</button>
                    <button type="submit" class="btn-primary flex-1">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            document.querySelectorAll('.flash-alert').forEach(alert => {
                setTimeout(() => alert.remove(), 5000);
            });
        });

        function openStatusModal() {
            document.getElementById('statusModal').classList.add('active');
        }

        function closeStatusModal() {
            document.getElementById('statusModal').classList.remove('active');
        }

        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
    </script>

    @if($errors->any())
        <div class="flash-alert error">

            {{ $errors->first() }}
        </div>
    @endif
    @if(session('success'))
        <div class="flash-alert">{{ session('success') }}</div>
    @endif

    @include('layouts.partials.pwa-banner')

</body>
</html>