@extends('layouts.app')
@section('title', 'Add a Helper - COMPASS')

@push('styles')
<style>
    .mh-form { max-width: 720px; }
    .mh-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 12px; margin-bottom: 10px; align-items: start; }
    .mh-row .mh-field { margin-bottom: 0; }
    @media (max-width: 600px) { .mh-row { grid-template-columns: 1fr; } }
    .mh-field { display: grid; gap: 4px; font-size: 14px; font-weight: 600; color: var(--compass-text, #1F2937); margin-bottom: 10px; }
    .mh-field input, .mh-field select { border: 1px solid var(--compass-border, #E5E7EB); border-radius: 12px; padding: 10px 12px; font: inherit; font-size: 15px; font-weight: 400; width: 100%; min-height: 44px; background: #fff; }
    .mh-field small, .mh-note { font-size: 13px; font-weight: 400; color: var(--compass-muted, #6B7280); margin: 0; }
    .mh-error { font-size: 13px; font-weight: 500; color: #B91C1C; }
    .mh-field.has-error :is(input, select) { border-color: #DC2626; }
    .mh-after { margin: 4px 0 0; font-size: 13px; line-height: 1.5; color: var(--compass-muted, #6B7280); }
    .mh-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
</style>
@endpush

@section('content')
    <x-ui.page-header title="Add a Helper"
        description="Create a Helper account and choose the Adviser who will supervise them."
        :back-href="route('moderator.manage')" back-label="Back to Manage Team" />

    <form method="POST" action="{{ route('moderator.helpers.store') }}" class="mh-form" data-single-submit>
        @csrf
        <x-ui.card title="Helper details">
            <div class="mh-row">
                <label class="mh-field {{ $errors->has('first_name') ? 'has-error' : '' }}" for="mhFirst">First name<input id="mhFirst" name="first_name" value="{{ old('first_name') }}" required maxlength="100" autocomplete="off">@error('first_name')<span class="mh-error" role="alert">{{ $message }}</span>@enderror</label>
                <label class="mh-field {{ $errors->has('last_name') ? 'has-error' : '' }}" for="mhLast">Last name<input id="mhLast" name="last_name" value="{{ old('last_name') }}" required maxlength="100" autocomplete="off">@error('last_name')<span class="mh-error" role="alert">{{ $message }}</span>@enderror</label>
            </div>
            <div class="mh-row">
            <label class="mh-field {{ $errors->has('email') ? 'has-error' : '' }}" for="mhEmail">Email<input id="mhEmail" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="off"><small>They get a link here to set their password.</small>@error('email')<span class="mh-error" role="alert">{{ $message }}</span>@enderror</label>
            <label class="mh-field {{ $errors->has('student_id') ? 'has-error' : '' }}" for="mhStudentId">Student ID<input id="mhStudentId" name="student_id" value="{{ old('student_id') }}" required maxlength="40" autocomplete="off"><small>One Helper account per Student ID.</small>@error('student_id')<span class="mh-error" role="alert">{{ $message }}</span>@enderror</label>
            </div>
            <label class="mh-field {{ $errors->has('adviser_id') ? 'has-error' : '' }}" for="mhAdviser">Supervising Adviser
                <select id="mhAdviser" name="adviser_id" required data-control="select">
                    <option value="">Choose an Adviser</option>
                    @foreach($advisers as $adviser)
                        <option value="{{ $adviser->id }}" @selected((string) old('adviser_id') === (string) $adviser->id) @disabled($adviser->remaining_slots < 1)>{{ $adviser->full_name }} ({{ $adviser->remaining_slots < 1 ? 'full' : $adviser->remaining_slots.' '.\Illuminate\Support\Str::plural('place', $adviser->remaining_slots).' left' }})</option>
                    @endforeach
                </select>
                <small>{{ $advisers->isEmpty() ? 'No active Adviser yet. An Adviser must be approved before Helpers can be added.' : 'Each Adviser supervises up to '.\App\Support\ProgramRules::helpersPerAdviser().' Helpers.' }}</small>
                @error('adviser_id')<span class="mh-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <p class="mh-after"><strong>Next:</strong> the Helper gets an email and a notification to set their password, and the Adviser you chose is asked to verify their enrollment and training. The Helper can take sessions only after that verification, a duty shift and a passed readiness check.</p>
            <div class="mh-actions">
                <a href="{{ route('moderator.manage') }}" class="btn-outline">Cancel</a>
                <button type="submit" class="btn-primary" @disabled($advisers->isEmpty())>Create Helper account</button>
            </div>
        </x-ui.card>
    </form>
@endsection
