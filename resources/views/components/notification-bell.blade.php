{{-- Notification bell for the top-right corner: unread count, opens the role's notifications page. --}}
@auth
@php
    $bellUser = auth()->user();
    $bellUrl = match ($bellUser->role) {
        'helper' => route('helper.notifications'),
        'adviser' => route('adviser.notifications'),
        'moderator' => route('moderator.notifications'),
        default => route('notifications'),
    };
    $bellCount = \App\Models\Notification::where('user_account_id', $bellUser->id)->unread()->count();
@endphp
<a {{ $attributes->merge(['class' => 'ui-bell']) }} href="{{ $bellUrl }}" data-notification-bell data-count-url="{{ route('notifications.unread-count') }}"
   aria-label="Notifications{{ $bellCount ? ', '.$bellCount.' unread' : '' }}" title="Notifications">
    <x-ui-icon name="bell" :size="20" />
    <span class="ui-bell-count" data-bell-count @unless($bellCount) hidden @endunless>{{ $bellCount > 99 ? '99+' : $bellCount }}</span>
</a>
@endauth
