<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-id" content="{{ auth()->id() }}">
    <title>COMPASS – Finding a Helper</title>

    <!-- Tailwind -->
    <!-- Google Fonts -->
    <!-- Real-time seeker notifications (Echo + Reverb) -->
    @vite(['resources/js/app.js', 'resources/js/seeker-notifications.js'])

    <style>
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --green-50: #EAF8F0;
            --green-100: #D0F0D8;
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
            --gray-900: #111827;
            --red-500: #EF4444;
            --orange-500: #F59E0B;
            --yellow-500: #EAB308;
        }

        body { background: #F8FBF9; }

        /* ─── Sidebar ─── */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-w, 264px);
            height: 100vh;
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-right: 1px solid rgba(4,160,82,0.06);
            box-shadow: 4px 0 40px rgba(0,0,0,0.02);
            z-index: 100;
            transition: transform 0.35s cubic-bezier(0.4,0,0.2,1);
            display: flex;
            flex-direction: column;
            padding: 24px 16px 20px;
        }
        .sidebar.closed { transform: translateX(-100%); }

        .sidebar .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 24px;
            border-bottom: 1px solid rgba(4,160,82,0.06);
            margin-bottom: 20px;
        }
        .sidebar .logo .icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, #38C172, #038A45);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 800;
            font-size: 20px;
            box-shadow: var(--shadow-1);
        }
        .sidebar .logo span {
            font-weight: 700;
            font-size: 20px;
            color: var(--green-700);
        }

        .sidebar .nav { flex: 1; overflow-y: auto; }
        .sidebar .nav .nav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 10px 14px;
            border-radius: 12px;
            color: var(--gray-500);
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
            text-decoration: none;
            margin-bottom: 2px;
        }
        .sidebar .nav .nav-item :is(i, .compass-icon) { width: 20px; text-align: center; font-size: 16px; color: var(--gray-400); }
        .sidebar .nav .nav-item:hover { background: var(--green-50); color: var(--gray-800); }
        .sidebar .nav .nav-item:hover :is(i, .compass-icon) { color: var(--green-500); }
        .sidebar .nav .nav-item.active {
            background: var(--green-50);
            color: var(--green-700);
            font-weight: 600;
        }
        .sidebar .nav .nav-item.active :is(i, .compass-icon) { color: var(--green-500); }
        .sidebar .nav .nav-item .badge {
            margin-left: auto;
            background: var(--green-500);
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 20px;
        }

        .sidebar .user-section {
            border-top: 1px solid rgba(4,160,82,0.06);
            padding-top: 16px;
            margin-top: auto;
        }
        .sidebar .user-section .user-card {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sidebar .user-section .user-card .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, #38C172, #038A45);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 16px;
            flex-shrink: 0;
        }
        .sidebar .user-section .user-card .info .name {
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-800);
        }
        .sidebar .user-section .user-card .info .role {
            font-size: 12px;
            color: var(--gray-400);
        }
        .sidebar .user-section .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 12px;
            padding: 8px 12px;
            border-radius: 10px;
            color: var(--gray-500);
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
            border: none;
            background: transparent;
            width: 100%;
        }
        .sidebar .user-section .logout-btn:hover {
            background: #FEE2E2;
            color: #DC2626;
        }
        .sidebar .user-section .logout-btn :is(i, .compass-icon) { width: 20px; text-align: center; }

        .main-content {
            margin-left: var(--sidebar-w, 264px);
            padding: 24px 40px 80px;
            min-height: 100vh;
        }

        /* ─── Card Styles ─── */
        .form-card {
            background: white;
            border-radius: 24px;
            padding: 32px 36px;
            border: 1px solid var(--gray-200);
            box-shadow: 0 4px 20px rgba(0,0,0,0.01);
        }

        .step-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
        }
        .step-dot {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            transition: all 0.3s ease;
            border: 2px solid var(--gray-200);
            color: var(--gray-400);
        }
        .step-dot.active {
            background: var(--green-500);
            color: white;
            border-color: var(--green-500);
        }
        .step-dot.done {
            background: var(--green-100);
            color: var(--green-600);
            border-color: var(--green-300);
        }
        .step-line {
            flex: 1;
            height: 2px;
            background: var(--gray-200);
            border-radius: 2px;
        }
        .step-line.done { background: var(--green-300); }

        .risk-badge {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .risk-badge.low { background: var(--green-100); color: var(--green-700); }
        .risk-badge.moderate { background: #FEF3C7; color: #D97706; }
        .risk-badge.high { background: #FEE2E2; color: #DC2626; }
        .risk-badge.emergency { background: #FEE2E2; color: #DC2626; }

        .resource-card {
            background: var(--gray-50);
            border-radius: 16px;
            padding: 20px 24px;
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .resource-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.04);
            border-color: var(--green-300);
        }
        .resource-card .icon {
            font-size: 28px;
            margin-bottom: 8px;
        }
        .resource-card h4 {
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-800);
        }
        .resource-card p {
            font-size: 13px;
            color: var(--gray-500);
            margin-top: 2px;
        }
        .resource-card .duration {
            font-size: 12px;
            color: var(--gray-400);
            margin-top: 8px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--green-500), var(--green-600));
            color: white;
            font-weight: 600;
            padding: 14px 36px;
            border-radius: 50px;
            border: none;
            box-shadow: none;
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: none;
        }

        .btn-outline {
            background: transparent;
            color: var(--gray-600);
            font-weight: 600;
            padding: 14px 28px;
            border-radius: 50px;
            border: 1.5px solid var(--gray-200);
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-outline:hover {
            background: var(--gray-50);
            border-color: var(--gray-300);
        }

        /* ─── Bottom Nav ─── */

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

        /* ─── Responsive ─── */
        @media (min-width: 769px) {
            .sidebar-overlay { display: none !important; }
        }
        @media (max-width: 1024px) {
            .main-content { padding: 20px 24px 80px; }
            .form-card { padding: 24px 20px; }
        }
        @media (max-width: 768px) {
            .sidebar { width: 280px; padding: 16px; }
            .main-content { margin-left: 0; padding: 16px 16px 100px; }
            .hamburger { display: block; }
            .form-card { padding: 20px 16px; border-radius: 16px; }
            .btn-primary, .btn-outline { padding: 12px 24px; font-size: 14px; width: 100%; justify-content: center; }
            .step-dot { width: 28px; height: 28px; font-size: 11px; }
        }
        @media (max-width: 480px) {
            .form-card { padding: 16px 12px; }
            .step-dot { width: 24px; height: 24px; font-size: 11px; }
            .resource-card { padding: 16px; }
        }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
    <link rel="stylesheet" href="{{ asset('css/seeker-request.css') }}?v={{ filemtime(public_path('css/seeker-request.css')) }}">
</head>
<body class="compass-compact">

    @include('partials.sidebar', [
        'active' => ['request.matching*'],
        'role'   => 'Help Seeker',
    ])

    <!-- ══════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                 -->
    <!-- ══════════════════════════════════════════════ -->

    <main class="main-content request-flow-compact">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">Request Peer Support</h1>
                </div>
            </div>
            <div class="flex items-center gap-3">
            </div>
        </div>

        <!-- Step Indicator -->
        @include('request.partials.progress', ['currentStep'=>3])

        @foreach(['success', 'info'] as $flashKey)
            @if(session($flashKey))
                <div role="status" style="padding:14px 16px;background:#eaf8f0;border:1px solid #d4eee0;border-radius:12px;margin-bottom:16px;color:#163B2D;">{{ session($flashKey) }}</div>
            @endif
        @endforeach

        <!-- ─── MATCHING CARD ─── -->
        <div class="form-card">
            @include('request.partials.queue-review')

            <!-- Live reassignment state (filled in real time by seeker-notifications.js) -->
            <div id="matchingLiveState" class="hidden"></div>

            @if($session->match_status === 'withdrawn_for_emergency' && $session->session_status === 'waiting')
            {{-- The Helper chose an emergency request instead; the Seeker keeps first place either way. --}}
            <dialog id="stillFindingHelper" class="cm-dialog" data-tone="primary" aria-labelledby="stillFindingHelperTitle" data-key="compass-still-finding:{{ $session->id }}:{{ $session->queue?->bumped_for_emergency_at?->timestamp }}">
                <div class="cm-scroll">
                    <div class="cm-head">
                        <span class="cm-icon" aria-hidden="true"><x-ui-icon name="clock" /></span>
                        <div>
                            <h2 id="stillFindingHelperTitle" class="cm-title">Your Helper was needed for an urgent case</h2>
                            <p class="cm-text">You're first in line and will be connected as soon as a Helper is free.</p>
                        </div>
                    </div>
                </div>
                <div class="cm-actions">
                    <a class="cm-btn" href="{{ route('selfhelp') }}" data-still-finding-close>Self-help while I wait</a>
                    <button type="button" class="cm-btn cm-btn--primary" data-still-finding-close autofocus>Stay in line</button>
                </div>
            </dialog>
            <script>
            (() => {
                const dialog = document.getElementById('stillFindingHelper');
                let seen = false;
                try { seen = sessionStorage.getItem(dialog.dataset.key) === '1'; } catch (e) {}
                dialog.querySelectorAll('[data-still-finding-close]').forEach(el => el.addEventListener('click', () => {
                    try { sessionStorage.setItem(dialog.dataset.key, '1'); } catch (e) {}
                    if (el.tagName === 'BUTTON') dialog.close();
                }));
                if (!seen) (document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => dialog.showModal(), {once: true}) : dialog.showModal());
            })();
            </script>
            @endif

            <!-- ============================================ -->
            <!-- SESSION ACTIVE (helper accepted)             -->
            <!-- ============================================ -->
            @if($session->isActive() && (!$session->helper_accepted_at || !$session->helper))
                <div class="text-center py-4">
                    <h2 class="text-xl font-bold text-gray-800">Confirming your Helper connection</h2>
                    <p class="text-gray-500 mt-2">
                        @if(!$session->helper_accepted_at)
                            This older request has no recorded helper acceptance. Please contact your support team.
                        @else
                            The helper connection for this request cannot be confirmed. Please contact your support team.
                        @endif
                    </p>
                </div>
            @elseif($session->isActive())
                <div class="text-center py-4">
                    <h2 class="text-2xl font-bold text-gray-800">Your chat is ready</h2>
                    <p class="text-gray-500 mt-2">A helper accepted your request. Your session is now active.</p>

                    <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-center">
                        <a href="{{ route($session->session_type === 'voice' && ! $session->voice_consent_obtained ? 'request.voice-consent' : ($session->session_type === 'voice' ? 'session.voice' : 'session.chat'), ['session_id'=>$session->id]) }}" class="btn-primary">
                            <x-ui-icon name="message" class="mr-2" /> {{ $session->session_type === 'voice' ? 'Continue to Voice' : 'Open chat' }}
                        </a>
                        <a href="{{ route('seeker.dashboard') }}" class="btn-outline w-full sm:w-auto">
                            <x-ui-icon name="home" class="mr-2" /> Dashboard
                        </a>
                    </div>
                </div>

            <!-- ============================================ -->
            <!-- HELPER ASSIGNED (waiting for acceptance)      -->
            <!-- ============================================ -->
            @elseif($session->helper_accepted_at && $session->workflow_state === 'session_ready')
                <div id="preparingSection" class="text-center py-4">
                    <h2 class="text-xl font-bold text-gray-800">Your helper is preparing</h2>
                    <p class="text-gray-500 mt-2">Your request has been accepted. Chat opens when your helper starts the session.</p>
                    <p class="text-sm text-gray-500 mt-3">Request {{ $session->reference_number }} &middot; {{ $availableHelper?->public_alias ?? 'Peer Helper' }}</p>

                    <a class="btn-outline mt-4" href="{{ route('seeker.requests.show',$session) }}">View request details</a>
                    @include('request.partials.resources')
                </div>
            @elseif($session->isHelperAssigned())
                <div class="text-center py-4">
                    <h2 class="text-2xl font-bold text-gray-800">Waiting for helper acceptance</h2>
                    <p class="text-gray-500 mt-2 max-w-md mx-auto">
                        A helper has been notified about your request. Please wait while they review it.
                    </p>

                    @if($session->scheduled_start && $session->scheduled_start->isFuture())
                        <p class="text-sm text-gray-600 mt-3">Scheduled: {{ $session->scheduled_start->copy()->timezone('Asia/Manila')->format('M d, h:i A') }}</p>
                    @endif

                    @if($availableHelper)
                        <div class="mt-6 p-4 bg-green-50 rounded-xl border border-green-200 max-w-md mx-auto">
                            <div class="flex items-center gap-4">
                                <div class="w-14 h-14 rounded-full bg-gradient-to-br from-green-400 to-green-600 flex items-center justify-center text-white text-xl font-bold flex-shrink-0">
                                    {{ substr($availableHelper->public_alias ?? 'H', 0, 1) }}
                                </div>
                                <div class="text-left">
                                    <p class="font-semibold text-gray-800">{{ $availableHelper->public_alias }}</p>
                                    <p class="text-sm text-gray-500">{{ $availableHelper->specializations ?: 'Peer support' }}</p>
                                    <span class="text-xs text-green-600 font-medium">Peer helper</span>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="mt-5 flex justify-center">
                        <div class="animate-pulse flex space-x-2">
                            <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                            <div class="w-3 h-3 bg-green-500 rounded-full animation-delay-200"></div>
                            <div class="w-3 h-3 bg-green-500 rounded-full animation-delay-400"></div>
                        </div>
                    </div>



                    <!-- Resources while waiting -->
                    @include('request.partials.resources')

                    <div class="mt-6 pt-6 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-center gap-4">
                        <form method="POST" action="{{ route('request.matching.decline') }}"
                              data-confirm="Decline helper?"
                              data-confirm-message="You will be placed back in the queue."
                              data-confirm-text="Decline">
                            @csrf
                            <button type="submit" class="btn-outline w-full">
                                <x-ui-icon name="close" class="mr-2" /> Decline &amp; Stay in Queue
                            </button>
                        </form>

                    </div>
                </div>

            <!-- ============================================ -->
            <!-- IN QUEUE (no helper available yet)            -->
            <!-- ============================================ -->
            @elseif(!$matchingAllowed)
                <div id="noHelperSection" class="text-center py-4" data-matching-blocked>
                    <h2 class="text-xl font-bold text-gray-800">Staff review in progress</h2>
                    <p class="text-gray-500 mt-2">Your request is saved. Matching becomes available when the required review is recorded.</p>
                    <p class="text-sm text-gray-500 mt-3">Request {{ $session->reference_number }}</p>
                    @include('request.partials.resources')
                </div>
            @else
                <div id="noHelperSection" class="text-center py-4">
                    <h2 class="text-xl font-bold text-gray-800" data-queue-heading>Waiting for an available helper</h2>

                    <div class="mt-4 text-sm text-gray-500">
                        <p class="mt-1 text-gray-600">{{ \App\Services\SeekerRequestPresentation::waitLabel($session) }}</p>
                        @if($currentQueueRequest?->request_status === 'waiting' && $currentQueueRequest->queue_position)
                            <p class="mt-1 text-gray-600">
                                Queue position: #<span data-queue-position>{{ $currentQueueRequest->queue_position }}</span>
                            </p>
                        @endif
                        @if(!empty($matchingReason))
                            <p class="mt-2 text-left text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 inline-block" role="status">
                                 {{ $matchingReason }}
                            </p>
                        @endif

                    </div>


                    <!-- ============================================ -->
                    <!-- RESOURCES WHILE WAITING                     -->
                    <!-- ============================================ -->
                    @include('request.partials.resources')

                    <!-- ============================================ -->
                    <!-- ACTIONS                                     -->
                    <!-- ============================================ -->
                    <div class="mt-6 pt-6 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-center gap-4">
                        <a href="{{ route('seeker.dashboard') }}" class="btn-outline w-full sm:w-auto">
                            <x-ui-icon name="home" class="mr-2" /> Return to Dashboard
                        </a>
                        <p class="text-sm text-gray-500">This page updates by itself. Your chat opens as soon as a helper is ready.</p>
                    </div>
                </div>
            @endif

        </div>

        <!-- Emergency Banner -->
        <div class="mt-6 p-4 bg-red-50 rounded-xl border border-red-200 flex items-center gap-4 flex-wrap">

            <div>
                <p class="text-sm font-medium text-red-700">Need immediate help?</p>
                <p class="text-xs text-red-600">COMPASS is not an emergency service. If you are in danger, dial <a href="tel:911" class="font-bold underline">911</a> or call the NCMH crisis line <a href="tel:1553" class="font-bold underline">1553</a> (free, 24/7), or open the emergency page.</p>
            </div>
            <a href="{{ route('emergency') }}" class="px-6 py-2 bg-red-500 text-white text-sm font-semibold rounded-full hover:bg-red-600 transition ml-auto">Emergency support</a>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            You are not alone. We are here for you.
        </div>

    @include('request.partials.screening-follow-up')
    </main>

    <!-- ══════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                   -->
    <!-- ══════════════════════════════════════════════ -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Auto re-check for an available helper while waiting. The server
            // runs the matching check on each load, so a single guarded reload
            // loop keeps the queue fresh, including local setups without a
            // scheduler. Hidden pages and open dialogs are left alone.
            const noHelperSection = document.querySelector('#noHelperSection, #preparingSection') || ({{ $session->isHelperAssigned() ? 'true' : 'false' }} ? document.getElementById('matchingLiveState') : null);
            if (noHelperSection) {
                setInterval(function() {
                    if (!document.hidden && !document.querySelector('dialog[open]')) window.location.reload();
                }, 8000);
            }
        });
    </script>

    @include('layouts.partials.pwa-banner')

</body>
</html>
