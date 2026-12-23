{{-- Variables provided by SidebarComposer: $evalBadge, $screeningBadge, $referralBadge, $notifBadge, $emergencyCount,
     $totalHelpers, $availableHelpers, $pendingReviews, $avatarText, $displayName --}}

@include('layouts.partials.sidebar-critical')

<aside class="sidebar" id="sidebar" data-adviser-user-id="{{ auth()->id() }}">
    <div class="sidebar-header">

<a href="{{ route('adviser.dashboard') }}" class="sidebar-brand">
            <x-brand-mark />
        </a>
        <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Collapse sidebar" title="Collapse / expand sidebar">
            <x-ui-icon name="chevron-left" class="sidebar-chevron" id="toggleIcon" />
        </button>
        {{-- theme toggle moved to Settings → Appearance --}}
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Evaluation</div>
        <a href="{{ route('adviser.dashboard') }}" class="nav-item {{ request()->routeIs('adviser.dashboard') ? 'active' : '' }}" title="Dashboard">
            <x-ui-icon name="dashboard"  /><span class="nav-text">Dashboard</span>
        </a>
        <a href="{{ route('adviser.screenings') }}" data-adviser-badge="pendingReviewsBadge" class="nav-item {{ request()->routeIs('adviser.screenings*') ? 'active' : '' }}" title="Screening Reviews">
            <x-ui-icon name="clipboard"  /><span class="nav-text">Screening Reviews</span>
            @if($screeningBadge > 0)
                <span class="nav-badge" id="pendingReviewsBadge">{{ $screeningBadge }}</span>
            @endif
        </a>
        <a href="{{ route('adviser.evaluations') }}" class="nav-item {{ request()->routeIs('adviser.evaluations*', 'adviser.evaluate*') ? 'active' : '' }}" title="Pending Evaluations">
            <x-ui-icon name="clipboard"  /><span class="nav-text">Pending Evaluations</span>
            @if($evalBadge > 0)
                <span class="nav-badge" id="evalBadge">{{ $evalBadge }}</span>
            @endif
        </a>
        <a href="{{ route('adviser.helpers') }}" class="nav-item {{ request()->routeIs('adviser.helpers*', 'adviser.helper*') ? 'active' : '' }}" title="Manage Helpers">
            <x-ui-icon name="users"  /><span class="nav-text">Manage Helpers</span>
        </a>
        <a href="{{ route('adviser.schedule') }}" class="nav-item {{ request()->routeIs('adviser.schedule*') ? 'active' : '' }}" title="Helper Schedules">
            <x-ui-icon name="clock"  /><span class="nav-text">Helper Schedules</span>
        </a>
        <a href="{{ route('adviser.attendance') }}" class="nav-item {{ request()->routeIs('adviser.attendance') ? 'active' : '' }}" title="Helper Attendance">
            <x-ui-icon name="calendar-days"  /><span class="nav-text">Helper Attendance</span>
        </a>
        <a href="{{ route('adviser.helper-progress') }}" class="nav-item {{ request()->routeIs('adviser.helper-progress') ? 'active' : '' }}" title="Helper Progress">
            <x-ui-icon name="chart-line"  /><span class="nav-text">Helper Progress</span>
        </a>
        <a href="{{ route('adviser.moderators') }}" class="nav-item {{ request()->routeIs('adviser.moderators*') ? 'active' : '' }}" title="Manage Moderators">
            <x-ui-icon name="shield"  /><span class="nav-text">Manage Moderators</span>
        </a>
        <a href="{{ route('adviser.professionals') }}" class="nav-item {{ request()->routeIs('adviser.professionals*') ? 'active' : '' }}" title="Professionals">
            <x-ui-icon name="id-badge"  /><span class="nav-text">Professionals</span>
        </a>
        @php($liveCount = auth()->user()?->adviser ? \App\Models\Session::where('session_status', 'active')->where('session_type', 'chat')->where('is_test_record', false)->whereHas('helper', fn ($q) => $q->where('adviser_id', auth()->user()->adviser->id))->count() : 0)
        <a href="{{ route('adviser.live.index') }}" class="nav-item {{ request()->routeIs('adviser.live.*') ? 'active' : '' }}" title="Live Peer Support">
            <x-ui-icon name="eye"  /><span class="nav-text">Live Peer Support</span>@if($liveCount)<span class="nav-badge">{{ $liveCount }}</span>@endif
        </a>
        <a href="{{ route('adviser.referrals') }}" class="nav-item {{ request()->routeIs('adviser.referrals*', 'adviser.referral*') ? 'active' : '' }}" title="Referral Queue">
            <x-ui-icon name="arrow-right"  /><span class="nav-text">Referral Queue</span>
            @if($referralBadge > 0)
                <span class="nav-badge" id="referralBadge">{{ $referralBadge }}</span>
            @endif
        </a>
        <a href="{{ route('adviser.emergencies') }}" class="nav-item {{ request()->routeIs('adviser.emergencies*') ? 'active' : '' }}" title="Emergencies">
            <x-ui-icon name="warning"  /><span class="nav-text">Emergencies</span>
            <span class="nav-badge danger" id="emergencyBadge" @if(!$emergencyCount) hidden style="display:none" @endif>{{ $emergencyCount }}</span>
        </a>

        <a href="{{ route('adviser.announcements') }}" class="nav-item {{ request()->routeIs('adviser.announcements*') ? 'active' : '' }}" title="Announcements">
            <x-ui-icon name="megaphone"  /><span class="nav-text">Announcements</span>
        </a>

        <div class="nav-section">Records</div>
        <a href="{{ route('performance.analytics') }}" class="nav-item {{ request()->routeIs('performance.analytics') ? 'active' : '' }}" title="Performance Analytics">
            <x-ui-icon name="chart-line"  /><span class="nav-text">Performance Analytics</span>
        </a>
        <a href="{{ route('adviser.reports') }}" class="nav-item {{ request()->routeIs('adviser.reports*') ? 'active' : '' }}" title="Reports">
            <x-ui-icon name="bar-chart"  /><span class="nav-text">Reports</span>
        </a>
        <a href="{{ route('adviser.calendar') }}" class="nav-item {{ request()->routeIs('adviser.calendar*') ? 'active' : '' }}" title="Calendar">
            <x-ui-icon name="calendar"  /><span class="nav-text">Calendar</span>
        </a>
        <a href="{{ route('adviser.transcripts') }}" class="nav-item {{ request()->routeIs('adviser.transcripts*', 'adviser.transcript*') ? 'active' : '' }}" title="Transcripts">
            <x-ui-icon name="file-text"  /><span class="nav-text">Transcripts</span>
        </a>
        <a href="{{ route('adviser.resources') }}" class="nav-item {{ request()->routeIs('adviser.resources*') ? 'active' : '' }}" title="Resources">
            <x-ui-icon name="book-open"  /><span class="nav-text">Resources</span>
        </a>
