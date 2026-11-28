{{-- Add a Moderator (Adviser): a dialog on Manage Helpers with the details the Moderator record keeps. --}}
@php($mine = old('_form') === 'add-moderator')
<dialog id="addModeratorDialog" class="workflow-dialog people-dialog" aria-labelledby="addModeratorTitle" @if($mine && $errors->any()) data-open-on-load @endif>
    <header class="workflow-dialog__header">
        <div><h2 id="addModeratorTitle">Add a Moderator</h2><p>Moderators manage the request queue, Helper duty schedules and Adviser assignments.</p></div>
        <button type="button" class="people-dialog__close" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
    </header>
    <form method="POST" action="{{ route('adviser.moderators.store') }}">
        @csrf
        <input type="hidden" name="_form" value="add-moderator">
        <div class="workflow-dialog__body">
            <section id="mcAccount" class="people-section">
                <h3>Moderator details</h3>
                <div class="people-row">
                    <label class="people-field" for="mcFirst">First name<input id="mcFirst" name="first_name" value="{{ $mine ? old('first_name') : '' }}" required maxlength="100" autocomplete="off">@if($mine)@error('first_name')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                    <label class="people-field" for="mcLast">Last name<input id="mcLast" name="last_name" value="{{ $mine ? old('last_name') : '' }}" required maxlength="100" autocomplete="off">@if($mine)@error('last_name')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                </div>
                <label class="people-field" for="mcEmail">Email<input id="mcEmail" type="email" name="email" value="{{ $mine ? old('email') : '' }}" required maxlength="255" autocomplete="off"><small>Used to sign in. The Moderator receives a link here to set their own password.</small>@if($mine)@error('email')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                <label class="people-field" for="mcShift"><span>Assigned shift <span class="people-optional">(optional)</span></span><input id="mcShift" name="assigned_shift" value="{{ $mine ? old('assigned_shift') : '' }}" maxlength="100" list="mcShiftOptions" autocomplete="off" placeholder="For example: Evening shift, 6:00 PM to 11:00 PM">
                    <datalist id="mcShiftOptions">
                        <option value="Evening shift, 6:00 PM to 11:00 PM"></option>
                        <option value="Morning shift"></option>
                        <option value="Afternoon shift"></option>
                        <option value="Weekend shift"></option>
                    </datalist>
                    <small>When this Moderator usually works. They can change it later in their Settings.</small>@if($mine)@error('assigned_shift')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                <p class="people-note">Added by: <strong>{{ $adviser->full_name }}</strong> (you). This is recorded in the audit log.</p>
            </section>
            <section class="people-section">
                <h3>After you create the account</h3>
                <ol class="people-after">
                    <li>The account is <strong>active</strong> with status <strong>Available</strong>.</li>
                    <li>The Moderator gets an <strong>email and a notification</strong> to set their password, then can sign in.</li>
                </ol>
            </section>
        </div>
        <footer class="workflow-dialog__footer">
            <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
            <button type="submit" class="btn-primary">Create Moderator account</button>
        </footer>
    </form>
</dialog>
