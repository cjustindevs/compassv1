{{-- Add a Moderator (Adviser): a dialog on Manage Moderators. Errors reopen it with the entries kept.
     QA: the same layout as Add a Helper, a required shift with start and end times,
     and a new Moderator shows as Awaiting activation until they set their password. --}}
@php
    $mine = old('_form') === 'add-moderator';
    $err = fn (string $field) => $mine ? $errors->first($field) : '';
    $required = '<span class="people-required" aria-hidden="true">*</span>';
@endphp
<dialog id="addModeratorDialog" class="workflow-dialog people-dialog" aria-labelledby="addModeratorTitle" aria-describedby="addModeratorIntro" @if($mine && $errors->any()) data-open-on-load @endif>
    <header class="workflow-dialog__header">
        <div><h2 id="addModeratorTitle">Add a Moderator</h2><p id="addModeratorIntro">Moderators manage the request queue, Helper duty schedules and Adviser assignments. Required fields are marked with an asterisk (*).</p></div>
        <button type="button" class="people-dialog__close" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
    </header>
    <form method="POST" action="{{ route('adviser.moderators.store') }}" data-people-form novalidate>
        @csrf
        <input type="hidden" name="_form" value="add-moderator">
        <div class="workflow-dialog__body people-dialog__body">
            <section class="people-section" aria-labelledby="mcAccountTitle">
                <h3 id="mcAccountTitle">Moderator details</h3>
                <p>Added by <strong>{{ $adviser->full_name }}</strong> (you). This is recorded in the audit log.</p>
                <div class="people-row">
                    <label class="people-field @if($err('first_name')) is-invalid @endif" for="mcFirst"><span>First name {!! $required !!}</span><input id="mcFirst" name="first_name" value="{{ $mine ? old('first_name') : '' }}" required aria-required="true" maxlength="100" autocomplete="off" data-required-message="Enter the Moderator's first name."><span class="people-error" data-client-error role="alert">{{ $err('first_name') }}</span></label>
                    <label class="people-field @if($err('last_name')) is-invalid @endif" for="mcLast"><span>Last name {!! $required !!}</span><input id="mcLast" name="last_name" value="{{ $mine ? old('last_name') : '' }}" required aria-required="true" maxlength="100" autocomplete="off" data-required-message="Enter the Moderator's last name."><span class="people-error" data-client-error role="alert">{{ $err('last_name') }}</span></label>
                </div>
                <label class="people-field @if($err('email')) is-invalid @endif" for="mcEmail"><span>Email {!! $required !!}</span><input id="mcEmail" type="email" name="email" value="{{ $mine ? old('email') : '' }}" required aria-required="true" maxlength="255" autocomplete="off" aria-describedby="mcEmailHelp" data-required-message="Enter the Moderator's email address."><small id="mcEmailHelp">Used to sign in. They receive a link here to set their own password.</small><span class="people-error" data-client-error role="alert">{{ $err('email') }}</span></label>
                <fieldset class="people-row people-shift" aria-describedby="mcShiftHelp">
                    <legend class="sr-only">Shift</legend>
                    <label class="people-field @if($err('shift_start')) is-invalid @endif" for="mcShiftStart"><span>Shift starts {!! $required !!}</span><input id="mcShiftStart" type="time" name="shift_start" value="{{ $mine ? old('shift_start') : '' }}" required aria-required="true" data-required-message="Enter when the shift starts."><span class="people-error" data-client-error role="alert">{{ $err('shift_start') }}</span></label>
                    <label class="people-field @if($err('shift_end')) is-invalid @endif" for="mcShiftEnd"><span>Shift ends {!! $required !!}</span><input id="mcShiftEnd" type="time" name="shift_end" value="{{ $mine ? old('shift_end') : '' }}" required aria-required="true" data-required-message="Enter when the shift ends."><span class="people-error" data-client-error role="alert">{{ $err('shift_end') }}</span></label>
                </fieldset>
                <small id="mcShiftHelp" class="people-shift-help">When this Moderator usually works, in Philippine Time. An end time before the start time means an overnight shift. They can change it later in Settings.</small>
            </section>
            <section class="people-section" aria-labelledby="mcAfterTitle">
                <h3 id="mcAfterTitle">After you create the account</h3>
                <p class="people-after">The Moderator is emailed a link to set their password. Until they do, they show as <strong>Awaiting activation</strong> and are not marked Available.</p>
            </section>
        </div>
        <footer class="workflow-dialog__footer">
            <span class="people-dialog__status" data-people-status aria-live="polite">Complete the required fields to continue.</span>
            <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
            <button type="submit" class="btn-primary" data-people-submit disabled>Create Moderator account</button>
        </footer>
    </form>
</dialog>
