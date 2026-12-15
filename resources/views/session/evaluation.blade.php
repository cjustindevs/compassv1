<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>COMPASS – Session Evaluation</title>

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
            --yellow-500: #F59E0B;
        }

        body { background: #F8FBF9; }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-w, 264px);
            height: 100vh;
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(20px);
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
        .sidebar .nav .nav-item.active {
            background: var(--green-50);
            color: var(--green-700);
            font-weight: 600;
        }
        .sidebar .nav .nav-item.active :is(i, .compass-icon) { color: var(--green-500); }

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

        .main-content {
            margin-left: var(--sidebar-w, 264px);
            padding: 24px 40px 80px;
            min-height: 100vh;
        }

        .evaluation-card {
            background: white;
            border-radius: 24px;
            padding: 32px 36px;
            border: 1px solid var(--gray-200);
            box-shadow: 0 4px 20px rgba(0,0,0,0.01);
            max-width: 3xl;
        }

        .form-label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-700);
            margin-bottom: 6px;
        }

        .radio-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 4px;
        }

        .radio-option {
            flex: 1;
            min-width: 80px;
        }
        .radio-option input[type="radio"] { display: none; }
        .radio-option label {
            display: block;
            padding: 12px 16px;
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
        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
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

        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            gap: 8px;
            justify-content: center;
        }
        .star-rating input { display: none; }
        .star-rating label {
            font-size: 28px;
            color: var(--gray-300);
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .star-rating label:hover,
        .star-rating label:hover ~ label,
        .star-rating input:checked ~ label {
            color: #F59E0B;
        }

        .highlight-btn {
            padding: 8px 16px;
            border-radius: 30px;
            border: 1.5px solid var(--gray-200);
            background: white;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 13px;
            font-weight: 500;
            color: var(--gray-600);
        }
        .highlight-btn:hover {
            border-color: var(--green-300);
            background: var(--green-50);
        }
        .highlight-btn.active {
            border-color: var(--green-500);
            background: var(--green-50);
            color: var(--green-700);
        }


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
            .evaluation-card { padding: 24px 20px; }
        }
        @media (max-width: 768px) {
            .sidebar { width: 280px; padding: 16px; }
            .main-content { margin-left: 0; padding: 16px 16px 100px; }
            .hamburger { display: block; }
            .evaluation-card { padding: 20px 16px; border-radius: 16px; }
            .radio-option { min-width: 100%; }
            .btn-primary, .btn-outline { padding: 12px 24px; font-size: 14px; width: 100%; justify-content: center; }
            .star-rating label { font-size: 28px; }
        }
        @media (max-width: 480px) {
            .evaluation-card { padding: 16px 12px; }
            .star-rating label { font-size: 24px; }
            .highlight-btn { padding: 6px 12px; font-size: 12px; }
        }

        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .feedback-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
        .feedback-field { min-width: 0; padding: 16px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fafcfb; }
        .feedback-field legend { float: left; width: 100%; margin: 0 0 12px; font-size: 14px; font-weight: 600; color: #163b2d; }
        .feedback-scale { clear: both; display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; }
        .feedback-choice { position: relative; display: grid; justify-items: center; align-content: start; gap: 6px; min-height: 44px; padding: 10px 4px; border: 1px solid #d1d5db; border-radius: 10px; background: #fff; text-align: center; cursor: pointer; }
        .feedback-choice input { position: absolute; opacity: 0; pointer-events: none; }
        .feedback-point { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; background: #eef6f1; color: #163b2d; font-size: 15px; font-weight: 700; }
        .feedback-word { font-size: 12px; line-height: 1.3; color: #475569; overflow-wrap: anywhere; }
        .feedback-choice:hover { border-color: #16a34a; }
        .feedback-choice:has(input:checked) { border-color: #16a34a; background: #f0fdf4; box-shadow: 0 0 0 1px #16a34a; }
        .feedback-choice:has(input:checked) .feedback-point { background: #16a34a; color: #fff; }
        .feedback-choice:has(input:focus-visible) { outline: 3px solid #16a34a55; outline-offset: 2px; }
        .feedback-field[aria-invalid="true"] .feedback-choice { border-color: #dc2626; }
        .feedback-form label { display: block; color: #374151; font-size: 14px; font-weight: 600; line-height: 1.5; margin-bottom: 10px; }
        #evaluationForm .feedback-control { display: block; width: 100%; min-height: 44px; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 10px; background-color: white; color: #163b2d; font-family: Inter, sans-serif; font-size: 14px; outline: none; }
        #evaluationForm .feedback-control:focus { border-color: #16a34a; box-shadow: 0 0 0 3px #16a34a22; }
        #evaluationForm .feedback-control[aria-invalid="true"] { border-color: #dc2626; }
        .feedback-comments { margin-top: 24px; }
        #evaluationForm textarea.feedback-control { min-height: 112px; resize: vertical; }
        .feedback-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 12px; border-top: 1px solid #e5e7eb; margin-top: 24px; padding-top: 20px; }
        @media (max-width: 700px) {
            .feedback-grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
            #evaluationForm .feedback-control { font-size: 16px; }
            .feedback-actions .btn-primary { width: 100%; }
        }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
    <link rel="stylesheet" href="{{ asset('css/session-completion.css') }}?v={{ filemtime(public_path('css/session-completion.css')) }}">
</head>
<body class="compass-compact session-evaluation">

    @include('partials.sidebar', [
        'active' => ['session.evaluation*'],
        'role'   => 'Help Seeker',
    ])

    <!-- ══════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                 -->
    <!-- ══════════════════════════════════════════════ -->

    <main class="main-content">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-6 gap-3" data-evaluation-header>
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800">Post-Session Evaluation</h1>
                    <p class="text-sm text-gray-500 hidden sm:block">
                        Help us improve by sharing your experience.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div data-notification-slot></div>
            </div>
        </div>

        <!-- ─── EVALUATION CARD ─── -->
        <div class="evaluation-card">

            <!-- Session Details -->
            <div class="mb-6 p-4 bg-gray-50 rounded-xl grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div>
                    <span class="text-gray-400 text-xs uppercase tracking-wider">Session</span>
                    <p class="font-semibold text-gray-800">{{ $reference }}</p>
                </div>
                <div>
                    <span class="text-gray-400 text-xs uppercase tracking-wider">Helper</span>
                    <p class="font-semibold text-gray-800">{{ $helperName ?? 'Peer Helper' }}</p>
                </div>
                <div>
                    <span class="text-gray-400 text-xs uppercase tracking-wider">Duration</span>
                    <p class="font-semibold text-gray-800">{{ $duration ?? '—' }}</p>
                </div>
                <div>
                    <span class="text-gray-400 text-xs uppercase tracking-wider">Language</span>
                    <p class="font-semibold text-gray-800">{{ $language ?? 'English' }}</p>
                </div>
            </div>

            <form id="evaluationForm" class="feedback-form" data-request-form method="POST" action="{{ route('session.evaluation.process') }}">
                @csrf
                <input type="hidden" name="session_id" value="{{ $sessionId }}">
                <p class="mb-4">For each question, choose from 1 (lowest) to 5 (highest).</p>
                <div class="feedback-grid">
                @foreach(\App\Services\EvaluationInstrument::LABELS as $field => $label)
                    <fieldset class="feedback-field" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        <legend>{{ $label }} <span class="text-red-500" aria-hidden="true">*</span></legend>
                        <div class="feedback-scale">
                            @foreach(array_reverse(\App\Services\EvaluationInstrument::OPTIONS[$field]) as $point => $answer)
                                <label class="feedback-choice"><input type="radio" name="{{ $field }}" value="{{ $answer }}" required @checked(old($field) === $answer)><span class="feedback-point">{{ $point + 1 }}</span><span class="feedback-word">{{ $answer }}</span></label>
                            @endforeach
                        </div>
                        @error($field)<span id="{{ $field }}-error" class="text-sm text-red-600">{{ $message }}</span>@enderror
                    </fieldset>
                @endforeach
                </div>
                <div class="feedback-comments">
                    <label for="feedback-comments">Comments <span class="text-gray-400 font-normal">(optional)</span></label>
                    <textarea id="feedback-comments" name="comments" class="feedback-control" rows="4" maxlength="{{ \App\Services\EvaluationInstrument::COMMENTS_MAX_LENGTH }}" aria-describedby="comments-help comments-count" data-character-count="comments-count" placeholder="What worked well, or what could we improve?">{{ old('comments') }}</textarea>
                    <p id="comments-help" class="text-xs text-gray-500 mt-2">Up to {{ \App\Services\EvaluationInstrument::COMMENTS_MAX_LENGTH }} characters. Comments are optional.</p><p id="comments-count" class="text-xs text-gray-500" aria-live="polite">0 / {{ \App\Services\EvaluationInstrument::COMMENTS_MAX_LENGTH }}</p>
                    @error('comments')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="feedback-actions"><a class="btn-outline" href="{{ route('seeker.requests') }}">Back to history</a><button type="submit" class="btn-primary"><x-ui-icon name="send" class="mr-2" />Submit feedback</button></div>
            </form>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            Thank you for helping us improve.
        </div>

    </main>

    <!-- ══════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                   -->
    <!-- ══════════════════════════════════════════════ -->



    <script src="{{ asset('js/seeker-request.js') }}?v={{ filemtime(public_path('js/seeker-request.js')) }}" defer></script>
    @include('layouts.partials.pwa-banner')

</body>
</html>
