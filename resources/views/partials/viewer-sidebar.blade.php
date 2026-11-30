{{--
    The signed-in person's own sidebar on shared pages (self-help is shared by Seekers and staff).
    Staff keep their role's navigation instead of being shown the Seeker sidebar; Seekers get the
    Seeker sidebar with the options passed in $seekerSidebar.
--}}
@php($viewerRole = auth()->user()?->role)
@if(in_array($viewerRole, ['helper', 'adviser', 'moderator', 'professional'], true))
    @include('layouts.partials.'.$viewerRole.'-sidebar')
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
@else
    @include('partials.sidebar', $seekerSidebar ?? ['active' => ['selfhelp*'], 'role' => 'Help Seeker'])
@endif
