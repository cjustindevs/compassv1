@extends('layouts.app')
@section('title','Emergency Contacts - COMPASS')
@section('content')
@php
    $adding = old('_form') === 'add-contact';
    $editing = old('_form') === 'edit-contact' ? (int) old('id') : null;
    $today = now('Asia/Manila')->startOfDay();
    $value = fn ($hotline, string $field) => ($editing === $hotline?->id || ($adding && ! $hotline)) ? old($field, $hotline?->{$field}) : $hotline?->{$field};
    $reviewValue = function ($hotline) use ($editing, $adding) {
        if (($editing && $editing === $hotline?->id) || ($adding && ! $hotline)) {
            return old('review_date');
        }

        return $hotline?->review_date ? \Illuminate\Support\Carbon::parse($hotline->review_date)->format('Y-m-d') : '';
    };
@endphp
<div class="er-resources">
    <x-ui.page-header title="Emergency contacts" description="The hotlines shown to Seekers and staff on the emergency page. Every change is kept in the contact's update history." :back-href="route('adviser.resources')" back-label="Back to resources">
        <x-slot:actions>
            <button type="button" class="btn-primary" data-dialog-open="addContactDialog"><x-ui-icon name="plus" /> Add contact</button>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))<p class="erx-note" role="status">{{ session('success') }}</p>@endif
    @if($errors->any() && ! $adding && ! $editing)<p class="erx-note erx-error" role="alert">{{ $errors->first() }}</p>@endif

    <x-ui.card title="Contacts" :subtitle="$hotlines->where('status', 'active')->count().' active, '.$hotlines->where('status', 'inactive')->count().' inactive. Use agency-verified telephone numbers.'">
        @if($hotlines->isEmpty())
            <x-ui.empty title="No emergency contacts yet" text="Add the hotlines Seekers should call in a crisis." />
        @else
            <x-ui.table :stack="true" class="ui-table--wide erx-table">
                <thead>
                    <tr><th>Agency</th><th>Telephone</th><th>Shown to</th><th>Status</th><th>Review due</th><th><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody>
                    @foreach($hotlines as $hotline)
                        @php
                            $due = $hotline->review_date ? \Illuminate\Support\Carbon::parse($hotline->review_date, 'Asia/Manila') : null;
                            $isOpen = $editing === $hotline->id;
                        @endphp
                        <tr class="{{ $hotline->status === 'inactive' ? 'erx-inactive' : '' }}">
                            <td data-label="Agency">
                                <strong class="erx-name">{{ $hotline->agency_name }}</strong>
                                @if($hotline->description)<span class="erx-desc">{{ $hotline->description }}</span>@endif
                            </td>
                            <td data-label="Telephone"><a class="erx-tel" href="tel:{{ preg_replace('/[^0-9+]/', '', $hotline->hotline) }}">{{ $hotline->hotline }}</a></td>
                            <td data-label="Shown to">{{ $hotline->visibility === 'internal' ? 'Staff only' : 'Everyone' }}</td>
                            <td data-label="Status"><x-ui.badge :tone="$hotline->status === 'active' ? 'green' : 'neutral'">{{ $hotline->status === 'active' ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                            <td data-label="Review due">
                                @if(! $due)<span class="erx-muted">Not set</span>
                                @else {{ $due->format('M d, Y') }} @if($due->lt($today))<x-ui.badge tone="amber">Review overdue: hidden from the emergency page</x-ui.badge>@endif
                                @endif
                            </td>
                            <td class="ui-actions">
                                <x-ui.icon-button icon="edit" :label="'Edit '.$hotline->agency_name" data-erx-edit="erx-edit-{{ $hotline->id }}" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="erx-edit-{{ $hotline->id }}" />
                                <x-ui.icon-button icon="clock" :label="'Update history of '.$hotline->agency_name" data-dialog-open="erx-history-{{ $hotline->id }}" />
                                <form method="POST" action="{{ route('adviser.emergency-resources.status', $hotline) }}"
                                    @if($hotline->status === 'active')
                                        data-confirm="Deactivate {{ $hotline->agency_name }}?"
                                        data-confirm-message="It stops appearing on the emergency page. You can activate it again at any time."
                                        data-confirm-text="Deactivate"
                                        data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500"
                                    @endif>
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $hotline->status === 'active' ? 'inactive' : 'active' }}">
                                    @if($hotline->status === 'active')
                                        <x-ui.icon-button icon="ban" :label="'Deactivate '.$hotline->agency_name" type="submit" tone="danger" />
                                    @else
                                        <x-ui.icon-button icon="refresh" :label="'Activate '.$hotline->agency_name" type="submit" />
                                    @endif
                                </form>
                            </td>
                        </tr>
                        <tr id="erx-edit-{{ $hotline->id }}" class="erx-edit-row" @unless($isOpen) hidden @endunless>
                            <td colspan="6">
                                <form method="POST" action="{{ route('adviser.emergency-resources.save') }}" class="erx-form">
                                    @csrf
                                    <input type="hidden" name="_form" value="edit-contact">
                                    <input type="hidden" name="id" value="{{ $hotline->id }}">
                                    @include('adviser.partials.emergency-contact-fields', ['key' => $hotline->id, 'hotline' => $hotline, 'value' => $value, 'reviewValue' => $reviewValue, 'showErrors' => $isOpen])
                                    <div class="erx-form-actions">
                                        <button type="button" class="btn-secondary" data-erx-cancel="erx-edit-{{ $hotline->id }}">Cancel</button>
                                        <button type="submit" class="btn-primary">Save changes</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.card>

    @foreach($hotlines as $hotline)
        <dialog id="erx-history-{{ $hotline->id }}" class="workflow-dialog" aria-labelledby="erx-history-title-{{ $hotline->id }}">
            <header class="workflow-dialog__header"><div><h2 id="erx-history-title-{{ $hotline->id }}">Update history</h2><p>{{ $hotline->agency_name }}</p></div><button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button></header>
            <div class="workflow-dialog__body"><x-supervision-history :record="$hotline" /></div>
        </dialog>
    @endforeach

    <dialog id="addContactDialog" class="workflow-dialog" aria-labelledby="addContactTitle" @if($adding && $errors->any()) data-open-on-load @endif>
        <header class="workflow-dialog__header">
            <div><h2 id="addContactTitle">Add contact</h2><p>Active public contacts appear on the emergency page right away.</p></div>
            <button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
        </header>
        <form method="POST" action="{{ route('adviser.emergency-resources.save') }}">
            @csrf
            <input type="hidden" name="_form" value="add-contact">
            <div class="workflow-dialog__body">
                @include('adviser.partials.emergency-contact-fields', ['key' => 'new', 'hotline' => null, 'value' => $value, 'reviewValue' => $reviewValue, 'showErrors' => $adding])
            </div>
            <footer class="workflow-dialog__footer">
                <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
                <button type="submit" class="btn-primary"><x-ui-icon name="plus" /> Add contact</button>
            </footer>
        </form>
    </dialog>
