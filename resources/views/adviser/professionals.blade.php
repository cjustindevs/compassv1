@extends('layouts.app')

@section('title', 'COMPASS – Professionals')

@push('styles')
<style>
    .professionals-flash { border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; margin-bottom: 16px; background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; }
    .professionals-flash.is-error { background: #FEF2F2; color: #991B1B; border-color: #FECACA; }
    .professionals-link { border-radius: 12px; padding: 14px 16px; margin-bottom: 16px; background: #FFFBEB; color: #78350F; border: 1px solid #F5D08A; font-size: 14px; display: grid; gap: 8px; }
    .professionals-link input { width: 100%; min-height: 40px; padding: 8px 12px; border: 1px solid #E5E7EB; border-radius: 10px; font: inherit; font-size: 13px; background: #fff; color: #1F2937; }
    .professional-person { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .professional-avatar { width: 40px; height: 40px; border-radius: 50%; background: #5B4B8A; color: #fff; display: grid; place-items: center; font-size: 13px; font-weight: 700; flex-shrink: 0; }
    .professional-person strong, .professional-person small, .professionals-page .ui-table td small { display: block; }
    .professionals-page .ui-table td small { font-size: 13px; color: var(--compass-muted, #6B7280); overflow-wrap: anywhere; }
    .professionals-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .professionals-actions form { margin: 0; }
    .professionals-page .ui-card + .ui-card { margin-top: 16px; }
</style>
<link rel="stylesheet" href="{{ asset('css/people-dialogs.css') }}?v={{ filemtime(public_path('css/people-dialogs.css')) }}">
@endpush

@section('content')
<div class="professionals-page">
    @php
        $state = function ($professional) {
            $user = $professional->user;
            return match (true) {
                ! $user => ['No sign-in yet', 'neutral'],
                $user->approval_status === 'pending' => ['Waiting for approval', 'amber'],
                $user->approval_status === 'rejected' => ['Not approved', 'red'],
                ! $user->is_active => ['Deactivated', 'neutral'],
                default => ['Active', 'green'],
            };
        };
    @endphp
    <x-ui.page-header title="Professionals" description="Psychology Professionals receive the referrals you approve. Invite a Professional by email; an Administrator checks their license before the account can be used.">
        <x-slot:actions>
            <button type="button" class="btn-primary" data-dialog-open="inviteProfessionalDialog"><x-ui-icon name="user-plus" /> Invite a Professional</button>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="professionals-flash" role="status">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="professionals-flash is-error" role="alert">{{ session('error') }}</div>
    @endif
    @if($shown = session('invitation_link'))
        <div class="professionals-link" role="status">
            <strong>The invitation email to {{ $shown['email'] }} was not sent.</strong>
            <span>Copy this link and give it to them directly. It is shown only once and works for one registration.</span>
            <label class="sr-only" for="professionalInviteLink">Invitation link</label>
            <input id="professionalInviteLink" value="{{ $shown['link'] }}" readonly onfocus="this.select()">
        </div>
    @endif

    <x-ui.card :title="'Professionals ('.$professionals->total().')'">
        @if($professionals->isNotEmpty())
            <x-ui.table :stack="true">
                <thead><tr><th>Professional</th><th>Weekly hours</th><th>Caseload</th><th>Account</th></tr></thead>
                <tbody>
                    @foreach($professionals as $professional)
                        @php [$label, $tone] = $state($professional); @endphp
                        <tr>
                            <td data-label="Professional">
                                <div class="professional-person">
                                    <span class="professional-avatar" aria-hidden="true">{{ strtoupper(substr($professional->first_name ?? 'P', 0, 1).substr($professional->last_name ?? '', 0, 1)) }}</span>
                                    <span><strong>{{ trim($professional->first_name.' '.$professional->last_name) }}</strong><small>{{ $professional->specialization ?: $professional->email }}</small></span>
                                </div>
                            </td>
                            <td data-label="Weekly hours">{{ $professional->availabilitySummary() ?? 'Not set yet' }}</td>
                            <td data-label="Caseload">{{ $professional->caseloadLabel() }}@if($professional->isFull())<small>Full: not offered new referrals</small>@endif</td>
                            <td data-label="Account"><x-ui.badge :tone="$tone">{{ $label }}</x-ui.badge>@if($label === 'Waiting for approval')<small>An Administrator is checking the license</small>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            {{ $professionals->links('vendor.pagination.compass', ['noun' => 'professionals']) }}
        @else
            <x-ui.empty title="No Professionals yet" text="Invite a Professional to start receiving referrals." />
        @endif
    </x-ui.card>

    <x-ui.card :title="'Your pending invitations ('.$invitations->count().')'">
        @if($invitations->isNotEmpty())
            <x-ui.table :stack="true">
                <thead><tr><th>Email</th><th>Email status</th><th>Expires</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach($invitations as $invitation)
                        <tr>
                            <td data-label="Email"><strong>{{ $invitation->email }}</strong></td>
                            <td data-label="Email status">
                                @if($invitation->sent_at) Sent {{ $invitation->sent_at->timezone('Asia/Manila')->format('M j, g:i A') }}
                                @elseif($invitation->delivery_failure === 'demo_mode') Link shown on screen (demo)
                                @else Not delivered @endif
                            </td>
                            <td data-label="Expires">
                                @if($invitation->status() === 'expired')<x-ui.badge tone="neutral">Expired</x-ui.badge>
                                @else {{ $invitation->expires_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} @endif
                            </td>
                            <td data-label="Actions">
                                <div class="professionals-actions">
                                    <form method="POST" action="{{ route('adviser.professionals.resend', $invitation) }}">@csrf<button type="submit" class="btn-secondary" aria-label="Resend invitation to {{ $invitation->email }}">Resend</button></form>
                                    <form method="POST" action="{{ route('adviser.professionals.revoke', $invitation) }}">@csrf<button type="submit" class="btn-secondary" aria-label="Revoke invitation to {{ $invitation->email }}">Revoke</button></form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @else
            <x-ui.empty title="No pending invitations" text="Invitations you send appear here until they are used. Resending makes a new link and stops the old one." />
        @endif
    </x-ui.card>

    @php
        $inviteErrors = $errors->getBag('invite');
        $required = '<span class="people-required" aria-hidden="true">*</span>';
    @endphp
    <dialog id="inviteProfessionalDialog" class="workflow-dialog people-dialog" aria-labelledby="inviteProfessionalTitle" aria-describedby="inviteProfessionalIntro" @if($inviteErrors->any()) data-open-on-load @endif>
        <header class="workflow-dialog__header">
            <div><h2 id="inviteProfessionalTitle">Invite a Professional</h2><p id="inviteProfessionalIntro">They receive a link to register with their name, license number and password. Required fields are marked with an asterisk (*).</p></div>
            <button type="button" class="people-dialog__close" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button>
        </header>
        <form method="POST" action="{{ route('adviser.professionals.invite') }}" data-people-form novalidate>
            @csrf
            <div class="workflow-dialog__body people-dialog__body">
                <section class="people-section" aria-labelledby="ipDetailsTitle">
                    <h3 id="ipDetailsTitle">Invitation</h3>
                    <label class="people-field @if($inviteErrors->has('email')) is-invalid @endif" for="ipEmail"><span>Email {!! $required !!}</span><input id="ipEmail" type="email" name="email" value="{{ $inviteErrors->any() ? old('email') : '' }}" required aria-required="true" maxlength="255" autocomplete="off" aria-describedby="ipEmailHelp" data-required-message="Enter the Professional's email address."><small id="ipEmailHelp">Their work email. They sign in with it.</small><span class="people-error" data-client-error role="alert">{{ $inviteErrors->first('email') }}</span></label>
                    <label class="people-field @if($inviteErrors->has('expires_in')) is-invalid @endif" for="ipExpiry"><span>Link works for {!! $required !!}</span>
                        <select id="ipExpiry" name="expires_in" required aria-required="true">
                            @foreach($expiryOptions as $hours => $label)
                                <option value="{{ $hours }}" @selected((int) old('expires_in', 48) === $hours)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="people-error" data-client-error role="alert">{{ $inviteErrors->first('expires_in') }}</span>
                    </label>
                </section>
                <section class="people-section" aria-labelledby="ipAfterTitle">
                    <h3 id="ipAfterTitle">After you send it</h3>
                    <p class="people-after">When they register, an Administrator checks their license and approves the account. You are told the decision. They accept the confidentiality agreement the first time they sign in.</p>
                </section>
            </div>
            <footer class="workflow-dialog__footer">
                <span class="people-dialog__status" data-people-status aria-live="polite">Complete the required fields to continue.</span>
                <button type="button" class="btn-secondary" data-dialog-close>Cancel</button>
                <button type="submit" class="btn-primary" data-people-submit disabled>Send invitation</button>
            </footer>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
(() => {
    // Reopen the dialog after a validation error.
    const dialog = document.querySelector('dialog[data-open-on-load]');
    const run = () => dialog && (window.CompassDialogs?.open ? window.CompassDialogs.open(dialog) : dialog.showModal());
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, { once: true }); else run();
})();
</script>
<script src="{{ asset('js/people-dialogs.js') }}?v={{ filemtime(public_path('js/people-dialogs.js')) }}" defer></script>
@endpush
