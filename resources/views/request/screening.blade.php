<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – Request Support</title>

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
            --orange-500: #F59E0B;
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

        /* ─── Form Styles ─── */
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

        textarea.form-input { resize: vertical; min-height: 100px; }

        .char-count {
            font-size: 12px;
            color: var(--gray-400);
            text-align: right;
            margin-top: 4px;
        }
        .char-count.warning { color: var(--orange-500); }
        .char-count.danger { color: var(--red-500); }

        .radio-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .radio-option {
            flex: 1;
            min-width: 100px;
        }
        .radio-option input[type="radio"] { display: none; }
        .radio-option label {
            display: block;
            padding: 14px 16px;
            border-radius: 14px;
            border: 1.5px solid var(--gray-200);
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 500;
            font-size: 14px;
            color: var(--gray-600);
        }
        .radio-option input[type="radio"]:checked + label {
            border-color: var(--green-500);
            background: var(--green-50);
            color: var(--green-700);
        }
        .radio-option label:hover {
            border-color: var(--green-300);
            background: var(--gray-50);
        }
        .radio-option .sub-text {
            display: block;
            font-size: 12px;
            font-weight: 400;
            color: var(--gray-400);
            margin-top: 4px;
        }

        .safety-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .safety-btn {
            flex: 1;
            min-width: 100px;
        }
        .safety-btn input[type="radio"] { display: none; }
        .safety-btn label {
            display: block;
            padding: 14px 20px;
            border-radius: 14px;
            border: 1.5px solid var(--gray-200);
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 500;
            font-size: 14px;
            color: var(--gray-600);
        }
        .safety-btn input[type="radio"]:checked + label {
            border-color: var(--green-500);
            background: var(--green-50);
            color: var(--green-700);
        }
        .safety-btn input[type="radio"][value="yes"]:checked + label {
            border-color: var(--red-500);
            background: #FEE2E2;
            color: var(--red-500);
        }
        .safety-btn label:hover {
            border-color: var(--gray-300);
            background: var(--gray-50);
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
        .risk-badge.emergency {
            background: #FEE2E2;
            color: #DC2626;
            animation: pulse-risk 1.5s ease-in-out infinite;
        }

        @keyframes pulse-risk {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.6; }
        }

        .risk-card {
            border-radius: 16px;
            padding: 20px 24px;
            border-left: 4px solid var(--green-500);
        }
        .risk-card.low { border-left-color: var(--green-500); background: var(--green-50); }
        .risk-card.moderate { border-left-color: #D97706; background: #FEF3C7; }
        .risk-card.high { border-left-color: #DC2626; background: #FEE2E2; }
        .risk-card.emergency { border-left-color: #DC2626; background: #FEE2E2; }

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
            .radio-option { min-width: 80px; }
            .radio-option label { padding: 12px 14px; font-size: 13px; }
            .safety-btn { min-width: 80px; }
            .safety-btn label { padding: 12px 14px; font-size: 13px; }
            .btn-primary, .btn-outline { padding: 12px 24px; font-size: 14px; width: 100%; justify-content: center; }
            .step-dot { width: 28px; height: 28px; font-size: 11px; }
        }
        @media (max-width: 480px) {
            .form-card { padding: 16px 12px; }
            .radio-option { min-width: 100%; }
            .safety-btn { min-width: 100%; }
            .step-dot { width: 24px; height: 24px; font-size: 11px; }
        }

        /* ─── Safety check modal ─── */
        #safetyModal {
            border: 0;
            border-radius: 20px;
            padding: 0;
            position: fixed;
            inset: 0;
            margin: auto;
            width: min(620px, calc(100% - 32px));
            max-height: 88dvh;
            color: #163B2D;
            background: white;
            box-shadow: 0 24px 80px rgba(0,0,0,0.2);
            font-family: 'Inter', sans-serif;
        }
        #safetyModal::backdrop { background: rgba(15,35,25,.5); backdrop-filter: blur(3px); }
        .safety-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }
        .safety-modal-header h2 { font-size: 18px; font-weight: 800; color: #991b1b; margin: 0; }
        .safety-modal-body { padding: 8px 24px 20px; max-height: 60dvh; overflow: auto; }
        .safety-modal-body h3 { font-size: 14px; font-weight: 700; margin: 16px 0 8px; }
        .safety-modal-body p, .safety-modal-body li { font-size: 13px; line-height: 1.7; color: #64748b; }
        .hotline-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid #fee2e2;
            background: #fef2f2;
            border-radius: 12px;
            margin-bottom: 10px;
        }
        .hotline-card .hotline-name { font-weight: 600; font-size: 13px; color: #7f1d1d; }
        .hotline-card .hotline-number {
            background: #b91c1c;
            color: white;
            font-weight: 700;
            font-size: 14px;
            padding: 6px 14px;
            border-radius: 20px;
            white-space: nowrap;
        }
        .self-help-item {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            padding: 10px 4px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
            color: #374151;
        }
        .self-help-item :is(i, .compass-icon) { color: var(--green-500); margin-top: 3px; }
        .self-help-item a { color: var(--green-600); font-weight: 600; text-decoration: none; }
        .safety-modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            padding: 16px 24px;
            border-top: 1px solid #e5e7eb;
            background: #f8fbf9;
        }
        .safety-modal-footer button, .safety-modal-footer a.primary {
            border: 1px solid #d1e5d9;
            background: white;
            color: #027039;
            border-radius: 10px;
            padding: 10px 18px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .safety-modal-footer button.primary, .safety-modal-footer a:hover.primary { background: #04a052; color: white; border-color: #04a052; }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
    <link rel="stylesheet" href="{{ asset('css/seeker-request.css') }}?v={{ filemtime(public_path('css/seeker-request.css')) }}">
</head>
<body class="compass-compact">

    @include('partials.sidebar', [
        'active' => ['request.screening*'],
        'role'   => 'Help Seeker',
    ])

    <!-- ══════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                 -->
    <!-- ══════════════════════════════════════════════ -->

    <main class="main-content request-flow-compact">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-5">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">What's on your mind?</h1>
                    <p class="text-sm text-gray-500">Pick your topics and how you want to talk. That's it.</p>
                </div>
            </div>
        </div>

        @php
            $voiceAvailability = app(\App\Services\VoiceConfiguration::class)->availability();
            $voiceReady = $voiceAvailability === 'ready';
            $selectedConcerns = array_map('intval', (array) old('concern_ids', array_filter([$draft?->payload['concern_id'] ?? null])));
            $language = old('preferred_language', $draft?->payload['preferred_language'] ?? auth()->user()->preferred_language ?? 'English');
            $mode = old('support_mode', $voiceReady ? (auth()->user()->preferred_communication_mode ?? 'chat') : 'chat');
        @endphp

        <!-- ─── ONE-PAGE REQUEST ─── -->
        <div class="form-card">

            <form id="screeningForm" class="form-maximized request-one-page" method="POST" action="{{ route('request.screening.process') }}" data-request-form>
                @csrf
                <input type="hidden" name="screening_form_version" value="{{ \App\Services\CompactScreening::SINGLE_VERSION }}">
                <input type="hidden" name="instrument_version" value="{{ \App\Services\CompactScreening::SINGLE_VERSION }}">
                <input type="hidden" name="stage" value="screening">
                @if($draft)<p class="text-sm text-gray-500 mb-4" role="status">Your previously saved screening entries were restored. They have not been submitted.</p>@endif

                <fieldset class="request-block" @error('concern_ids') aria-invalid="true" @enderror>
                    <legend class="request-block-title">Area of Concern <span class="request-block-hint">Pick all that fit</span></legend>
                    <div class="request-concern-chips">
                        @foreach($concerns as $concern)
                            <label class="request-chip">
                                <input type="checkbox" name="concern_ids[]" value="{{ $concern->id }}" @checked(in_array($concern->id, $selectedConcerns, true)) @if(in_array(strtolower(trim($concern->concern_name)), ['other', 'others'], true)) data-other-concern @endif>
                                <span>{{ $concern->concern_name }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="request-chip-count" data-concern-count aria-live="polite"></p>
                    @error('concern_ids')<p class="text-red-500 text-sm mt-1" role="alert">{{ $message }}</p>@enderror
                    @error('concern_id')<p class="text-red-500 text-sm mt-1" role="alert">Pick at least one topic.</p>@enderror
                    <div id="customConcernContainer" class="mt-3 hidden">
                        <label class="form-label" for="custom_concern">Tell us your other concern</label>
                        <input type="text" id="custom_concern" name="custom_concern" class="form-input" placeholder="Type your concern..." maxlength="255" value="{{ old('custom_concern', $draft?->payload['custom_concern'] ?? '') }}">
                        @error('custom_concern')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    </div>
                </fieldset>

                <fieldset class="request-block request-safety-question" @error('safety_check') aria-describedby="safety-check-error" aria-invalid="true" @enderror>
                    <legend class="request-block-title">{{ \App\Services\CompactScreening::SINGLE_QUESTION }} <span class="text-red-500" aria-label="required">*</span></legend>
                    <div class="safety-buttons">
                        @foreach(['yes'=>'Yes','no'=>'No','prefer_not_to_say'=>'Prefer not to say'] as $value=>$label)
                        <div class="safety-btn">
                            <input type="radio" id="safety_{{ $value }}" name="safety_check" value="{{ $value }}" required @checked(old('safety_check', $draft?->payload['suicidal_thoughts'] ?? null) === $value)>
                            <label for="safety_{{ $value }}">{{ $label }}</label>
                        </div>
                        @endforeach
                    </div>
                    @error('safety_check')<p id="safety-check-error" class="text-red-500 text-sm mt-1" role="alert">{{ $message }}</p>@enderror
                </fieldset>

                <fieldset class="request-block">
                    <legend class="request-block-title">How do you want to talk?</legend>
                    <div class="request-mode-options">
                        <label class="request-mode-option"><input type="radio" name="support_mode" value="chat" @checked($mode !== 'voice') required><span><strong>Chat</strong><small>Type at your own pace</small></span><x-ui-icon name="message" /></label>
                        <label class="request-mode-option {{ !$voiceReady ? 'is-unavailable' : '' }}"><input type="radio" name="support_mode" value="voice" @checked($voiceReady && $mode === 'voice') @disabled(!$voiceReady)><span><strong>Voice</strong><small>{{ $voiceReady ? 'Speak with a helper' : 'Not available right now' }}</small></span><x-ui-icon name="phone" /></label>
                    </div>
                    @if($voiceReady)
                        <label class="request-voice-agree hidden" data-voice-agree><input type="checkbox" name="voice_participation" value="1" @checked(old('voice_participation'))> <span>I agree to a live call. My Adviser or a COMPASS Moderator may listen live to keep it safe.</span></label>
                        @error('voice_participation')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                        {{-- Voice calls are recorded (Privacy Notice, Appendix Q): a separate agreement. Without it, Text chat is the option. --}}
                        <label class="request-voice-agree hidden" data-voice-agree><input type="checkbox" name="voice_recording" value="1" @checked(old('voice_recording'))> <span>I agree that the call is recorded. The recording is encrypted, used only for supervision and quality review, and deleted after the retention period. If you prefer not to be recorded, choose Text chat.</span></label>
                        @error('voice_recording')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    @endif
                    @error('support_mode')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    <div class="request-inline-fields">
                        <label class="form-label" for="preferred_language">Language</label>
                        <select id="preferred_language" name="preferred_language" class="form-input" required>
                            @foreach(['English'=>'English','Tagalog'=>'Tagalog','English/Tagalog'=>'Both'] as $value=>$label)
                                <option value="{{ $value }}" @selected($language === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @error('preferred_language')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    @include('request.partials.same-helper')
                </fieldset>

                <details class="request-note" @if(old('description', $draft?->payload['description'] ?? '')) open @endif>
                    <summary>Add a note for your helper <span>(optional)</span></summary>
                    <label class="sr-only" for="description">Note for your helper</label>
                    <textarea id="description" name="description" class="form-input" maxlength="200" data-character-count="charCount" aria-describedby="charCount" placeholder="Anything you want your helper to know first.">{{ old('description', $draft?->payload['description'] ?? '') }}</textarea>
                    <div class="char-count" id="charCount" aria-live="polite">0 / 200</div>
                    @error('description')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </details>

                <div class="actions-compact request-one-page-actions">
                    <button type="button" data-open-seeker-consent class="btn-outline">Terms and Privacy</button>
                    <button type="submit" class="btn-primary w-full sm:w-auto">
                        <span>Start <span data-start-label>chatting</span></span> <x-ui-icon name="arrow-right"  />
                    </button>
                </div>

            </form>
        </div>

        <!-- Safety check modal (opens when the safety answer is Yes) -->
        <dialog id="safetyModal" aria-labelledby="safetyModalTitle">
            <div class="safety-modal-header">
                <div>
                    <h2 id="safetyModalTitle">You are not alone</h2>
                    <p class="text-sm text-gray-500 mt-1">Helpful resources are available right now. Please review them before continuing.</p>
                </div>
                <button type="button" class="consent-action" data-close-safety aria-label="Close"><x-ui-icon name="close"  /></button>
            </div>
            <div class="safety-modal-body">
                <h3> Crisis hotlines (available 24/7)</h3>
                @forelse($hotlines as $hotline)
                    <div class="hotline-card">
                        <div>
                            <div class="hotline-name">{{ $hotline->agency_name }}</div>
                            <div class="text-xs text-gray-500 mt-0.5">{{ $hotline->description }}</div>
                        </div>
                        <span class="hotline-number">{{ $hotline->hotline }}</span>
                    </div>
                @empty
                    <p>No hotlines are listed right now. If you are in immediate danger, call 911.</p>
                @endforelse

                <h3> Self-help tools</h3>
                @forelse($selfHelp as $tool)
                    <div class="self-help-item">

                        <div>
                            <a href="{{ route('selfhelp.show', $tool->id) }}">{{ $tool->title }}</a>
                            <div class="text-xs text-gray-500">{{ $tool->description }} · {{ \App\Services\SeekerRequestPresentation::duration($tool->duration) }}</div>
                        </div>
                    </div>
                @empty
                    <p>You can browse grounding and calming activities anytime in the Self-Help section.</p>
                @endforelse

                <p class="text-xs text-gray-400 mt-4"> COMPASS cannot guarantee an immediate emergency response. If you are in danger, contact local emergency services first.</p>
            </div>
            <div class="safety-modal-footer cm-actions">
                <button type="button" class="cm-btn cm-btn--secondary" data-close-safety>Continue my request</button>
                <a class="cm-btn cm-btn--danger" href="{{ route('emergency') }}">Open Emergency page</a>
            </div>
        </dialog>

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

    </main>

    <!-- ══════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                   -->
    <!-- ══════════════════════════════════════════════ -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            // Several concerns can be picked; "Other" asks for a short label.
            const chips = [...document.querySelectorAll('input[name="concern_ids[]"]')];
            const count = document.querySelector('[data-concern-count]');
            const customContainer = document.getElementById('customConcernContainer');
            const customConcernInput = document.getElementById('custom_concern');
            const syncConcerns = () => {
                const picked = chips.filter(c => c.checked);
                count.textContent = picked.length ? picked.length + ' selected' : '';
                const other = picked.some(c => c.hasAttribute('data-other-concern'));
                customContainer.classList.toggle('hidden', !other);
                customConcernInput.toggleAttribute('required', other);
                if (!other) customConcernInput.value = '';
            };
            chips.forEach(c => c.addEventListener('change', syncConcerns));
            syncConcerns();
            document.getElementById('screeningForm').addEventListener('submit', (event) => {
                if (!chips.some(c => c.checked)) {
                    event.preventDefault();
                    count.textContent = 'Pick at least one topic.';
                    chips[0]?.focus();
                }
            });

            // Voice asks for two agreements (the call, and its recording); the button says what happens next.
            const voiceAgrees = document.querySelectorAll('[data-voice-agree]');
            const startLabel = document.querySelector('[data-start-label]');
            const syncMode = () => {
                const voice = document.querySelector('input[name="support_mode"]:checked')?.value === 'voice';
                voiceAgrees.forEach(voiceAgree => {
                    voiceAgree.classList.toggle('hidden', !voice);
                    voiceAgree.querySelector('input').toggleAttribute('required', voice);
                });
                if (startLabel) startLabel.textContent = voice ? 'voice call' : 'chatting';
            };
            document.querySelectorAll('input[name="support_mode"]').forEach(r => r.addEventListener('change', syncMode));
            syncMode();

            // ── Safety check modal ──
            const safetyModal = document.getElementById('safetyModal');
            function openSafetyModal() {
                if (safetyModal && typeof safetyModal.showModal === 'function') safetyModal.showModal();
            }
            safetyModal.querySelectorAll('[data-close-safety]').forEach(btn => {
                btn.addEventListener('click', () => safetyModal.close());
            });
            document.querySelectorAll('input[name="safety_check"]').forEach(input => {
                input.addEventListener('change', function () {
                    if (this.checked && this.value === 'yes') openSafetyModal();
                });
            });

        });
    </script>

    <script src="{{ asset('js/seeker-request.js') }}?v={{ filemtime(public_path('js/seeker-request.js')) }}" defer></script>
    @include('layouts.partials.pwa-banner')

</body>
</html>
