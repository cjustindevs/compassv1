{{--
    COMPASS Brand Mark — the logo + wordmark content used in every role sidebar.

    Renders the real COMPASS logo assets (light/dark aware) plus a small role
    subtitle. Intended to be placed INSIDE the shared .sidebar-brand link.

    Usage:
        <a href="{{ route('moderator.dashboard') }}" class="sidebar-brand">
            <x-brand-mark subtitle="Moderator" />
        </a>
--}}
@props([
    'subtitle' => '',
])

<img src="{{ asset('images/compass/logo-icon.png') }}?v=2" alt="COMPASS" class="brand-logo-icon" loading="eager">
{{-- Same lockup as the landing page: P-DAF seal | COMPASS wordmark + partnership line. --}}
<picture class="brand-seal">
    <source srcset="{{ asset('images/pdaf/pdaf-seal-160.webp') }}" type="image/webp">
    <img src="{{ asset('images/pdaf/pdaf-seal-160.png') }}" alt="Project Dial-A-Friend" width="38" height="38" loading="eager">
</picture>
<span class="brand-divider" aria-hidden="true"></span>
<span class="brand-block">
    <img src="{{ asset('images/compass/logo-light.png') }}" alt="COMPASS" class="brand-wordmark brand-logo--light" loading="eager">
    <img src="{{ asset('images/compass/logo-dark.png') }}" alt="COMPASS" class="brand-wordmark brand-logo--dark" loading="eager">
    <small class="brand-partner">Partnership with <span class="brand-partner-name">Project Dial-a-Friend</span></small>
    @if($subtitle)
        <span class="brand-sub">{{ $subtitle }}</span>
    @endif
</span>
