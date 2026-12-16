<!DOCTYPE html>
<html class="compass-ui" lang="en">
<head>
    @include('layouts.partials.pwa-meta')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-id" content="{{ auth()->id() }}">
    <title>COMPASS – Seeker Dashboard</title>

    <!-- Tailwind -->
    <!-- Google Fonts: Inter + Playfair Display -->
    <!-- Real-time seeker notifications (Echo + Reverb) -->
    @vite(['resources/js/app.js', 'resources/js/seeker-notifications.js'])

    <style>
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --green-50: #F0F8F2;
            --green-100: #DCF5E0;
            --green-200: #A8E0B0;
            --green-300: #6DCB80;
            --green-400: #30B650;
            --green-500: #04A052;
            --green-600: #038A45;
            --green-700: #027039;
            --green-800: #01562B;
            --green-900: #003D1E;
            --gray-50: #F9FAFB;
            --gray-100: #F3F4F6;
            --gray-200: #E5E7EB;
            --gray-300: #D1D5DB;
            --gray-400: #9CA3AF;
            --gray-500: #6B7280;
            --gray-600: #4B5563;
            --gray-700: #374151;
            --gray-800: #1F2937;
            --gray-900: #111827;
        }

        body {
            background: #F5F8F6;
            font-family: 'Inter', sans-serif;
        }

        /* ─── Scrollbar ─── */
        ::-webkit-scrollbar { width: 4px; height: 4px; }
        ::-webkit-scrollbar-track { background: var(--gray-100); }
        ::-webkit-scrollbar-thumb { background: var(--green-500); border-radius: 4px; }

        /* ─── Sidebar ─── */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-w, 264px);
            height: 100vh;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-right: 1px solid rgba(4, 160, 82, 0.08);
            box-shadow: 4px 0 40px rgba(0, 0, 0, 0.02);
            z-index: 100;
            transition: transform 0.35s cubic-bezier(0.4, 0, 0.2, 1);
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
            border-bottom: 1px solid rgba(4, 160, 82, 0.08);
            margin-bottom: 20px;
        }
        .sidebar .logo .icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--green-400), var(--green-600));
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
            letter-spacing: -0.5px;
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
            border-top: 1px solid rgba(4, 160, 82, 0.08);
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
            background: linear-gradient(135deg, var(--green-400), var(--green-600));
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

        /* ─── Main Content ─── */
        .main-content {
            margin-left: var(--sidebar-w, 264px);
            padding: 24px 32px 80px;
            min-height: 100vh;
        }

        /* ─── Hero ─── */
        .hero-section {
            background: linear-gradient(135deg, #F0F8F2 0%, #DCF5E0 40%, #F5F8F6 100%);
            border-radius: 24px;
            padding: 40px 36px;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(4, 160, 82, 0.08);
        }
        .hero-section::before {
            content: '';
            position: absolute;
            top: -40%;
            right: -10%;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(4, 160, 82, 0.06) 0%, transparent 70%);
            border-radius: 50%;
        }
        /* Project Dial-a-Friend logo fading in from the right of the welcome card. */
        .hero-section::after {
            content: '';
            position: absolute;
            top: 50%;
            right: 4%;
            height: 84%;
            max-width: 44%;
            aspect-ratio: 720 / 606;
            transform: translateY(-50%);
            background: url('/images/pdaf/pdaf-logo-full.png') center / contain no-repeat;
            background-image: image-set(url('/images/pdaf/pdaf-logo-full.webp') type('image/webp'), url('/images/pdaf/pdaf-logo-full.png') type('image/png'));
            opacity: .32;
            -webkit-mask-image: linear-gradient(to right, transparent 0%, #000 55%);
            mask-image: linear-gradient(to right, transparent 0%, #000 55%);
            pointer-events: none;
        }
        .hero-section .hero-content { position: relative; z-index: 1; }
        /* On narrow screens the text spans the card, so the whole logo sits small and faint in the
           empty corner beside the buttons. */
        @media (max-width: 767px) {
            .hero-section::after { top: auto; bottom: 12px; right: 12px; height: auto; width: 32%; max-width: 150px; transform: none; opacity: .2;
                -webkit-mask-image: none; mask-image: none; }
        }
        @media print { .hero-section::after { display: none; } }

        .hero-title {
            font-family: var(--compass-font);
            font-size: 28px;
            font-weight: 700;
            color: var(--green-800);
            line-height: 1.2;
        }
        .hero-title .highlight {
            color: var(--green-500);
            font-style: italic;
        }
        .hero-sub {
            color: var(--gray-600);
            font-size: 1rem;
            max-width: 480px;
            line-height: 1.7;
        }

        /* ─── Product Cards ─── */
        .product-card {
            background: white;
            border-radius: 20px;
            padding: 28px 24px 24px;
            border: 1px solid var(--gray-200);
            transition: all 0.35s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }
        .product-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--green-400), var(--green-500), var(--green-600));
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        .product-card:hover {
            transform: translateY(-6px);
            box-shadow: none;
            border-color: var(--green-300);
        }
        .product-card:hover::after { opacity: 1; }
        .product-card .icon-wrap {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: var(--green-50);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: var(--green-500);
            margin-bottom: 16px;
            transition: all 0.3s ease;
        }
        .product-card:hover .icon-wrap {
            background: var(--green-500);
            color: white;
            transform: scale(1.05);
        }
        .product-card h3 {
            font-weight: 700;
            font-size: 18px;
            color: var(--gray-800);
            margin-bottom: 6px;
        }
        .product-card p {
            font-size: 14px;
            color: var(--gray-500);
            line-height: 1.6;
            margin-bottom: 16px;
        }
        .product-card .btn-join {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 14px;
            color: var(--green-500);
            transition: all 0.3s ease;
            text-decoration: none;
        }
        .product-card .btn-join :is(i, .compass-icon) { transition: transform 0.3s ease; }
        .product-card:hover .btn-join :is(i, .compass-icon) { transform: translateX(6px); }
        .product-card .btn-join:hover { color: var(--green-700); }

        /* Mood check-in: text-only, no icons or emoji. */
        .mood-section {
            background: white;
            border-radius: 20px;
            padding: 24px 28px;
            border: 1px solid var(--gray-200);
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.02);
        }
        .mood-heading {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--green-600);
            margin-bottom: 6px;
        }
        .mood-legend {
            font-size: 13px;
            color: var(--gray-500);
            margin-top: 4px;
            max-width: 60ch;
        }
        .mood-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 18px;
        }
        .mood-btn {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            text-align: left;
            padding: 14px 16px;
            border-radius: 14px;
            border: 1.5px solid var(--gray-200);
            background: white;
            cursor: pointer;
            transition: border-color 0.25s ease, background 0.25s ease,
                        box-shadow 0.25s ease, transform 0.25s ease;
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-700);
        }
        .mood-btn .mood-caption {
            font-weight: 400;
            font-size: 12px;
            color: var(--gray-400);
        }
        .mood-btn:hover {
            border-color: var(--green-400);
            background: var(--green-50);
            transform: translateY(-2px);
            box-shadow: none;
        }
        .mood-btn.active {
            border-color: var(--green-500);
            background: var(--green-50);
            color: var(--green-700);
            box-shadow: none;
        }
        .mood-btn.active .mood-caption { color: var(--green-600); }
        .mood-btn:focus-visible {
            outline: 3px solid var(--green-500);
            outline-offset: 2px;
        }
        .mood-response {
            margin-top: 16px;
            padding: 14px 18px;
            background: var(--green-50);
            border: 1px solid var(--green-200);
            border-radius: 14px;
            color: var(--green-800);
            font-size: 14px;
            line-height: 1.65;
        }
        .mood-save { display: grid; gap: 8px; margin-top: 12px; }
        .mood-save[hidden], .mood-save [hidden] { display: none !important; }
        .mood-save-question { display: block; font-size: 13px; font-weight: 600; }
        .mood-save-row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px; }
        .mood-save-chip, .mood-save-button { min-height: 38px; padding: 6px 14px; border-radius: 999px; border: 1px solid var(--green-200); background: #fff; color: var(--green-800); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
        .mood-save-chip:hover, .mood-save-button:hover { border-color: var(--green-600); }
        .mood-save-button { justify-self: start; background: var(--green-600); border-color: var(--green-600); color: #fff; }
        .mood-saved, .mood-help { margin: 0; font-size: 14px; }
        .mood-saved a, .mood-help a { color: var(--green-700); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
        .mood-response .mood-response-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--green-600);
            margin-bottom: 4px;
        }


        /* ─── Quote Card ─── */
        .quote-card {
            background: var(--green-50);
            border-radius: 16px;
            padding: 28px 32px;
            border-left: 4px solid var(--green-500);
            position: relative;
        }
        .quote-card .quote-mark {
            font-family: var(--compass-font);
            font-size: 28px;
            color: var(--green-300);
            opacity: 0.3;
            line-height: 0.8;
            position: absolute;
            top: 12px;
            left: 16px;
        }
        .quote-card p {
            font-size: 16px;
            color: var(--gray-700);
            font-style: italic;
            padding-left: 32px;
            line-height: 1.8;
        }
        .quote-card .attribution {
            font-style: normal;
            font-weight: 600;
            color: var(--green-600);
            font-size: 14px;
            display: block;
            margin-top: 8px;
            padding-left: 32px;
        }

        /* ─── Glass Card ─── */
        .glass-card {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 20px;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.02);
            transition: all 0.3s ease;
        }
        .glass-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 40px rgba(0, 0, 0, 0.04);
        }
        /* Home shortcut tiles: an icon and an arrow so they read as links, not static text. */
        .seeker-quick-link { border-color: #d1fae5; }
        .seeker-quick-icon { display: grid; place-items: center; flex: 0 0 40px; width: 40px; height: 40px; border-radius: 12px; background: #ecfdf5; color: #087341; }
        .seeker-quick-link--crisis .seeker-quick-icon { background: #fef2f2; color: #b91c1c; }
        .seeker-quick-arrow { flex: 0 0 auto; color: #087341; transition: transform .15s ease; }
        .seeker-quick-link:hover .seeker-quick-arrow, .seeker-quick-link:focus-visible .seeker-quick-arrow { transform: translateX(3px); }
        html.dark .seeker-quick-link { border-color: #1f3b2f; }
        html.dark .seeker-quick-icon { background: #12302a; color: #6ee7b7; }
        html.dark .seeker-quick-link--crisis .seeker-quick-icon { background: #3b1414; color: #fca5a5; }
        html.dark .seeker-quick-arrow { color: #6ee7b7; }
        @media (prefers-reduced-motion: reduce) { .seeker-quick-arrow { transition: none; } }

        /* ─── Stats Cards ─── */
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.06);
        }
        .stat-number {
            font-size: 28px;
            font-weight: 800;
            color: var(--gray-800);
        }
        .stat-label { font-size: 13px; color: var(--gray-500); }
        .stat-change {
            font-size: 12px;
            font-weight: 600;
            padding: 2px 10px;
            border-radius: 20px;
        }
        .stat-change.positive { background: var(--green-100); color: var(--green-700); }
        .stat-change.negative { background: #FEE2E2; color: #DC2626; }

        /* ─── Table ─── */
        .table-container { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .table-container table { min-width: 600px; width: 100%; }
        .table-container th {
            font-size: 11px;
            font-weight: 600;
            color: var(--gray-400);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 12px 16px;
            text-align: left;
        }
        .table-container td {
            padding: 12px 16px;
            font-size: 14px;
            color: var(--gray-700);
            border-top: 1px solid var(--gray-100);
        }
        .table-container tr:hover td { background: var(--gray-50); }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-badge.completed { background: var(--green-100); color: var(--green-700); }
        .status-badge.active { background: #DBEAFE; color: #1D4ED8; }
        .status-badge.pending { background: #FEF3C7; color: #D97706; }

        .stars { color: #F59E0B; font-size: 13px; letter-spacing: 1px; }

        /* ─── Resource Cards ─── */
        .resource-card {
            background: white;
            border-radius: 14px;
            padding: 16px 20px;
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .resource-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.06);
            border-color: var(--green-500);
        }
        .resource-card .icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--green-50);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        .resource-card .info h4 { font-weight: 600; font-size: 14px; color: var(--gray-800); }
        .resource-card .info p { font-size: 12px; color: var(--gray-500); margin-top: 2px; }

        /* ─── Bottom Nav ─── */

        /* ─── Hamburger ─── */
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
            background: rgba(0, 0, 0, 0.25);
            z-index: 99;
        }
        .sidebar-overlay.active { display: block; }

        .btn-primary {
            background: linear-gradient(135deg, var(--green-500), var(--green-600));
            color: white;
            font-weight: 600;
            padding: 12px 28px;
            border-radius: 14px;
            border: none;
            box-shadow: none;
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: none;
        }
        .btn-outline {
            background: transparent;
            color: var(--green-600);
            font-weight: 600;
            padding: 12px 28px;
            border-radius: 14px;
            border: 1.5px solid var(--green-400);
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-outline:hover {
            background: var(--green-50);
            transform: translateY(-2px);
            border-color: var(--green-500);
        }

        /* ─── Responsive ─── */
        @media (max-width: 1024px) {
            .main-content { padding: 20px 24px 80px; }
            .hero-title { font-size: 28px; }
        }
        @media (max-width: 768px) {
            .sidebar { width: 280px; padding: 16px; }
            .main-content { margin-left: 0; padding: 16px 16px 100px; }
            .hamburger { display: block; }
            .hero-section { padding: 28px 20px; }
            .hero-title { font-size: 24px; }
            .hero-sub { font-size: 14px; }
            .mood-section { padding: 16px 18px; }
            .mood-options { grid-template-columns: 1fr; }
            .mood-btn { padding: 12px 14px; font-size: 14px; }
            .quote-card { padding: 20px; }
            .quote-card p { font-size: 14px; padding-left: 20px; }
            .grid-cols-3 { grid-template-columns: 1fr; }
            .grid-cols-2 { grid-template-columns: 1fr; }
            .product-card { padding: 20px; }
            .stat-number { font-size: 20px; }
            .stat-card { padding: 16px; }
            .grid-cols-4 { grid-template-columns: repeat(2, 1fr); }
            .table-container table { min-width: 500px; }
        }
        @media (max-width: 480px) {
            .hero-title { font-size: 20px; }
            .hero-section { padding: 20px 16px; }
            .grid-cols-4 { grid-template-columns: 1fr 1fr; gap: 10px; }
            .stat-number { font-size: 20px; }
        }
        @media (min-width: 769px) {
            .sidebar-overlay { display: none !important; }
        }

        /* ─── Tab Content ─── */
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        .text-green-soft { color: var(--green-500); }
        .bg-green-soft { background: var(--green-50); }
        .border-green-soft { border-color: var(--green-200); }
        .seeker-live-actions { display: flex; gap: 12px; flex-shrink: 0; }
        #tab-home .seeker-live-actions a { white-space: nowrap; justify-content: center; }
        @media (max-width: 639px) {
            .seeker-live-actions { display: grid; grid-template-columns: 1fr; gap: 10px; width: 100%; }
        }
    </style>
    @vite(['resources/css/app.css'])
    @include('partials.ui-assets')
</head>
<body class="compass-compact">

    @include('partials.sidebar', [
        'active' => ['seeker.dashboard'],
        'role'   => 'Help Seeker',
        'dashboardTabs' => true,
    ])

    <!-- ══════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                 -->
    <!-- ══════════════════════════════════════════════ -->

    <main class="main-content">

        <!-- Top Bar -->
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-4">
                <button class="hamburger" id="hamburgerBtn" aria-label="Open navigation" aria-controls="sidebar">
                    <x-ui-icon name="menu"  />
                </button>
                <div>
                    <h1 class="text-xl md:text-2xl font-bold text-gray-800" id="pageTitle">Home</h1>
                    <p class="text-sm text-gray-500 hidden sm:block" id="pageSubtitle">
                        Welcome back, <span class="font-semibold text-[#04A052]">{{ optional(auth()->user())->name ?? optional(auth()->user())->email }}</span>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div data-notification-slot></div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════ -->
        <!-- TAB: HOME                                     -->
        <!-- ══════════════════════════════════════════════ -->

        <div id="tab-home" class="tab-content active">

{{-- Urgent first: a live or pending session comes before the welcome hero. --}}
            <!-- ═══════ ACTIVE SESSION / PENDING REQUEST ═══════ -->
            @if($activeSession)
                <div class="mb-6 p-5 rounded-2xl bg-white border border-[#04A052] shadow-sm flex flex-col sm:flex-row items-start sm:items-center gap-4" style="border-left: 6px solid #04A052;">

                    <div class="flex-1 min-w-0">
                        <h3 class="font-bold text-gray-800">Your session is active</h3>
                        <p class="text-sm text-gray-500">
                            Session {{ $activeSession->reference_number }} · {{ $activeSession->mode_label }} · Started {{ $activeSession->start_time?->diffForHumans() }}
                        </p>
                    </div>
                    @php $activeIsVoice = $activeSession->session_type === 'voice'; @endphp
                    <div class="seeker-live-actions">
                        <a href="{{ route($activeIsVoice ? 'session.voice' : 'session.chat') }}" class="btn-primary" style="text-decoration:none;">
                            <x-ui-icon :name="$activeIsVoice ? 'phone' : 'message'" class="mr-2" /> {{ $activeIsVoice ? 'Return to call' : 'Go to Chat' }}
                        </a>
                        <a href="{{ route('session.evaluation') }}" class="btn-outline" style="text-decoration:none;">End &amp; Evaluate</a>
                    </div>
                </div>
            @elseif($pendingSession)
                <div class="mb-6 p-5 rounded-2xl bg-white border border-gray-200 shadow-sm flex flex-col sm:flex-row items-start sm:items-center gap-4" style="border-left: 6px solid #F59E0B;">

                    <div class="flex-1 min-w-0">
                        <h3 class="font-bold text-gray-800">
                            {{ $pendingSession->isHelperAssigned() ? 'Waiting for a helper to accept' : 'Your request is in progress' }}
                        </h3>
                        <p class="text-sm text-gray-500">
                            {{ $pendingSession->reference_number }} · {{ $pendingSession->status_label }} ·
                            {{ $pendingSession->created_at?->diffForHumans() }}
                            @if($pendingSession->session_status === \App\Models\Session::STATUS_SCREENING_COMPLETED)
                                · <span class="text-green-600 font-medium">Continue where you left off</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex gap-3 flex-shrink-0">
                        <a href="{{ $pendingSession->session_status === \App\Models\Session::STATUS_SCREENING_COMPLETED ? route('request.preferences') : route('request.matching') }}" class="btn-primary" style="text-decoration:none;">
                            <x-ui-icon name="arrow-right" class="mr-2" /> Continue
                        </a>
                    </div>
                </div>
            @endif

            <!-- Hero -->
            <div class="hero-section mb-6">
                <div class="hero-content">
                    <div class="flex flex-col md:flex-row md:items-start md:justify-between">
                        <div>
                            <div class="inline-flex items-center gap-2 text-sm font-medium text-[#04A052] bg-white/60 px-4 py-1.5 rounded-full backdrop-blur-sm mb-4">
                                <span class="w-2 h-2 rounded-full bg-[#04A052] animate-pulse"></span>
                                Welcome to COMPASS
                            </div>
                            <h1 class="hero-title">
                                A calm place to <span class="highlight">talk</span>,<br>
                                a space to <span class="highlight">listen</span>.
                            </h1>
                            <p class="hero-sub mt-3">
                                Your safe space for emotional support. Connect with trained peer helpers
                                through confidential chat and voice sessions.
                            </p>
                            <div class="flex flex-wrap gap-3 mt-5">
                                <a href="{{ route('request.screening') }}" class="btn-primary">
                                    <x-ui-icon name="message" class="mr-2" /> Talk to Someone
                                </a>
                                <a href="{{ route('selfhelp') }}" class="btn-outline">
                                    <x-ui-icon name="heart" class="mr-2" /> Self-Help
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <x-emergency-callout />
            <!-- MOOD CHECK-IN -->
            <div class="mood-section mb-6">
                <span class="mood-heading" id="moodHeading">Daily check-in</span>
                <h3 class="font-semibold text-gray-800 text-lg">How are you feeling today?</h3>
                <p class="mood-legend">
                    Take a moment to notice where you are. Nothing is saved unless you choose to
                    keep it in your private Mood Journal.
                </p>

                <div class="mood-options" id="moodContainer" role="group" aria-labelledby="moodHeading">
                    <button type="button" class="mood-btn" data-mood="great" aria-pressed="false">
                        Very Good
                        <span class="mood-caption">Steady and positive</span>
                    </button>
                    <button type="button" class="mood-btn" data-mood="good" aria-pressed="false">
                        Good
                        <span class="mood-caption">Mostly okay</span>
                    </button>
                    <button type="button" class="mood-btn" data-mood="okay" aria-pressed="false">
                        Okay
                        <span class="mood-caption">Neutral, in between</span>
                    </button>
                    <button type="button" class="mood-btn" data-mood="not-great" aria-pressed="false">
                        Low
                        <span class="mood-caption">Not my best today</span>
                    </button>
                    <button type="button" class="mood-btn" data-mood="struggling" aria-pressed="false">
                        Very Low
                        <span class="mood-caption">Having a hard time</span>
                    </button>
                </div>

                <div id="moodResponse" class="mood-response hidden" role="status" aria-live="polite">
                    <span class="mood-response-label">Thank you for checking in</span>
                    <span id="moodMessage">You are not alone. We are here to listen.</span>
                    <div class="mood-save" id="moodSave" data-url="{{ route('seeker.journal.check-in') }}">
                        <div class="mood-feelings" id="moodFeelings" hidden>
                            <span class="mood-save-question">Which fits best? Choosing one saves it to your Mood Journal.</span>
                            <div class="mood-save-row">
                                @foreach(['anxious' => 'Anxious', 'sad' => 'Sad', 'angry' => 'Angry', 'tired' => 'Tired'] as $feeling => $label)
                                    <button type="button" class="mood-save-chip" data-feeling="{{ $feeling }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <button type="button" class="mood-save-button" id="moodSaveButton" hidden>Save to my Mood Journal</button>
                        <p class="mood-saved" id="moodSaved" hidden>Saved to your Mood Journal. <a href="{{ route('seeker.journal', ['entry' => 'new']) }}">Write about it</a></p>
                        <p class="mood-help" id="moodHelp" hidden>If you would like to talk, <a href="{{ route('request.screening') }}">request a helper</a>.</p>
                    </div>
                </div>
            </div>

            <!-- ═══════ QUOTE ═══════ -->
            <div class="quote-card mb-6">
                <span class="quote-mark">"</span>
                <p>
                    No one should have to face their struggles alone.
                    <span class="attribution">— Join the others who have faced similar challenges, and let them know you're here for them.</span>
                </p>
            </div>

            <!-- ═══════ QUICK LINKS ═══════ -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <a href="{{ route('selfhelp') }}" class="glass-card seeker-quick-link p-5 flex items-center gap-4 cursor-pointer hover:border-[#04A052] transition-all" style="text-decoration: none;">
                    <span class="seeker-quick-icon"><x-ui-icon name="book-open" :size="20" /></span>
                    <div class="flex-1 min-w-0">
                        <h4 class="font-semibold text-gray-800">Resources</h4>
                        <p class="text-xs text-gray-500">Articles &amp; guides</p>
                    </div>
                    <x-ui-icon name="arrow-right" :size="18" class="seeker-quick-arrow" />
                </a>
                <a href="{{ route('selfhelp') }}" class="glass-card seeker-quick-link p-5 flex items-center gap-4 cursor-pointer hover:border-[#04A052] transition-all" style="text-decoration: none;">
                    <span class="seeker-quick-icon"><x-ui-icon name="spa" :size="20" /></span>
                    <div class="flex-1 min-w-0">
                        <h4 class="font-semibold text-gray-800">Meditation</h4>
                        <p class="text-xs text-gray-500">Guided sessions</p>
                    </div>
                    <x-ui-icon name="arrow-right" :size="18" class="seeker-quick-arrow" />
                </a>
                <a href="{{ route('emergency') }}" class="glass-card seeker-quick-link seeker-quick-link--crisis p-5 flex items-center gap-4 cursor-pointer hover:border-[#04A052] transition-all" style="text-decoration: none;">
                    <span class="seeker-quick-icon"><x-ui-icon name="life-ring" :size="20" /></span>
                    <div class="flex-1 min-w-0">
                        <h4 class="font-semibold text-gray-800">Crisis Support</h4>
                        <p class="text-xs text-gray-500">Immediate help</p>
                    </div>
                    <x-ui-icon name="arrow-right" :size="18" class="seeker-quick-arrow" />
                </a>
            </div>

            <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

                You are worthy of support. Every step counts.
            </div>
        </div>

        <!-- ══════════════════════════════════════════════ -->
        <!-- TAB: DASHBOARD (Stats, Sessions, Resources)  -->
        <!-- ══════════════════════════════════════════════ -->

        <div id="tab-dashboard" class="tab-content">

            {{-- The period picker sits above the cards and lists it controls. --}}
            <x-analytics-period :action="route('seeker.dashboard')" :dates="$analyticsDates" />
            <x-performance-cards :cards="$seekerIndicators" />
            @php $seekerTasks = collect($seekerIndicators)->filter(fn ($c) => !empty($c['task']) && ($c['raw'] ?? 0) > 0); @endphp
            @if($seekerTasks->isNotEmpty())
            <nav class="seeker-tasks" aria-label="Things to do">
                @foreach($seekerTasks as $task)<a href="{{ $task['link'] }}"><strong>{{ $task['value'] }}</strong> {{ $task['label'] }}</a>@endforeach
            </nav>
            <style>.seeker-tasks{display:flex;flex-wrap:wrap;gap:8px;margin:-8px 0 20px}.seeker-tasks a{display:inline-flex;gap:6px;align-items:center;padding:6px 12px;border:1px solid #bbf7d0;border-radius:999px;background:#f0fdf4;color:#14532d;font-size:14px;text-decoration:none}.seeker-tasks a:hover{border-color:#04a052}.seeker-tasks a:focus-visible{outline:2px solid #087341;outline-offset:2px}</style>
            @endif

            <!-- Recent Sessions -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4 md:p-6 mb-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-bold text-gray-800">Recent Sessions</h2>
                    <a href="{{ route('session.history', $analyticsDates) }}" class="text-sm text-[#04A052] hover:underline">View All</a>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Session</th>
                                <th>Helper</th>
                                <th class="hidden sm:table-cell">Mode</th>
                                <th class="hidden sm:table-cell">Duration</th>
                                <th>Rating</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentSessions as $session)
                                <tr>
                                    <td class="font-medium">{{ $session->reference_number }}</td>
                                    <td>{{ $session->helper?->public_alias ?? '—' }}</td>
                                    <td class="hidden sm:table-cell">{{ $session->mode_label }}</td>
                                    <td class="hidden sm:table-cell">{{ $session->start_time ? $session->start_time->diff($session->end_time ?? now())->format('%Hh %Im') : '—' }}</td>
                                    <td>
                                        @if($session->evaluation)
                                            @php $seekerRating = \App\Services\AdviserAnalytics::rating($session->evaluation->overall_score); @endphp
                                            @if($seekerRating !== null)<span>{{ number_format($seekerRating, 1) }} / 5</span>@else<span class="text-gray-400">—</span>@endif
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td><span class="status-badge {{ $session->isCompleted() ? 'completed' : ($session->isActive() ? 'active' : 'pending') }}">{{ $session->status_label }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-gray-400 py-6">No sessions yet. Start your first session to see it here.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recommended Resources -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-bold text-gray-800">Recommended for You</h2>
                    <span class="text-xs text-gray-400">Handpicked by your helper</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="resource-card">
                        <div class="info">
                            <h4>Grounding Techniques for Anxiety</h4>
                            <p>Anxiety · 8 min</p>
                        </div>
                    </div>
                    <div class="resource-card">
                        <div class="info">
                            <h4>Guided Breathing - 4-7-8</h4>
                            <p>Meditation · 8 min</p>
                        </div>
                    </div>
                    <div class="resource-card">
                        <div class="info">
                            <h4>Understanding Academic Burnout</h4>
                            <p>Stress · 12 min</p>
                        </div>
                    </div>
                    <div class="resource-card">
                        <div class="info">
                            <h4>Sleep Hygiene Checklist</h4>
                            <p>Mental Health · 5 min</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        </main>

    <!-- ══════════════════════════════════════════════ -->
    <!-- JAVASCRIPT (Mood check-in)                   -->
    <!-- ══════════════════════════════════════════════ -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            // Mood check-in. Nothing is sent unless the Seeker saves it to their private Mood Journal;
            // the check-in is never used to classify the visitor.
            const moodBtns = document.querySelectorAll('.mood-btn');
            const moodResponse = document.getElementById('moodResponse');
            const moodMessage = document.getElementById('moodMessage');

            const moodMessages = {
                'great': "We are glad you are feeling well today. Keep holding on to whatever is helping.",
                'good': "Good to hear. Remember we are here whenever you need us.",
                'okay': "Feeling okay is a perfectly valid place to be. We are here if you want to talk.",
                'not-great': "Thank you for being honest about how you feel. You are not alone here.",
                'struggling': "It sounds like today has been hard. You matter, and support is available."
            };

            if (moodBtns.length && moodResponse && moodMessage) {
                moodBtns.forEach(btn => {
                    btn.addEventListener('click', function() {
                        moodBtns.forEach(b => {
                            b.classList.remove('active');
                            b.setAttribute('aria-pressed', 'false');
                        });
                        this.classList.add('active');
                        this.setAttribute('aria-pressed', 'true');

                        const mood = this.dataset.mood;
                        moodMessage.textContent = moodMessages[mood]
                            || "You are not alone. We are here to listen.";
                        moodResponse.classList.remove('hidden');
                        showSave(mood);
                    });
                });
            }

            // Save the check-in to the Mood Journal: one tap for Very good, Good and Okay; Low and
            // Very low first ask which feeling fits best.
            const save = document.getElementById('moodSave');
            const feelings = document.getElementById('moodFeelings');
            const saveButton = document.getElementById('moodSaveButton');
            const saved = document.getElementById('moodSaved');
            const help = document.getElementById('moodHelp');
            let level = null;
            function showSave(mood) {
                level = mood;
                const low = mood === 'not-great' || mood === 'struggling';
                feelings.hidden = !low;
                saveButton.hidden = low;
                saved.hidden = true;
                help.hidden = mood !== 'struggling';
            }
            async function saveCheckIn(feeling) {
                if (!save || !level) return;
                const buttons = save.querySelectorAll('button');
                buttons.forEach(b => { b.disabled = true; });
                try {
                    const response = await fetch(save.dataset.url, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify({ level, feeling: feeling || null }),
                    });
                    if (!response.ok) throw new Error(String(response.status));
                    feelings.hidden = true; saveButton.hidden = true; saved.hidden = false;
                } catch {
                    saveButton.hidden = false;
                    saveButton.textContent = 'Could not save. Try again';
                } finally {
                    buttons.forEach(b => { b.disabled = false; });
                }
            }
            saveButton?.addEventListener('click', () => saveCheckIn(null));
            feelings?.querySelectorAll('[data-feeling]').forEach(b => b.addEventListener('click', () => saveCheckIn(b.dataset.feeling)));

        });
    </script>

    @include('partials.completion-notice')
    <x-no-helpers-popup />
    @include('layouts.partials.pwa-banner')

</body>
</html>
