<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – Session Preferences</title>

    <!-- Tailwind -->
    <!-- Google Fonts -->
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

        .form-card {
            background: white;
            border-radius: 24px;
            padding: 32px 36px;
            border: 1px solid var(--gray-200);
            box-shadow: 0 4px 20px rgba(0,0,0,0.01);
        }

        .form-label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-700);
            margin-bottom: 6px;
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border-radius: 14px;
            border: 1.5px solid var(--gray-200);
            outline: none;
            transition: all 0.2s ease;
            background: white;
            font-size: 14px;
        }
        .form-input:focus {
            border-color: var(--green-500);
            box-shadow: 0 0 0 3px rgba(4,160,82,0.08);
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
        }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
    <link rel="stylesheet" href="{{ asset('css/seeker-request.css') }}?v={{ filemtime(public_path('css/seeker-request.css')) }}">
</head>
<body class="compass-compact">

    @include('partials.sidebar', [
        'active' => ['request.preferences*'],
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
                    <p class="text-sm text-gray-500 hidden sm:block">
                        <span class="text-green-600">Step 2 of 3</span> · Session Preferences
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
            </div>
        </div>

        <!-- Step Indicator -->
        @include('request.partials.progress', ['currentStep'=>2])

        <!-- ─── FORM CARD ─── -->
        <div class="form-card">

            <form id="preferencesForm" class="form-maximized" method="POST" action="{{ route('request.preferences.process') }}" data-request-form>
                @csrf
                <input type="hidden" name="instrument_version" value="{{ \App\Services\CompactScreening::FORM_VERSION }}">
                <input type="hidden" name="stage" value="preferences">
                <input type="hidden" name="session_id" value="{{ $session->id }}">
                @if($draft)<p class="text-sm text-gray-500 mb-4" role="status">Your previously saved language preference was restored.</p>@endif

                <div class="form-row">

                <!-- ============================================ -->
                <!-- SECTION 1: SUPPORT MODE                     -->
                <!-- ============================================ -->
                <div class="form-section-compact">
                    <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-1">Communication mode</h3>
                    @php
                        $voiceAvailability = app(\App\Services\VoiceConfiguration::class)->availability();
                        $voiceReady = $voiceAvailability === 'ready';
                    @endphp
                        <p class="text-sm text-gray-500 mb-4">Choose how you want to talk with your Helper.</p>
                        <div class="request-mode-options">
                            <label class="request-mode-option"><input type="radio" name="support_mode" value="chat" @checked(!$voiceReady || old('support_mode','chat') === 'chat') required><span><strong>Text chat</strong><small>Private text-based conversation</small></span><x-ui-icon name="message" /></label>
                            <label class="request-mode-option {{ !$voiceReady ? 'is-unavailable' : '' }}"><input type="radio" name="support_mode" value="voice" @checked($voiceReady && old('support_mode') === 'voice') @disabled(!$voiceReady) aria-describedby="voiceAvailability"><span><strong>Voice call</strong><small>Live audio with text chat available</small></span><x-ui-icon name="phone" /></label>
                        </div>
                    @if($voiceReady)
                        <p id="voiceAvailability" class="request-mode-status">Voice calls are available. Choose Voice call to continue with live audio.</p>
                        <label class="flex items-start gap-2 text-sm mt-3"><input type="checkbox" name="voice_participation" value="1" @checked(old('voice_participation'))> <span>For Voice, I agree to a live audio call with my assigned Helper. My supervising COMPASS Adviser or a COMPASS Moderator may listen live to keep support safe, and I will see a notice when they do. Text chat stays available if the call fails.</span></label>
                        @error('voice_participation')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                        <label class="flex items-start gap-2 text-sm mt-3"><input type="checkbox" name="voice_recording" value="1" @checked(old('voice_recording'))> <span>For Voice, I agree that the call is recorded. The recording is encrypted, used only for Adviser supervision, competency evaluation, quality assurance, referral review, emergency verification and incident investigation, and deleted after the retention period. Calls are not transcribed. If I prefer not to be recorded, I can choose Text chat.</span></label>
                        @error('voice_recording')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    @else
                        <p id="voiceAvailability" class="request-mode-status" role="status">{{ $voiceAvailability === 'preparing' ? 'Voice calls are getting ready. Refresh this page in two minutes, or continue with text chat.' : 'Voice calls are temporarily unavailable. You can continue with text chat.' }}</p>
                    @endif
                    @error('support_mode')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                    <p class="request-review-note"><x-ui-icon name="info" /> A COMPASS Adviser may read your chat, listen live to your call, or review its recording, and a COMPASS Moderator may read your chat or listen live while it happens, to keep support safe and of good quality. A COMPASS Moderator may assist or continue your chat to keep it safe. Voice calls are recorded; text chat is not.</p>
                </div>

                <!-- ============================================ -->
                <!-- SECTION 2: PREFERRED LANGUAGE               -->
                <!-- ============================================ -->
                <div class="form-section-compact">
                    <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-1">Preferences</h3>
                    <p class="text-sm text-gray-500 mb-4">Select your preferred language.</p>

                    <div>
                        <label class="form-label" for="preferred_language">Preferred Language <span class="text-red-500">*</span></label>
                        <select id="preferred_language" name="preferred_language" class="form-input" required>
                            <option value="">Select language...</option>
                            <option value="English" {{ old('preferred_language', $draft?->payload['preferred_language'] ?? auth()->user()->preferred_language) == 'English' ? 'selected' : '' }}>English</option>
                            <option value="Tagalog" {{ old('preferred_language', $draft?->payload['preferred_language'] ?? auth()->user()->preferred_language) == 'Tagalog' ? 'selected' : '' }}>Tagalog</option>
                            <option value="English/Tagalog" {{ old('preferred_language', $draft?->payload['preferred_language'] ?? auth()->user()->preferred_language) == 'English/Tagalog' ? 'selected' : '' }}>Both (English and Tagalog)</option>
                        </select>
                        @error('preferred_language')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    @include('request.partials.same-helper')
                </div>

                <!-- ============================================ -->
                <!-- FORM ACTIONS                                -->
                <!-- ============================================ -->
                </div>
                <div class="actions-compact">
                    <a href="{{ route('seeker.dashboard') }}" class="btn-outline">
                        <x-ui-icon name="arrow-left" class="mr-2" /> Back
                    </a>

                    <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                        <button type="submit" id="preferencesSubmit" class="btn-primary w-full sm:w-auto">
                            Find a Helper <x-ui-icon name="arrow-right"  />
                        </button>
                    </div>
                </div>

            </form>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            You are not alone. We are here for you.
        </div>

    </main>

    <!-- ══════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                   -->
    <!-- ══════════════════════════════════════════════ -->



    <script src="{{ asset('js/seeker-request.js') }}?v={{ filemtime(public_path('js/seeker-request.js')) }}" defer></script>
    @include('layouts.partials.pwa-banner')

</body>
</html>
