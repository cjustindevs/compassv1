@extends('layouts.app')

@section('title', 'COMPASS – Manage Helpers')

@push('styles')
<style>
    .helpers-flash { border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; margin-bottom: 16px; background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; }
    .helper-person { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .helper-avatar { width: 40px; height: 40px; border-radius: 50%; background: var(--compass-green, #04A052); color: #fff; display: grid; place-items: center; font-size: 13px; font-weight: 700; flex-shrink: 0; }
    .helper-person strong, .helper-person small { display: block; }
    .ui-table td small { display: block; font-size: 13px; color: var(--compass-muted, #6B7280); }
    .helpers-footer { margin-top: 24px; text-align: center; font-size: 14px; color: var(--compass-muted, #6B7280); }
    .helpers-clear { font-size: 14px; color: var(--compass-muted, #6B7280); }
    /* Add a Helper / Add a Moderator dialogs */
    .people-dialog { width: min(640px, calc(100vw - 32px)); }
    .people-dialog .workflow-dialog__header h2 { margin: 0; font-size: 20px; }
    .people-dialog .workflow-dialog__header p { margin: 4px 0 0; font-size: 14px; color: var(--compass-muted, #6B7280); }
    .people-dialog__close { flex: none; width: 40px; height: 40px; display: grid; place-items: center; border: 1px solid var(--compass-border, #E5E7EB); border-radius: 999px; background: #fff; color: #374151; }
    .people-section + .people-section { margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--compass-border, #E5E7EB); }
    .people-section h3 { margin: 0 0 10px; font-size: 16px; font-weight: 700; color: var(--compass-text, #1F2937); }
    .people-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .people-field { display: grid; font-size: 14px; font-weight: 600; color: var(--compass-text, #1F2937); }
    .people-dialog .people-field input, .people-dialog .people-field textarea { margin: 4px 0 4px; min-height: 44px; font-size: 15px; font-weight: 400; }
    .people-field small, .people-note { font-size: 13px; font-weight: 400; color: var(--compass-muted, #6B7280); margin: 0 0 10px; }
    .people-optional { font-weight: 400; color: var(--compass-muted, #6B7280); }
    .people-error { display: block; font-size: 13px; font-weight: 500; color: #B91C1C; margin: 0 0 8px; }
    .people-check { display: grid; grid-template-columns: auto 1fr; align-items: start; gap: 10px; padding: 12px; border: 1px solid var(--compass-border, #E5E7EB); border-radius: 12px; margin-bottom: 8px; font-size: 14px; }
    .people-dialog .people-check input { margin: 3px 0 0; width: 18px; height: 18px; accent-color: #078749; }
    .people-check strong { display: block; color: var(--compass-text, #1F2937); }
    .people-after { list-style: decimal; margin: 0; padding-left: 20px; display: grid; gap: 6px; font-size: 14px; color: var(--compass-muted, #6B7280); }
    @media (max-width: 480px) { .people-row { grid-template-columns: 1fr; gap: 0; } }
</style>
@endpush

@section('content')
    @php
        $statusLabels = ['all' => 'All', 'online' => 'Online', 'available' => 'Available', 'offline' => 'Offline', 'inactive' => 'Inactive'];
        $statusTone = ['online' => 'green', 'available' => 'blue', 'offline' => 'amber', 'inactive' => 'neutral'];
        $levelTone = ['expert' => 'green', 'advanced' => 'blue', 'intermediate' => 'amber', 'beginner' => 'red', 'trainee' => 'neutral'];
        $chips = $statusFilter !== 'all' ? \App\Support\FilterChips::from(request(), ['status' => 'Status']) : [];
    @endphp

    <x-ui.page-header title="Manage Helpers" description="Monitor performance, availability, and supervision">
        <x-slot:actions>
            <button type="button" class="btn-primary" data-dialog-open="addHelperDialog"><x-ui-icon name="user-plus" /> Add a Helper</button>
            <button type="button" class="btn-secondary" data-dialog-open="addModeratorDialog"><x-ui-icon name="user-plus" /> Add a Moderator</button>
            <a href="{{ route('adviser.helpers.export', ['status' => $statusFilter]) }}" class="btn-secondary"><x-ui-icon name="file-spreadsheet" /> Export CSV</a>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="helpers-flash">{{ session('success') }}</div>
    @endif

    <x-ui.kpi-grid>
        <x-ui.kpi icon="users" label="Total Helpers" :value="$totalHelpers" tone="neutral" />
        <x-ui.kpi icon="user-check" label="Available" :value="$availableHelpers" tone="green" />
        <x-ui.kpi icon="star" label="Advanced / Expert competency" :value="$highCompetency" tone="blue" />
    </x-ui.kpi-grid>

    <x-ui.filter-bar :action="route('adviser.helpers')">
        <x-ui.field label="Status" for="helperStatus">
            <select id="helperStatus" name="status" data-control="select">
                @foreach($statusLabels as $key => $label)
                    <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </x-ui.field>
    </x-ui.filter-bar>
    <x-ui.filter-chips :chips="$chips" :reset-href="route('adviser.helpers')" />

    <x-ui.card :title="'Helpers ('.$helperData->count().')'">
        @if($helperData->isNotEmpty())
            <x-ui.table :stack="true" class="ui-table--wide">
                <thead>
                    <tr><th>Helper</th><th>Status</th><th>Level</th><th>Score</th><th>Duty / capacity</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    @foreach($helperData as $row)
                        @php $helper = $row['helper']; @endphp
                        <tr>
                            <td data-label="Helper">
                                <div class="helper-person">
                                    <span class="helper-avatar" aria-hidden="true">{{ $row['initials'] }}</span>
                                    <span><strong>{{ $helper->getFullNameAttribute() }}</strong><small>{{ $helper->email }}</small></span>
                                </div>
                            </td>
                            <td data-label="Status"><x-ui.badge :tone="$statusTone[$row['status']] ?? 'neutral'">{{ ucfirst($row['status']) }}</x-ui.badge></td>
                            <td data-label="Level"><x-ui.badge :tone="$levelTone[strtolower($row['level'])] ?? 'neutral'">{{ $row['level'] }}</x-ui.badge></td>
                            <td data-label="Score"><strong>{{ $row['competency_score'] > 0 ? $row['competency_score'] : '—' }}</strong></td>
                            <td data-label="Duty / capacity"><x-helper-capacity :helper="$helper" /></td>
                            <td data-label="Actions" class="ui-actions">
                                <x-ui.icon-button icon="eye" label="View Helper" :href="route('adviser.helper.show', ['id' => $helper->id])" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @else
            <x-ui.empty title="No helpers found" text="Try a different status filter." />
        @endif
    </x-ui.card>

    <p class="helpers-footer">Quality supervision leads to quality support.</p>
    @include('adviser.partials.add-helper-dialog')
    @include('adviser.partials.add-moderator-dialog')
@endsection

@push('scripts')
<script>
(() => {
    // Reopen a dialog after a validation error, or open the one an old "Add" link asked for.
    const ask = { helper: 'addHelperDialog', moderator: 'addModeratorDialog' }[new URLSearchParams(location.search).get('add')];
    const open = (dialog) => dialog && (window.CompassDialogs?.open ? window.CompassDialogs.open(dialog) : dialog.showModal());
    const run = () => open(document.querySelector('dialog[data-open-on-load]') || (ask && document.getElementById(ask)));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, { once: true }); else run();
})();
</script>
@endpush
