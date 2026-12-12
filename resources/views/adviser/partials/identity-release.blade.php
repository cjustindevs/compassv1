{{-- Identity release permissions (referral detail). The Adviser picks which Identity Vault details the assigned
     Professional may see, says why, then authorizes. Same fields, rules and action as before; grouped and guided. --}}
@php
    $releaseGroups = [
        'Contact' => ['phone_number' => 'Phone number', 'email' => 'Email', 'address' => 'Address'],
        'Identity' => ['real_name' => 'Real name', 'age' => 'Age', 'gender' => 'Gender'],
        'Emergency contact' => ['emergency_contact_name' => 'Name', 'emergency_contact_phone' => 'Phone', 'emergency_contact_relationship' => 'Relationship'],
        'School' => ['student_id' => 'Student ID', 'department' => 'Department', 'year_level' => 'Year level'],
    ];
    $releaseFieldNames = ['emergency_contact_name' => 'Emergency contact name', 'emergency_contact_phone' => 'Emergency contact phone', 'emergency_contact_relationship' => 'Emergency contact relationship'];
    $releaseSelected = old('fields', ['phone_number', 'email']);
    $releaseTo = $referral->professional->full_name;
@endphp
<form id="professionalIdentityRelease" class="referral-release" method="POST" action="{{ route('identity.release', $referral) }}" data-identity-release>
    @csrf
    <details class="rd-fold" @if($releaseIsNow) open @endif><summary>Identity release permissions <small>{{ $referral->identity_disclosed ? 'Released' : ($identityReady ? 'Ready to authorize' : 'Waiting for contact details') }}</small></summary>
    <div class="rd-fold-body">
        <div class="ir-recipient">
            <span class="ir-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($releaseTo)->explode(' ')->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->take(2)->implode('') }}</span>
            <p><strong>{{ $releaseTo }}</strong> will see only the details you tick. Everything else stays locked in the Identity Vault.</p>
        </div>

        @if(! $identityReady)
            <p class="ir-locked" role="status"><x-ui-icon name="lock" /> <span><strong>Waiting for the Seeker's contact details.</strong> Release unlocks once the Seeker saves them in Referral decisions.</span></p>
        @elseif($referral->identity_disclosed)
            <p class="ir-done" role="status"><x-ui-icon name="shield" /> <span><strong>Details already released.</strong> Authorize again only if {{ $releaseTo }} needs a different set.</span></p>
        @endif

        <fieldset class="ir-step" @disabled(! $identityReady)>
            <legend><span class="ir-num" aria-hidden="true">1</span> Choose the details to share</legend>
            <div class="ir-presets" role="group" aria-label="Quick choices">
                <button type="button" class="ir-preset" data-ir-preset="phone_number,email">Contact only</button>
                <button type="button" class="ir-preset" data-ir-preset="phone_number,email,emergency_contact_name,emergency_contact_phone,emergency_contact_relationship">Contact and emergency contact</button>
                <button type="button" class="ir-preset" data-ir-preset="">Clear</button>
            </div>
            <div class="ir-groups">
                @foreach($releaseGroups as $group => $fields)
                    <fieldset class="ir-group">
                        <legend>{{ $group }}</legend>
                        @foreach($fields as $field => $label)
                            <label class="ir-field"><input type="checkbox" name="fields[]" value="{{ $field }}" data-ir-name="{{ $releaseFieldNames[$field] ?? $label }}" @checked(in_array($field, $releaseSelected, true))><span>{{ $label }}</span></label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
            <p class="ir-summary" data-ir-summary aria-live="polite"></p>
        </fieldset>

        <div class="ir-step">
            <label for="identityReleaseReason" class="ir-legend"><span class="ir-num" aria-hidden="true">2</span> Why are these needed?</label>
            <textarea id="identityReleaseReason" name="reason" required minlength="20" maxlength="1000" placeholder="Explain why these details are needed for this referral." aria-describedby="identityReleaseCount" @disabled(! $identityReady)>{{ old('reason') }}</textarea>
            <div class="ir-reason-row">
                <button type="button" class="ir-suggest" data-ir-suggest="To contact the Seeker and arrange their first session with {{ $releaseTo }}." @disabled(! $identityReady)>Use: To contact the Seeker and arrange their first session</button>
                <span id="identityReleaseCount" class="ir-count" data-ir-count>At least 20 characters</span>
            </div>
        </div>

        <div class="ir-step ir-final">
            <p class="ir-legend"><span class="ir-num" aria-hidden="true">3</span> Authorize</p>
            <p class="rd-note">Your reason is recorded with the release. {{ $releaseTo }} sees the details on their case page.</p>
            <button class="btn-primary" type="submit" data-ir-submit @disabled(! $identityReady)><x-ui-icon name="shield" class="mr-2" /> Authorize identity release</button>
        </div>
    </div></details>
</form>
@once
<script>
(() => {
    const form = document.querySelector('[data-identity-release]');
    if (!form) return;
    const boxes = [...form.querySelectorAll('input[name="fields[]"]')];
    const reason = form.querySelector('textarea[name="reason"]');
    const summary = form.querySelector('[data-ir-summary]');
    const count = form.querySelector('[data-ir-count]');
    const submit = form.querySelector('[data-ir-submit]');
    const locked = form.querySelector('fieldset.ir-step')?.disabled;
    const refresh = () => {
        const picked = boxes.filter((b) => b.checked).map((b) => b.dataset.irName);
        summary.textContent = picked.length ? `${picked.length} selected: ${picked.join(', ')}` : 'Nothing selected yet. Tick at least one detail.';
        summary.classList.toggle('is-empty', picked.length === 0);
        const len = reason.value.trim().length;
        count.textContent = len >= 20 ? `${len} characters` : `${20 - len} more characters needed`;
        count.classList.toggle('is-ok', len >= 20);
        if (!locked) submit.disabled = picked.length === 0 || len < 20;
    };
    form.addEventListener('change', refresh);
    reason.addEventListener('input', refresh);
    form.querySelectorAll('[data-ir-preset]').forEach((button) => button.addEventListener('click', () => {
        const wanted = button.dataset.irPreset ? button.dataset.irPreset.split(',') : [];
        boxes.forEach((b) => { b.checked = wanted.includes(b.value); });
        refresh();
    }));
    form.querySelector('[data-ir-suggest]')?.addEventListener('click', (event) => {
        reason.value = event.currentTarget.dataset.irSuggest;
        reason.focus();
        refresh();
    });
    refresh();
})();
</script>
@endonce
