{{-- Add a Helper (Adviser): a dialog on Manage Helpers. Errors reopen it with the entries kept. --}}
@php($mine = old('_form') === 'add-helper')
<dialog id="addHelperDialog" class="workflow-dialog people-dialog" aria-labelledby="addHelperTitle" @if($mine && $errors->any()) data-open-on-load @endif>
    <header class="workflow-dialog__header">
        <div><h2 id="addHelperTitle">Add a Helper</h2><p>Create an account for a student you will supervise. Record the proof that makes them eligible first.</p></div>
        <button type="button" class="people-dialog__close" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
    </header>
    <form method="POST" action="{{ route('adviser.helpers.store') }}">
        @csrf
        <input type="hidden" name="_form" value="add-helper">
        <div class="workflow-dialog__body">
            <section id="hcAccount" class="people-section">
                <h3>Account details</h3>
                <div class="people-row">
                    <label class="people-field" for="hcFirst">First name<input id="hcFirst" name="first_name" value="{{ $mine ? old('first_name') : '' }}" required maxlength="100" autocomplete="off">@if($mine)@error('first_name')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                    <label class="people-field" for="hcLast">Last name<input id="hcLast" name="last_name" value="{{ $mine ? old('last_name') : '' }}" required maxlength="100" autocomplete="off">@if($mine)@error('last_name')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                </div>
                <label class="people-field" for="hcEmail">School email<input id="hcEmail" type="email" name="email" value="{{ $mine ? old('email') : '' }}" required maxlength="255" autocomplete="off"><small>The Helper receives a link here to set their own password.</small>@if($mine)@error('email')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                <label class="people-field" for="hcStudentId">Student ID<input id="hcStudentId" name="student_id" value="{{ $mine ? old('student_id') : '' }}" required maxlength="40" autocomplete="off"><small>Each Student ID can have only one Helper account.</small>@if($mine)@error('student_id')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
                <p class="people-note">Supervising Adviser: <strong>{{ $adviser->full_name }}</strong> (you)</p>
            </section>

            <section id="hcProof" class="people-section">
                <h3>Proof of eligibility</h3>
                <p class="people-note">All three must be true. This is the same verification you would record on an existing Helper.</p>
                <label class="people-check"><input type="checkbox" name="currently_enrolled" value="1" @checked($mine && old('currently_enrolled')) required> <span><strong>Currently enrolled</strong> I checked the student's current enrollment record.</span></label>
                <label class="people-check"><input type="checkbox" name="recognized_member" value="1" @checked($mine && old('recognized_member')) required> <span><strong>Recognized peer-support member</strong> The student belongs to the recognized peer-support organization.</span></label>
                <label class="people-check"><input type="checkbox" name="training_completed" value="1" @checked($mine && old('training_completed')) required> <span><strong>Training completed</strong> The student finished the required peer-support training.</span></label>
                @if($mine)@foreach(['currently_enrolled', 'recognized_member', 'training_completed'] as $check)@error($check)<span class="people-error" role="alert">{{ $message }}</span>@enderror @endforeach @endif
                <label class="people-field" for="hcEvidence">What did you check?<textarea id="hcEvidence" name="qualification_evidence" rows="3" required minlength="10" maxlength="2000" placeholder="For example: Student ID 2023-01234 verified with the registrar on Nov 10; training certificate PS-2026-018.">{{ $mine ? old('qualification_evidence') : '' }}</textarea><small>Saved with the account as the verification record. Do not include sensitive personal details.</small>@if($mine)@error('qualification_evidence')<span class="people-error" role="alert">{{ $message }}</span>@enderror @endif</label>
            </section>

            <section id="hcAfter" class="people-section">
                <h3>After you create the account</h3>
                <ol class="people-after">
                    <li>The Helper is <strong>verified</strong> and linked to you.</li>
                    <li>They get an <strong>email and notification</strong> to set their password.</li>
                    <li>To take sessions they still need a <strong>duty shift</strong>, a passed <strong>readiness check</strong>, and to set themselves <strong>Available</strong>.</li>
                </ol>
            </section>
        </div>
        <footer class="workflow-dialog__footer">
            <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
            <button type="submit" class="btn-primary">Create Helper account</button>
        </footer>
    </form>
</dialog>
