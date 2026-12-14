{{-- Write and manage program announcements (Administrators and Advisers). Needs $audiences, $items, $storeRoute, $destroyRoute.
     With $tabbed (Advisers) the page switches between View announcements (received and sent) and Make an announcement. --}}
@php($tabbed = $tabbed ?? false)
@php($tab = ($tab ?? 'view') === 'write' ? 'write' : 'view')
<style>
    .ann-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr); gap: 20px; align-items: start; }
    .ann-card { padding: 22px 24px; border-radius: 16px; border: 1px solid #e4e8ee; background: #fff; }
    .compass-ui .ann-card h2, .ann-card h2 { margin: 0 0 4px; font-size: 18px; font-weight: 700; color: #111827; }
    .ann-card > p { margin: 0 0 16px; font-size: 13px; color: #6b7280; }
    .ann-form { display: grid; gap: 14px; }
    .ann-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .ann-field input, .ann-field textarea { width: 100%; padding: 10px 12px; border: 1px solid #dfe4ea; border-radius: 10px; font: inherit; font-size: 15px; font-weight: 400; background: #fff; }
    .ann-field textarea { min-height: 130px; resize: vertical; }
    .ann-field input:focus-visible, .ann-field textarea:focus-visible { outline: 2px solid #087341; outline-offset: 1px; }
    .ann-field small { font-size: 12px; font-weight: 400; color: #6b7280; }
    .ann-audience { display: flex; flex-wrap: wrap; gap: 8px; border: 0; margin: 0; padding: 0; }
    .ann-audience legend { margin-bottom: 6px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .ann-audience label { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; padding: 8px 12px; border: 1px solid #dfe4ea; border-radius: 999px; font-size: 14px; cursor: pointer; }
    .ann-audience label:has(input:checked) { border-color: #087341; background: #eef8f1; color: #0b4a2a; }
    .ann-audience input { width: 16px; height: 16px; accent-color: #087341; }
    .ann-error { font-size: 13px; color: #b42318; font-weight: 500; }
    .ann-list { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }
    .ann-item { padding: 14px 16px; border-radius: 12px; border: 1px solid #edf0f2; }
    .ann-item header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
    .ann-item h3 { margin: 0; font-size: 15px; font-weight: 600; color: #111827; overflow-wrap: anywhere; }
    .ann-meta { margin: 4px 0 0; font-size: 12px; color: #6b7280; }
    .ann-body { margin: 10px 0 0; font-size: 14px; line-height: 1.6; color: #374151; white-space: pre-line; overflow-wrap: anywhere; }
    .ann-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
    .ann-tag { padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #eef2f6; color: #475569; }
    .ann-withdraw { flex: none; min-height: 34px; padding: 4px 12px; border-radius: 10px; border: 1px solid #f1c9c5; background: #fff; color: #b42318; font-size: 13px; font-weight: 600; cursor: pointer; }
    .ann-withdraw:hover { background: #fdeceb; }
    .ann-empty { padding: 18px; border-radius: 12px; background: #f7f9f8; font-size: 14px; color: #6b7280; }
    @media (max-width: 1023px) { .ann-grid { grid-template-columns: minmax(0, 1fr); } }
    .ann-tabs { display: flex; gap: 4px; margin: 0 0 16px; border-bottom: 1px solid #e4e8ee; }
    .ann-tabs a { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 10px 16px; margin-bottom: -1px; border-bottom: 2px solid transparent; font-size: 14px; font-weight: 600; color: #4b5563; text-decoration: none; }
    .ann-tabs a:hover { color: #087341; }
    .ann-tabs a[aria-current="page"] { color: #087341; border-bottom-color: #087341; }
    .ann-tabs a:focus-visible { outline: 2px solid #087341; outline-offset: 2px; border-radius: 6px; }
    .ann-count { min-width: 20px; padding: 0 6px; border-radius: 999px; background: #eef2f6; color: #475569; font-size: 12px; line-height: 20px; text-align: center; }
    .ann-grid.is-tabbed { grid-template-columns: minmax(0, 1fr); max-width: 880px; }
    .ann-from { color: #087341; font-weight: 600; }
</style>

@if($tabbed)
<nav class="ann-tabs" aria-label="Announcements">
    <a href="{{ request()->url() }}?tab=view" @if($tab === 'view') aria-current="page" @endif><x-ui-icon name="megaphone" /> View announcements <span class="ann-count">{{ $received->count() + $items->total() }}</span></a>
    <a href="{{ request()->url() }}?tab=write" @if($tab === 'write') aria-current="page" @endif><x-ui-icon name="edit" /> Make an announcement</a>
</nav>
@endif
<div class="ann-grid {{ $tabbed ? 'is-tabbed' : '' }}">
    @if(! $tabbed || $tab === 'write')
    <section class="ann-card" aria-labelledby="annNew">
        <h2 id="annNew">New announcement</h2>
        <p>Recipients get a notification that opens the full announcement.</p>
        <form method="POST" action="{{ route($storeRoute) }}" class="ann-form">
            @csrf
            <label class="ann-field" for="annTitle">Title
                <input id="annTitle" name="title" maxlength="120" value="{{ old('title') }}" required>
                @error('title')<span class="ann-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <label class="ann-field" for="annMessage">Message
                <textarea id="annMessage" name="message" maxlength="2000" required>{{ old('message') }}</textarea>
                <small>Up to 2,000 characters.</small>
                @error('message')<span class="ann-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <fieldset class="ann-audience">
                <legend>Send to</legend>
                @foreach($audiences as $key => $label)
                    <label><input type="checkbox" name="audience[]" value="{{ $key }}" @checked(in_array($key, old('audience', []), true))> {{ $label }}</label>
                @endforeach
            </fieldset>
            @error('audience')<span class="ann-error" role="alert">{{ $message }}</span>@enderror
            @error('audience.*')<span class="ann-error" role="alert">{{ $message }}</span>@enderror
            <div><button type="submit" class="btn-primary admin-button admin-button-primary"><x-ui-icon name="send" /> Send announcement</button></div>
        </form>
    </section>
    @endif

    @if($tabbed && $tab === 'view')
    <section class="ann-card" aria-labelledby="annReceived">
        <h2 id="annReceived">Received</h2>
        <p>Announcements sent to you by the Administrator.</p>
        @if($received->isEmpty())
            <p class="ann-empty">No announcements for you yet.</p>
        @else
            <ul class="ann-list">
                @foreach($received as $item)
                    <li class="ann-item" id="received-{{ $item->id }}">
                        <h3>{{ $item->title }}</h3>
                        <p class="ann-meta"><span class="ann-from">From {{ $item->author?->name ?? 'Former user' }}</span> · {{ $item->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                        <p class="ann-body">{{ $item->message }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

    @if(! $tabbed || $tab === 'view')

    <section class="ann-card" aria-labelledby="annSent">
        <h2 id="annSent">{{ $tabbed ? 'Sent by you' : 'Sent announcements' }}</h2>
        <p>Withdrawing removes the announcement from everyone's notifications.</p>
        @if($items->isEmpty())
            <p class="ann-empty">No announcements yet.@if($tabbed) <a href="{{ request()->url() }}?tab=write">Make an announcement</a>@endif</p>
        @else
            <ul class="ann-list">
                @foreach($items as $item)
                    <li class="ann-item" id="announcement-{{ $item->id }}">
                        <header>
                            <div>
                                <h3>{{ $item->title }}</h3>
                                <p class="ann-meta">{{ $item->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} · {{ $item->author?->name ?? 'Former user' }} · {{ $item->recipient_count }} {{ $item->recipient_count === 1 ? 'recipient' : 'recipients' }}</p>
                            </div>
                            <form method="POST" action="{{ route($destroyRoute, $item) }}" onsubmit="return confirm('Withdraw this announcement? It will be removed from everyone\'s notifications.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ann-withdraw">Withdraw</button>
                            </form>
                        </header>
                        <p class="ann-body">{{ $item->message }}</p>
                        <div class="ann-tags">@foreach($item->audience as $key)<span class="ann-tag">{{ $audiences[$key] ?? \App\Services\AnnouncementService::ADMIN_AUDIENCES[$key] ?? \App\Services\AnnouncementService::ADVISER_AUDIENCES[$key] ?? $key }}</span>@endforeach</div>
                    </li>
                @endforeach
            </ul>
            <div style="margin-top:12px">{{ $items->links() }}</div>
        @endif
    </section>
    @endif
</div>
