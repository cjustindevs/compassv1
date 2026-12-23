{{-- Common screen primitives. Keep after page CSS; print/email use their own assets. --}}
@once
    @if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
        <meta name="compass-broadcast" content="{{ json_encode(app(\App\Services\VoiceConfiguration::class)->publicSocket()) }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <meta name="compass-icon-sprite" content="{{ asset('images/compass-icons.svg') }}?v={{ filemtime(public_path('images/compass-icons.svg')) }}">
    <meta name="compass-display-preferences" content="{{ json_encode(['font_size' => auth()->user()?->font_size ?? 'medium', 'high_contrast' => (bool) auth()->user()?->high_contrast, 'reduced_motion' => (bool) auth()->user()?->reduced_motion]) }}">
    <link rel="stylesheet" href="{{ asset('css/compass-ui.css') }}?v={{ filemtime(public_path('css/compass-ui.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/compass-components.css') }}?v={{ filemtime(public_path('css/compass-components.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/workflow-dialogs.css') }}?v={{ filemtime(public_path('css/workflow-dialogs.css')) }}">
    <script src="{{ asset('js/compass-sounds.js') }}?v={{ filemtime(public_path('js/compass-sounds.js')) }}" defer></script>
    <script src="{{ asset('js/workflow-dialogs.js') }}?v={{ filemtime(public_path('js/workflow-dialogs.js')) }}" defer></script>
    <script src="{{ asset('js/compass-ui.js') }}?v={{ filemtime(public_path('js/compass-ui.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/interface-refinement.css') }}?v={{ filemtime(public_path('css/interface-refinement.css')) }}">
    <script src="{{ asset('js/focused-actions.js') }}?v={{ filemtime(public_path('js/focused-actions.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/compass-layout.css') }}?v={{ filemtime(public_path('css/compass-layout.css')) }}">
    <script src="{{ asset('js/mobile-tables.js') }}?v={{ filemtime(public_path('js/mobile-tables.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/accessibility-contrast.css') }}?v={{ filemtime(public_path('css/accessibility-contrast.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/compass-modals.css') }}?v={{ filemtime(public_path('css/compass-modals.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/compass-system.css') }}?v={{ filemtime(public_path('css/compass-system.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/compass-sidebar.css') }}?v={{ filemtime(public_path('css/compass-sidebar.css')) }}">
    {{-- Panel, Dec 23: larger text and buttons that look clickable. After the other screen styles. --}}
    <link rel="stylesheet" href="{{ asset('css/readability.css') }}?v={{ filemtime(public_path('css/readability.css')) }}">
    <script src="{{ asset('js/sidebar-rail.js') }}?v={{ filemtime(public_path('js/sidebar-rail.js')) }}" defer></script>
    @auth
        @unless(($embeddedScreen ?? false) || request()->routeIs('home', 'login', 'register', 'seeker.register', 'seeker.consent', 'password.*', 'verification.*'))
        <meta name="compass-notices" content="{{ json_encode(['user'=>auth()->id(),'feed'=>route('notifications.feed'),'center'=>route('notifications')]) }}">
        <script>window.CompassNoticesEnabled = true;</script>
        <link rel="stylesheet" href="{{ asset('css/live-notifications.css') }}?v={{ filemtime(public_path('css/live-notifications.css')) }}">
        <script src="{{ asset('js/notification-presentation.js') }}?v={{ filemtime(public_path('js/notification-presentation.js')) }}" defer></script>
        <script src="{{ asset('js/important-notice.js') }}?v={{ filemtime(public_path('js/important-notice.js')) }}" defer></script>
        <script src="{{ asset('js/live-notifications.js') }}?v={{ filemtime(public_path('js/live-notifications.js')) }}" defer></script>
        {{-- Top-right notification bell (Admin pages render it in their header). --}}
        @php
            $bellRole = auth()->user()->role;
            $bellMeta = [
                'url' => match ($bellRole) { 'helper' => route('helper.notifications'), 'adviser' => route('adviser.notifications'), 'moderator' => route('moderator.notifications'), default => route('notifications') },
                'countUrl' => route('notifications.unread-count'),
                // Every role previews recent notifications in a dropdown instead of leaving the page (QA Dec 12);
                // "View all notifications" in the dropdown opens the full page.
                'dropdown' => true,
                'recentUrl' => route('notifications.recent'),
                'count' => \App\Models\Notification::where('user_account_id', auth()->id())->unread()->count(),
            ];
        @endphp
        <meta name="compass-bell" content="{{ json_encode($bellMeta) }}">
        <script src="{{ asset('js/notification-bell.js') }}?v={{ filemtime(public_path('js/notification-bell.js')) }}" defer></script>
        @php
            // While a Helper or Seeker has a session in progress, every COMPASS page tells the server they are
            // still here, so opening notes or the dashboard is not mistaken for a lost connection.
            $presenceUser = auth()->user();
            $presenceOwner = match ($presenceUser->role) { 'helper' => ['helper_id', $presenceUser->helper?->id], 'seeker' => ['seeker_id', $presenceUser->helpSeeker?->id], default => [null, null] };
            $presenceActive = $presenceOwner[1] && \App\Models\Session::where($presenceOwner[0], $presenceOwner[1])
                ->where('session_status', \App\Models\Session::STATUS_ACTIVE)->whereNotNull('helper_accepted_at')->exists();
        @endphp
        @if($presenceActive)
        <script>
        (()=>{const ping=()=>{if(document.getElementById('connectionNotice'))return; // the session page sends its own
        fetch(@json(route('presence')),{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':@json(csrf_token()),'Accept':'application/json'}}).catch(()=>{});};
        document.addEventListener('DOMContentLoaded',ping);setInterval(ping,30000);
        document.addEventListener('visibilitychange',()=>{if(!document.hidden)ping();});})();
        </script>
        @endif
        @endunless
    @endauth
    {{-- Last, so printing and Save as PDF show only the page's content (see the file's notes). --}}
    <link rel="stylesheet" media="print" href="{{ asset('css/compass-print.css') }}?v={{ filemtime(public_path('css/compass-print.css')) }}">
@endonce
