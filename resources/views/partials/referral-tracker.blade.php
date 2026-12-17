{{-- One referral tracker for every role (panel comment, Dec 15): the same five steps and a plain "Next" line.
     Needs $referral. The wording speaks to the Seeker as "you" when they are the viewer. --}}
@php
    $trackerViewer = auth()->user()?->role;
    $trackerSeeker = $trackerViewer === 'seeker';
    $trackerStatus = $referral->status;
    $trackerStopped = in_array($trackerStatus, ['declined', 'closed', 'withdrawal_review', 'withdrawn'], true);
    $trackerWithProfessional = $referral->professional_id && in_array($trackerStatus, ['accepted', 'in_progress', 'completed'], true);
    $trackerDone = [true, (bool) $referral->approved_at, (bool) $referral->help_seeker_consent, (bool) $trackerWithProfessional, $trackerStatus === 'completed'];
    $trackerStage = collect($trackerDone)->search(fn ($done) => ! $done);
    $trackerStage = $trackerStage === false ? count($trackerDone) : $trackerStage;
    $trackerLabels = ['Recommended', 'Approved', $trackerSeeker ? 'You agreed' : 'Seeker agreed', 'With Professional', 'Completed'];
    $trackerContactMissing = $referral->help_seeker_consent && $referral->canProvideIdentity() && ! app(\App\Services\IdentityVaultService::class)->hasCurrentSubmission($referral);
    $trackerReopenBy = \App\Services\ReferralCompletionService::reopenDeadline($referral);
    $trackerNext = match (true) {
        $trackerStatus === 'declined' || $referral->consent_declined_at => $trackerSeeker ? 'You declined this referral. Your decision was recorded.' : 'The Seeker declined this referral.',
        $trackerStatus === 'closed' => 'This referral is closed.',
        $trackerStatus === 'completed' => 'Completed'.($referral->completed_at ? ' on '.$referral->completed_at->timezone('Asia/Manila')->format('M d, Y') : '').'.'
            .($trackerViewer === 'adviser' && $trackerReopenBy?->isFuture() ? ' You can reopen it until '.$trackerReopenBy->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT.' : ''),
        $trackerStatus === 'pending_adviser_assignment' => 'Next: a Moderator assigns an Adviser to review it.',
        (bool) ($referral->clarification_requested_at && ! $referral->clarification_received_at) => 'Next: the Helper answers the Adviser\'s question.',
        ! $referral->approved_at => 'Next: a COMPASS Adviser reviews the recommendation.',
        ! $referral->help_seeker_consent => $trackerSeeker ? 'Next: you agree or decline.' : 'Next: the Seeker agrees or declines.',
        $trackerContactMissing => $trackerSeeker ? 'Next: share your contact details so the Professional can reach you.' : 'Next: the Seeker shares contact details.',
        $trackerStatus === 'pending_professional' && $referral->professional_id => 'Next: the Professional accepts and sets the first appointment.',
        ! $trackerWithProfessional => 'Next: a COMPASS Adviser chooses a Professional.',
        default => $trackerSeeker ? 'Next: your Professional supports you and completes the referral when you are done.' : 'Next: the Professional completes the referral when the support is finished.',
    };
@endphp
<div class="referral-tracker" data-referral-tracker>
    <ol class="referral-tracker__steps" aria-label="Referral progress">
        @foreach($trackerLabels as $i => $label)
            @php($state = $trackerDone[$i] ? 'done' : ($trackerStopped ? 'stopped' : ($i === $trackerStage ? 'current' : 'upcoming')))
            <li class="referral-tracker__step is-{{ $state }}" @if($state === 'current') aria-current="step" @endif>
                <span class="referral-tracker__dot" aria-hidden="true">@if($state === 'done')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>@else{{ $i + 1 }}@endif</span>
                <span class="referral-tracker__label">{{ $label }}</span>
            </li>
        @endforeach
    </ol>
    <p class="referral-tracker__next" role="status">{{ $trackerNext }}</p>
</div>