</div>
<style>
.erx-note{background:#edf8f1;color:#17633d;border-radius:12px;padding:12px 16px;margin:0 0 16px;font-size:14px}.erx-error{background:#fef2f2;color:#b42318}
.erx-name{display:block;color:var(--compass-ink,#1f2937)}
.erx-desc{display:block;margin-top:2px;color:var(--compass-muted,#6b7280);font-size:13px;line-height:1.45}
.erx-tel{font-weight:600;white-space:nowrap;color:var(--compass-green-dark,#087341)}
.erx-muted{color:var(--compass-muted,#6b7280)}
.erx-inactive td:not(.ui-actions){color:var(--compass-muted,#6b7280)}
.erx-table .ui-actions form{display:inline-flex;margin:0}
.erx-edit-row > td{background:#f8faf9;padding:16px !important}
.erx-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px 16px;margin-bottom:16px}
.erx-grid .ui-field{width:auto;min-width:0}
.erx-grid .erx-wide{grid-column:1/-1}
.erx-field-error{display:block;margin-top:4px;color:#b42318;font-size:13px}
.erx-form-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap}
@media (max-width:640px){.erx-form-actions > *{flex:1 1 auto}}
</style>
<script>
(() => {
    const toggle = (row, show) => {
        if (!row) return;
        row.hidden = !show;
        document.querySelectorAll('[data-erx-edit="' + row.id + '"]').forEach((b) => b.setAttribute('aria-expanded', show ? 'true' : 'false'));
        if (show) row.querySelector('input:not([type=hidden])')?.focus();
    };
    document.addEventListener('click', (event) => {
        const edit = event.target.closest('[data-erx-edit]');
        if (edit) { const row = document.getElementById(edit.dataset.erxEdit); toggle(row, row.hidden); return; }
        const cancel = event.target.closest('[data-erx-cancel]');
        if (cancel) { const row = document.getElementById(cancel.dataset.erxCancel); toggle(row, false); row && document.querySelector('[data-erx-edit="' + row.id + '"]')?.focus(); }
    });
    const run = () => {
        const dialog = document.querySelector('#addContactDialog[data-open-on-load]');
        if (dialog) (window.CompassDialogs?.open ? window.CompassDialogs.open(dialog) : dialog.showModal());
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, { once: true }); else run();
})();
</script>
@endsection