<a href="{{ route('concerns.manage') }}" class="nav-item {{ request()->routeIs('concerns.*') ? 'active' : '' }}" title="Areas of Concern"><x-ui-icon name="list"  /><span class="nav-text">Areas of Concern</span></a>

        <div class="nav-section">Account</div>
        <a href="{{ route('adviser.notifications') }}" data-adviser-badge="notifBadge" class="nav-item {{ request()->routeIs('adviser.notifications*') ? 'active' : '' }}" title="Notifications">
            <x-ui-icon name="bell"  /><span class="nav-text">Notifications</span>
            @if($notifBadge > 0)
                <span class="nav-badge" id="notifBadge">{{ $notifBadge }}</span>
            @endif
        </a>
        <a href="{{ route('adviser.settings') }}" class="nav-item {{ request()->routeIs('adviser.settings*') ? 'active' : '' }}" title="Settings">
            <x-ui-icon name="settings"  /><span class="nav-text">Settings</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="user-avatar">{{ $avatarText }}</div>
            <div class="user-info">
                <div class="user-name">{{ $displayName }}</div>
                <div class="user-role">Adviser</div>
            </div>
        </div>
        <div class="user-stats">
            <div class="stat">
                <span class="value" id="totalHelpers">{{ $totalHelpers }}</span>
                <span class="label">Helpers</span>
            </div>
            <div class="stat">
                <span class="value" id="availableHelpers" title="Your Helpers who can take a session now">{{ $availableHelpers }}</span>
                <span class="label">Available</span>
            </div>
            <div class="stat">
                <span class="value" id="pendingReviews" title="Pending evaluations">{{ $pendingReviews }}</span>
                <span class="label">Pending</span>
            </div>
        </div>
        <button type="button" class="sidebar-install-btn" data-pwa-install hidden>Install app</button>
        <form method="POST" action="{{ route('logout') }}"
              data-confirm="Log out?"
              data-confirm-message="You will be signed out of your COMPASS account."
              data-confirm-text="Log out"
              data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
            @csrf
            <button type="submit" class="logout-btn" title="Log out">
                <x-ui-icon name="logout"  /><span class="logout-text">Log out</span>
            </button>
        </form>
    </div>
</aside>

@once
    @include('partials.emergency-notice')
    @vite('resources/js/adviser-notifications.js')
@endonce
