<form method="POST" action="{{ route('seeker.privacy.decision') }}" data-confirm="Withdraw this referral?" data-confirm-message="This closes only this referral and stops future Professional access. Your chats and the self-help tools stay available." data-confirm-text="Withdraw referral">
    @csrf<input type="hidden" name="purpose" value="referral"><input type="hidden" name="decision" value="withdrawn"><input type="hidden" name="referral_id" value="{{ $referral->id }}"><button class="page-button danger" type="submit">Withdraw referral</button>
</form>
