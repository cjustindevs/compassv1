{{--
    Discourages screenshots, printing and copying of the region around this tag
    (its parent element, or the element named by $region). Staff pages are
    watermarked and attempts are logged; the Seeker's own chat only blurs and
    blocks copying. Usage:
    @include('partials.sensitive-guard', ['page' => 'Session notes', 'target' => $session])
--}}
@php
    $guardUser = auth()->user();
    $guardLog = ($log ?? true) && $guardUser;
    $guardWatermark = ($watermark ?? true) && $guardUser;
    $guardRoles = ['admin' => 'Administrator', 'moderator' => 'Moderator', 'adviser' => 'Adviser', 'helper' => 'Helper', 'professional' => 'Professional', 'seeker' => 'Help Seeker'];
@endphp
<link rel="stylesheet" href="{{ asset('css/sensitive-guard.css') }}?v={{ filemtime(public_path('css/sensitive-guard.css')) }}">
<span hidden data-sensitive-guard
      @if(!empty($region)) data-region="{{ $region }}" @endif
      @if($guardLog) data-log-url="{{ route('sensitive-guard.event') }}" data-context="{{ \App\Services\SensitiveGuard::context($guardUser, $page, $target ?? null) }}" data-csrf="{{ csrf_token() }}" @endif
      @if($guardWatermark) data-watermark="{{ $guardUser->name }} · {{ $guardRoles[$guardUser->role] ?? ucfirst((string) $guardUser->role) }} · {{ now('Asia/Manila')->format('M j, Y g:i A') }}" @endif
      data-notice="{{ $guardLog ? 'Screenshots, printing and copying are not allowed on this page. This attempt was recorded.' : 'For your privacy, screenshots and copying are turned off in this chat.' }}"></span>
<script src="{{ asset('js/sensitive-guard.js') }}?v={{ filemtime(public_path('js/sensitive-guard.js')) }}" defer></script>
