@extends('layouts.app')
@section('title', 'Add a Moderator - COMPASS')

@push('styles')
<style>
    .mc-form { max-width: 720px; }
    .mc-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px; }
    .mc-row .mc-field { margin-bottom: 0; }
    @media (max-width: 480px) { .mc-row { grid-template-columns: 1fr; } }
    .mc-field { display: grid; gap: 4px; font-size: 14px; font-weight: 600; color: var(--compass-text, #1F2937); margin-bottom: 12px; }
    .mc-field input { border: 1px solid var(--compass-border, #E5E7EB); border-radius: 12px; padding: 10px 12px; font: inherit; font-size: 15px; font-weight: 400; width: 100%; min-height: 44px; background: #fff; }
    .mc-field small, .mc-note { font-size: 13px; font-weight: 400; color: var(--compass-muted, #6B7280); margin: 0; }
    .mc-error { font-size: 13px; font-weight: 500; color: #B91C1C; }
    .mc-field.has-error input { border-color: #DC2626; }
    .mc-after { list-style: decimal; margin: 12px 0 8px; padding-left: 20px; display: grid; gap: 6px; font-size: 14px; color: var(--compass-muted, #6B7280); }
    .mc-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; flex-wrap: wrap; }
</style>
@endpush

@section('content')
    <x-ui.page-header title="Add a Moderator"
        description="Create an account for a Moderator who will manage the queue, duty schedules and Helper assignments."
        :back-href="route('adviser.helpers')" back-label="Back to Manage Helpers" />

    <form method="POST" action="{{ route('adviser.moderators.store') }}" class="mc-form" data-single-submit>
        @csrf
        <x-ui.card title="Moderator details">
            <div class="mc-row">
                <label class="mc-field {{ $errors->has('first_name') ? 'has-error' : '' }}" for="mcFirst">First name<input id="mcFirst" name="first_name" value="{{ old('first_name') }}" required maxlength="100" autocomplete="off">@error('first_name')<span class="mc-error" role="alert">{{ $message }}</span>@enderror</label>
                <label class="mc-field {{ $errors->has('last_name') ? 'has-error' : '' }}" for="mcLast">Last name<input id="mcLast" name="last_name" value="{{ old('last_name') }}" required maxlength="100" autocomplete="off">@error('last_name')<span class="mc-error" role="alert">{{ $message }}</span>@enderror</label>
            </div>
            <label class="mc-field {{ $errors->has('email') ? 'has-error' : '' }}" for="mcEmail">Email<input id="mcEmail" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="off"><small>The Moderator receives a link here to set their own password.</small>@error('email')<span class="mc-error" role="alert">{{ $message }}</span>@enderror</label>
            <p class="mc-note">Added by: <strong>{{ $adviser->full_name }}</strong> (you). This is recorded in the audit log.</p>
            <ol class="mc-after" aria-label="After you create the account">
                <li>The Moderator gets an <strong>email and a notification</strong> to set their password.</li>
                <li>They can sign in right away after setting it.</li>
            </ol>
            <div class="mc-actions">
                <a href="{{ route('adviser.helpers') }}" class="btn-outline">Cancel</a>
                <button type="submit" class="btn-primary">Create Moderator account</button>
            </div>
        </x-ui.card>
    </form>
@endsection
