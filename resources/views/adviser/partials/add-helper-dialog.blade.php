{{-- Add a Helper (Adviser): a dialog on Manage Helpers. Errors reopen it with the entries kept.
     QA: short instructions, required marks, inline messages, a scrolling body with a fixed footer, and
     Create Helper account stays disabled until the form and the eligibility checklist are complete. --}}
@php
    $mine = old('_form') === 'add-helper';
    $err = fn (string $field) => $mine ? $errors->first($field) : '';
    $required = '<span class="people-required" aria-hidden="true">*</span>';
@endphp
<dialog id="addHelperDialog" class="workflow-dialog people-dialog" aria-labelledby="addHelperTitle" aria-describedby="addHelperIntro" @if($mine && $errors->any()) data-open-on-load @endif>
    <header class="workflow-dialog__header">
        <div><h2 id="addHelperTitle">Add a Helper</h2><p id="addHelperIntro">Create an account for a student you will supervise. Required fields are marked with an asterisk (*).</p></div>
        <button type="button" class="people-dialog__close" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
    </header>
    <form method="POST" action="{{ route('adviser.helpers.store') }}" enctype="multipart/form-data" data-people-form novalidate>
        @csrf
        <input type="hidden" name="_form" value="add-helper">
        <div class="workflow-dialog__body people-dialog__body">
            <section id="hcAccount" class="people-section" aria-labelledby="hcAccountTitle">
                <h3 id="hcAccountTitle">Account details</h3>
                <p>Supervising Adviser: <strong>{{ $adviser->full_name }}</strong> (you)</p>
                <div class="people-row">
                    <label class="people-field @if($err('first_name')) is-invalid @endif" for="hcFirst"><span>First name {!! $required !!}</span><input id="hcFirst" name="first_name" value="{{ $mine ? old('first_name') : '' }}" required aria-required="true" maxlength="100" autocomplete="off" data-required-message="Enter the Helper's first name."><span class="people-error" data-client-error role="alert">{{ $err('first_name') }}</span></label>
                    <label class="people-field @if($err('last_name')) is-invalid @endif" for="hcLast"><span>Last name {!! $required !!}</span><input id="hcLast" name="last_name" value="{{ $mine ? old('last_name') : '' }}" required aria-required="true" maxlength="100" autocomplete="off" data-required-message="Enter the Helper's last name."><span class="people-error" data-client-error role="alert">{{ $err('last_name') }}</span></label>
                </div>
                <label class="people-field @if($err('email')) is-invalid @endif" for="hcEmail"><span>Email {!! $required !!}</span><input id="hcEmail" type="email" name="email" value="{{ $mine ? old('email') : '' }}" required aria-required="true" maxlength="255" autocomplete="off" aria-describedby="hcEmailHelp" data-required-message="Enter the Helper's email address."><small id="hcEmailHelp">They receive a link here to set their own password.</small><span class="people-error" data-client-error role="alert">{{ $err('email') }}</span></label>
                <label class="people-field @if($err('student_id')) is-invalid @endif" for="hcStudentId"><span>Student ID {!! $required !!}</span><input id="hcStudentId" name="student_id" value="{{ $mine ? old('student_id') : '' }}" required aria-required="true" maxlength="40" autocomplete="off" pattern="[A-Za-z0-9][A-Za-z0-9 \-\/]*" aria-describedby="hcStudentIdHelp" data-required-message="Enter the Helper's Student ID." data-pattern-message="Use letters, numbers, dashes or slashes only."><small id="hcStudentIdHelp">One Helper account per Student ID.</small><span class="people-error" data-client-error role="alert">{{ $err('student_id') }}</span></label>
            </section>

            <section id="hcProof" class="people-section" aria-labelledby="hcProofTitle">
                <h3 id="hcProofTitle">Proof of eligibility</h3>
                <p>Confirm all three before creating the account. <span class="people-checklist__count" data-checklist-count aria-live="polite">0 of 3 confirmed</span></p>
                <div class="people-checklist" role="group" aria-labelledby="hcProofTitle">
                    <label class="people-check"><input type="checkbox" name="currently_enrolled" value="1" @checked($mine && old('currently_enrolled')) required> <span><strong>Currently enrolled</strong><span>Checked against the current enrollment record.</span></span></label>
                    <label class="people-check"><input type="checkbox" name="recognized_member" value="1" @checked($mine && old('recognized_member')) required> <span><strong>Recognized peer-support member</strong><span>Belongs to the recognized peer-support organization.</span></span></label>
                    <label class="people-check"><input type="checkbox" name="training_completed" value="1" @checked($mine && old('training_completed')) required> <span><strong>Training completed</strong><span>Finished the required peer-support training.</span></span></label>
                </div>
                @if($mine)@foreach(['currently_enrolled', 'recognized_member', 'training_completed'] as $check)@error($check)<span class="people-error" role="alert">{{ $message }}</span>@enderror @endforeach @endif
                <label class="people-field @if($err('qualification_evidence')) is-invalid @endif" for="hcEvidence"><span>Verification Details {!! $required !!}</span><textarea id="hcEvidence" name="qualification_evidence" rows="3" required aria-required="true" minlength="10" maxlength="2000" aria-describedby="hcEvidenceHelp" data-required-message="Describe the records you checked." placeholder="For example: Student ID 2023-01234 verified with the registrar on Nov 10; training certificate PS-2026-018.">{{ $mine ? old('qualification_evidence') : '' }}</textarea><small id="hcEvidenceHelp">The records you checked. Saved with the account; leave out sensitive personal details.</small><span class="people-error" data-client-error role="alert">{{ $err('qualification_evidence') }}</span></label>
                <label class="people-field @if($err('verification_document')) is-invalid @endif" for="hcDocument"><span>Training certificate {!! $required !!}</span><input id="hcDocument" type="file" name="verification_document" required aria-required="true" data-required-message="Upload the Helper's training certificate." accept="image/jpeg,image/png,image/webp,application/pdf" data-max-bytes="{{ \App\Services\HelperVerificationDocuments::MAX_KB * 1024 }}" data-size-message="The certificate must be 5 MB or smaller." aria-describedby="hcDocumentHelp"><small id="hcDocumentHelp">A photo or scan of the training certificate or proof of membership. JPG, PNG, WebP or PDF, up to 5 MB. Stored encrypted; only you can open it.</small><span class="people-error" data-client-error role="alert">{{ $err('verification_document') }}</span></label>
                <label class="people-field @if($err('schedule_document')) is-invalid @endif" for="hcSchedule"><span>Class schedule <span class="people-optional">(optional)</span></span><input id="hcSchedule" type="file" name="schedule_document" accept="image/jpeg,image/png,image/webp,application/pdf" data-max-bytes="{{ \App\Services\HelperVerificationDocuments::MAX_KB * 1024 }}" data-size-message="The class schedule must be 5 MB or smaller." aria-describedby="hcScheduleHelp"><small id="hcScheduleHelp">Helps you plan duty days around classes. JPG, PNG, WebP or PDF, up to 5 MB. Stored encrypted; only you can open it.</small><span class="people-error" data-client-error role="alert">{{ $err('schedule_document') }}</span></label>
            </section>

            <section id="hcAfter" class="people-section" aria-labelledby="hcAfterTitle">
                <h3 id="hcAfterTitle">After you create the account</h3>
                <p class="people-after">The Helper is <strong>verified</strong>, linked to you and emailed a link to set their password. Before taking sessions they need a <strong>duty shift</strong>, a passed <strong>readiness check</strong> and to set themselves <strong>Available</strong>.</p>
            </section>
        </div>
        <footer class="workflow-dialog__footer">
            <span class="people-dialog__status" data-people-status aria-live="polite">Complete the required fields to continue.</span>
            <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
            <button type="submit" class="btn-primary" data-people-submit disabled>Create Helper account</button>
        </footer>
    </form>
</dialog>
