{{-- Safety assessment for an emergency referral the Seeker withdrew. The first person to record it completes the review. --}}
<form method="POST" action="{{ $action }}" class="withdrawal-review-form">
    @csrf
    <fieldset>
        <legend>Outcome of the safety assessment</legend>
        @foreach(\App\Services\ReferralWithdrawal::OUTCOMES as $value => $label)
            <label class="withdrawal-choice"><input type="radio" name="outcome" value="{{ $value }}" required @checked(old('outcome') === $value)>
                <span><strong>{{ $label }}</strong>
                    <small>{{ $value === \App\Services\ReferralWithdrawal::OUTCOME_CONCERN ? 'Opens an emergency case and alerts the emergency responders, then closes the referral.' : 'Closes the referral as Withdrawn by Seeker.' }}</small></span>
            </label>
        @endforeach
        @error('outcome')<p class="withdrawal-error">{{ $message }}</p>@enderror
    </fieldset>
    <label class="withdrawal-notes">Assessment notes
        <textarea name="notes" required minlength="20" maxlength="2000" rows="4" placeholder="How you checked on the Seeker and what you found.">{{ old('notes') }}</textarea>
    </label>
    @error('notes')<p class="withdrawal-error">{{ $message }}</p>@enderror
    <button type="submit" class="btn-primary">Record safety assessment</button>
</form>
@once
<style>
.withdrawal-review-form{display:grid;gap:12px;margin-top:12px}
.withdrawal-review-form fieldset{border:0;padding:0;margin:0;display:grid;gap:8px}
.withdrawal-review-form legend{font-weight:700;margin-bottom:6px}
.withdrawal-choice{display:flex;gap:10px;align-items:flex-start;border:1px solid #e3ece6;border-radius:10px;padding:10px 12px;cursor:pointer}
.withdrawal-choice small{display:block;color:#5b6b62;font-size:13px}
.withdrawal-notes{display:grid;gap:6px;font-weight:700}
.withdrawal-notes textarea{font-weight:400;border:1px solid #cfdcd4;border-radius:10px;padding:10px;width:100%}
.withdrawal-error{color:#b42318;font-size:13px;margin:0}
</style>
@endonce
