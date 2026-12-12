{{-- Variables provided by SidebarComposer: $pending, $active, $completed,
     $notifBadge, $displayName, $avatarText, $isAvailable --}}

@include('layouts.partials.sidebar-critical')

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <a href="{{ route('professional.dashboard') }}" class="sidebar-brand">
            <x-brand-mark />
        </a>
        <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Collapse sidebar" title="Collapse / expand sidebar">
            <x-ui-icon name="chevron-left" class="sidebar-chevron" id="toggleIcon" />
        </button>
        {{-- theme toggle moved to Settings → Appearance --}}
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Work</div>
        <a href="{{ route('professional.dashboard') }}" class="nav-item {{ request()->routeIs('professional.dashboard') ? 'active' : '' }}">
            <x-ui-icon name="dashboard"  /><span class="nav-text">Dashboard</span>
        </a>
        <a href="{{ route('professional.referrals') }}" class="nav-item {{ request()->routeIs('professional.referrals*', 'professional.referral*') ? 'active' : '' }}">
            <x-ui-icon name="clipboard"  /><span class="nav-text">Referrals</span>
            @if($pending > 0)
                <span class="nav-badge warning" id="pendingBadge">{{ $pending }}</span>
            @endif
        </a>
        <a href="{{ route('professional.cases') }}" class="nav-item {{ request()->routeIs('professional.cases*') ? 'active' : '' }}">
            <x-ui-icon name="folder"  /><span class="nav-text">Cases</span>
            @if($active > 0)
                <span class="nav-badge" id="activeBadge">{{ $active }}</span>
            @endif
        </a>
        <a href="{{ route('professional.reports') }}" class="nav-item {{ request()->routeIs('professional.reports*') ? 'active' : '' }}">
            <x-ui-icon name="bar-chart"  /><span class="nav-text">Reports</span>
        </a>

        <div class="nav-section">Account</div>
        <a href="{{ route('notifications') }}" class="nav-item {{ request()->routeIs('notifications') ? 'active' : '' }}">
            <x-ui-icon name="bell"  /><span class="nav-text">Notifications</span>
            <span class="nav-badge" id="notifBadge" @if(($notifBadge ?? 0) < 1) style="display:none" @endif>{{ $notifBadge ?? 0 }}</span>
        </a>
        <a href="{{ route('professional.settings') }}" class="nav-item {{ request()->routeIs('professional.settings*') ? 'active' : '' }}">
            <x-ui-icon name="settings"  /><span class="nav-text">Settings</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        {{-- The user block opens the Profile (it left the menu to keep the sidebar short). --}}
        <a href="{{ route('professional.profile') }}" class="sidebar-user {{ request()->routeIs('professional.profile*') ? 'active' : '' }}" title="View profile">
            <div class="user-avatar">{{ $avatarText }}</div>
            <div class="user-info">
                <div class="user-name">{{ $displayName }}</div>
                <div class="user-role">Professional</div>
                <div class="availability-dot">
                    <span class="dot {{ $isAvailable ? 'online' : 'offline' }}"></span>
                    {{ $isAvailable ? 'Available' : 'Unavailable' }}
                </div>
            </div>
        </a>
        <div class="user-stats">
            <div class="stat">
                <span class="value" id="sidePending">{{ $pending }}</span>
                <span class="label">Pending</span>
            </div>
            <div class="stat">
                <span class="value" id="sideActive">{{ $active }}</span>
                <span class="label">Active</span>
            </div>
            <div class="stat">
                <span class="value" id="sideCompleted">{{ $completed }}</span>
                <span class="label">Completed</span>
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

@include('components.confirmation-modal')
@include('partials.emergency-notice')
