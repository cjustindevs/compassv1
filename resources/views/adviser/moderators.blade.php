@extends('layouts.app')

@section('title', 'COMPASS – Manage Moderators')

@push('styles')
<style>
    .moderators-flash { border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; margin-bottom: 16px; background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; }
    .moderator-person { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .moderator-avatar { width: 40px; height: 40px; border-radius: 50%; background: #1f6f8b; color: #fff; display: grid; place-items: center; font-size: 13px; font-weight: 700; flex-shrink: 0; }
    .moderator-person strong, .moderator-person small, .moderators-page .ui-table td small { display: block; }
    .moderators-page .ui-table td small { font-size: 13px; color: var(--compass-muted, #6B7280); }
</style>
<link rel="stylesheet" href="{{ asset('css/people-dialogs.css') }}?v={{ filemtime(public_path('css/people-dialogs.css')) }}">
@endpush

@section('content')
<div class="moderators-page">
    @php($tone = ['Active' => 'green', 'Awaiting activation' => 'amber', 'Deactivated' => 'neutral'])
    <x-ui.page-header title="Manage Moderators" description="Moderators run the request queue, duty schedules and Adviser assignments. Helpers are on Manage Helpers.">
        <x-slot:actions>
            <button type="button" class="btn-primary" data-dialog-open="addModeratorDialog"><x-ui-icon name="user-plus" /> Add a Moderator</button>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="moderators-flash" role="status">{{ session('success') }}</div>
    @endif

    <x-ui.card :title="'Moderators ('.$moderators->total().')'">
        @if($moderators->isNotEmpty())
            <x-ui.table :stack="true">
                <thead><tr><th>Moderator</th><th>Paired Helpers</th><th>Next duty</th><th>Account</th><th>Added</th></tr></thead>
                <tbody>
                    @foreach($moderators as $moderator)
                        <tr>
                            <td data-label="Moderator">
                                <div class="moderator-person">
                                    <span class="moderator-avatar" aria-hidden="true">{{ strtoupper(substr($moderator->first_name ?? 'M', 0, 1).substr($moderator->last_name ?? '', 0, 1)) }}</span>
                                    <span><strong>{{ $moderator->full_name }}</strong><small>{{ $moderator->email }}</small></span>
                                </div>
                            </td>
                            @php($paired = $pairings->get($moderator->id, collect()))
                            <td data-label="Paired Helpers">@if($paired->isEmpty())None yet @else<strong>{{ $paired->count() }} of {{ \App\Models\ModeratorPairing::MAX_HELPERS }}</strong><small>{{ $paired->map(fn ($p) => $p->helper?->full_name)->filter()->join(', ') }}</small>@endif</td>
                            <td data-label="Next duty">@if($duty = $nextDuty->get($moderator->id)){{ $duty->date->format('M j') }}, {{ $duty->label() }}@else Not scheduled @endif</td>
                            <td data-label="Account"><x-ui.badge :tone="$tone[$moderator->account_state] ?? 'neutral'">{{ $moderator->account_state }}</x-ui.badge>@if($moderator->account_state === 'Awaiting activation')<small>Has not set a password yet</small>@endif</td>
                            <td data-label="Added">{{ $moderator->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            {{ $moderators->links('vendor.pagination.compass', ['noun' => 'moderators']) }}
        @else
            <x-ui.empty title="No Moderators yet" text="Add a Moderator to start." />
        @endif
    </x-ui.card>

    @include('adviser.partials.add-moderator-dialog')
</div>
@endsection

@push('scripts')
<script>
(() => {
    // Reopen the dialog after a validation error, or when an old "Add a Moderator" link asked for it.
    const dialog = document.querySelector('dialog[data-open-on-load]') || (new URLSearchParams(location.search).get('add') === 'moderator' ? document.getElementById('addModeratorDialog') : null);
    const run = () => dialog && (window.CompassDialogs?.open ? window.CompassDialogs.open(dialog) : dialog.showModal());
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, { once: true }); else run();
})();
</script>
<script src="{{ asset('js/people-dialogs.js') }}?v={{ filemtime(public_path('js/people-dialogs.js')) }}" defer></script>
@endpush
