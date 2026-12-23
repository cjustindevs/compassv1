@php
    $embeddedIdentity = $embeddedIdentity ?? false;
    $identityTag = $embeddedIdentity ? 'section' : 'dialog';
    $identityDialogId = 'identity-dialog-' . $referral->id;
    $identitySaved = isset($referral->session) && app(\App\Services\IdentityVaultService::class)->hasCurrentSubmission($referral) && app(\App\Services\ConsentService::class)->valid($referral->session->seeker, 'identity_disclosure', $referral->id);
    $requiredIdentityFields = [];
@endphp
<style>
    #{{ $identityDialogId }} [hidden] { display:none !important; }
    #{{ $identityDialogId }} {
        position: fixed;
        inset: 0;
        margin: auto;
        border: 0;
        padding: 0;
        width: min(560px, calc(100vw - 24px));
        max-height: 88dvh;
        color: #163b2d;
        background: #fff;
        border-radius: 20px;
        box-shadow: 0 24px 80px rgba(0, 0, 0, .28);
        font-family: Inter, sans-serif;
        overflow: hidden;
    }
    #{{ $identityDialogId }}::backdrop { background: rgba(15, 35, 25, .5); backdrop-filter: blur(3px); }
    #{{ $identityDialogId }} .rv-modal__head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 14px;
        padding: 20px 22px 16px; border-bottom: 1px solid #eef2ef;
        background: linear-gradient(180deg, #f4fbf7, #fff);
    }
    #{{ $identityDialogId }} .rv-modal__eyebrow {
        display: inline-flex; align-items: center; gap: 6px; margin: 0 0 4px;
        font-size: 13px; font-weight: 600; color: #087341;
    }
    #{{ $identityDialogId }} h2 { margin: 0; font-size: 18px; font-weight: 700; line-height: 1.3; }
    #{{ $identityDialogId }} .rv-modal__sub { margin: 5px 0 0; font-size: 13px; line-height: 1.6; color: #64748b; }
    #{{ $identityDialogId }} .rv-icon-btn {
        flex-shrink: 0; width: 34px; height: 34px; display: grid; place-items: center;
        border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; color: #64748b; cursor: pointer;
        transition: background .15s ease, color .15s ease;
    }
    #{{ $identityDialogId }} .rv-icon-btn:hover { background: #f1f5f3; color: #163b2d; }
    #{{ $identityDialogId }} .rv-modal__body { padding: 18px 22px 20px; max-height: 58dvh; overflow-y: auto; }
    #{{ $identityDialogId }} .rv-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0; margin: 0 0 18px; padding: 0; list-style: none; }
    #{{ $identityDialogId }} .rv-steps li { position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px; font-size: 12px; line-height: 1.3; text-align: center; color: #64748b; }
    #{{ $identityDialogId }} .rv-steps li::before {
        content: ''; position: relative; z-index: 1; width: 24px; height: 24px; flex-shrink: 0; border-radius: 50%;
        background: #fff; border: 2px solid #d5e3da; box-sizing: border-box;
    }
    #{{ $identityDialogId }} .rv-steps li:not(:first-child)::after { content: ''; position: absolute; top: 11px; right: 50%; width: 100%; height: 2px; background: #d5e3da; }
    #{{ $identityDialogId }} .rv-steps li[data-done], #{{ $identityDialogId }} .rv-steps li[data-current] { color: #0e5b37; }
    #{{ $identityDialogId }} .rv-steps li[data-done]::after, #{{ $identityDialogId }} .rv-steps li[data-current]::after { background: #2fa36b; }
    #{{ $identityDialogId }} .rv-steps li[data-done]::before {
        border-color: #2fa36b;
        background: #2fa36b url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='3.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12.5l4.5 4.5L19 7.5'/%3E%3C/svg%3E") center / 14px no-repeat;
    }
    #{{ $identityDialogId }} .rv-steps li[data-current] { font-weight: 700; }
    #{{ $identityDialogId }} .rv-steps li[data-current]::before { border-color: #087341; background: #fff radial-gradient(circle, #087341 0 4px, transparent 4.5px); box-shadow: 0 0 0 3px #dcf3e5; }
    #{{ $identityDialogId }} .rv-card {
        border: 1px solid #e5e7eb; border-radius: 14px; padding: 14px 16px; margin: 0 0 14px; background: #fbfdfc;
    }
    #{{ $identityDialogId }} .rv-card h3 {
        display: flex; align-items: center; gap: 7px; margin: 0 0 8px;
        font-size: 13px; font-weight: 700; color: #163b2d;
    }
    #{{ $identityDialogId }} .rv-card h3 :is(i, .compass-icon) { color: #04a052; }
    #{{ $identityDialogId }} .rv-consent-terms__list { margin: 0; padding-left: 18px; }
    #{{ $identityDialogId }} .rv-consent-terms__list li { font-size: 13px; line-height: 1.7; color: #475569; margin-bottom: 5px; }
    #{{ $identityDialogId }} .rv-consent-terms__list li:last-child { margin-bottom: 0; }
    #{{ $identityDialogId }} .rv-consent-terms__list strong { color: #163b2d; }
    #{{ $identityDialogId }} .rv-facts { display: grid; gap: 8px; margin: 0; }
    #{{ $identityDialogId }} .rv-facts div { display: flex; gap: 9px; font-size: 13px; line-height: 1.6; color: #475569; }
    #{{ $identityDialogId }} .rv-facts :is(i, .compass-icon) { color: #04a052; margin-top: 3px; flex-shrink: 0; }
    #{{ $identityDialogId }} fieldset { border: 0; padding: 0; margin: 0 0 14px; }
    #{{ $identityDialogId }} legend { padding: 0; font-size: 13px; font-weight: 700; color: #163b2d; margin-bottom: 4px; }
    #{{ $identityDialogId }} .rv-hint { margin: 0 0 12px; font-size: 12px; line-height: 1.6; color: #64748b; }
    #{{ $identityDialogId }} .rv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    #{{ $identityDialogId }} .rv-field label { display: block; font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 5px; }
    #{{ $identityDialogId }} .rv-req { color: #b91c1c; }
    #{{ $identityDialogId }} .rv-opt { color: #94a3b8; font-weight: 500; }
    #{{ $identityDialogId }} .rv-field input {
        width: 100%; box-sizing: border-box; padding: 10px 12px; font-size: 14px; font-family: inherit; color: #163b2d;
        background: #fff; border: 1px solid #d1d5db; border-radius: 10px; transition: border-color .15s ease, box-shadow .15s ease;
    }
    #{{ $identityDialogId }} .rv-field input:focus { outline: none; border-color: #04a052; box-shadow: 0 0 0 3px rgba(4, 160, 82, .18); }
    #{{ $identityDialogId }} .rv-field input[aria-invalid="true"] { border-color: #dc2626; }
    #{{ $identityDialogId }} .rv-field .rv-error { display: none; margin: 5px 0 0; font-size: 12px; color: #b91c1c; }
    #{{ $identityDialogId }} .rv-field .rv-error[data-shown] { display: block; }
    #{{ $identityDialogId }} .rv-consent {
        display: flex; gap: 11px; align-items: flex-start; padding: 14px 16px; cursor: pointer;
        background: #eaf8f0; border: 1px solid #d0f0d8; border-radius: 14px;
        font-size: 13px; line-height: 1.65; color: #163b2d;
    }
    #{{ $identityDialogId }} .rv-consent input { margin: 2px 0 0; width: 17px; height: 17px; flex-shrink: 0; accent-color: #087341; color: #087341; border-radius: 4px; }
    #{{ $identityDialogId }} .rv-consent--gate { margin: 4px 0 8px; }
    #{{ $identityDialogId }} .rv-gate-hint { margin: 0 0 14px; }
    #{{ $identityDialogId }} [data-identity-fields]:not([hidden]) { margin-top: 6px; padding-top: 14px; border-top: 1px solid #e3ebe6; }
    #{{ $identityDialogId }} section[data-focus-panel] { margin: 0 0 14px; }
    #{{ $identityDialogId }} .rv-alert { margin: 12px 0 0; font-size: 13px; line-height: 1.6; color: #b91c1c; }
    #{{ $identityDialogId }} .rv-alert:empty { display: none; }
    #{{ $identityDialogId }} .rv-done { display: none; text-align: center; padding: 8px 0 4px; }
    #{{ $identityDialogId }} .rv-done[data-shown] { display: block; }
    #{{ $identityDialogId }} .rv-done :is(i, .compass-icon) { font-size: 28px; color: #04a052; margin-bottom: 12px; }
    #{{ $identityDialogId }} .rv-done h3 { margin: 0 0 6px; font-size: 16px; font-weight: 700; }
    #{{ $identityDialogId }} .rv-done p { margin: 0; font-size: 13px; line-height: 1.7; color: #64748b; }
    #{{ $identityDialogId }} .rv-modal__foot {
        display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;
        padding: 14px 22px; border-top: 1px solid #eef2ef; background: #f8fbf9;
    }
    #{{ $identityDialogId }} .rv-btn {
        display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px;
        font-family: inherit; font-size: 13px; font-weight: 600; border-radius: 10px; cursor: pointer;
        border: 1px solid #d1e5d9; background: #fff; color: #027039; transition: background .15s ease, border-color .15s ease;
    }
    #{{ $identityDialogId }} .rv-btn:hover { background: #f1f5f3; }
    #{{ $identityDialogId }} .rv-btn.primary { background: #04a052; border-color: #04a052; color: #fff; }
    #{{ $identityDialogId }} .rv-btn.primary:hover { background: #038a45; }
    #{{ $identityDialogId }} .rv-btn:disabled { opacity: .55; cursor: not-allowed; }
    #{{ $identityDialogId }} :focus-visible { outline: 3px solid #86efac; outline-offset: 2px; }
    @media (max-width: 480px) {
        #{{ $identityDialogId }} { width: calc(100vw - 16px); max-height: 92dvh; }
        #{{ $identityDialogId }} .rv-modal__body { max-height: 56dvh; }
        #{{ $identityDialogId }} .rv-modal__foot .rv-btn { flex: 1 1 auto; justify-content: center; }
        #{{ $identityDialogId }} .rv-grid { grid-template-columns: minmax(0, 1fr); }
    }
    #{{ $identityDialogId }}[open], section#{{ $identityDialogId }} { display:flex;flex-direction:column;box-sizing:border-box; }
    #{{ $identityDialogId }} .rv-modal__head,#{{ $identityDialogId }} .rv-modal__foot { flex-shrink:0; }
    #{{ $identityDialogId }} form { display:flex;flex-direction:column;flex:1;min-height:0;overflow:hidden;margin:0; }
    #{{ $identityDialogId }} .rv-modal__body { flex:1;min-height:0;max-height:none;overflow-y:auto; }
    #{{ $identityDialogId }} .rv-full{grid-column:1/-1}
    #{{ $identityDialogId }} .rv-field select{width:100%;min-height:44px;border:1px solid #d4e1d8;border-radius:9px;padding:10px;background:#fff;font:inherit}
    #{{ $identityDialogId }} .rv-emergency-contact{border-top:1px solid #e1e9e4;margin-top:18px;padding-top:12px}
    section#{{ $identityDialogId }} { position:static;inset:auto;margin:0;width:100%;height:100dvh;max-height:100dvh;border-radius:0;box-shadow:none; }
</style>

<{{ $identityTag }} data-identity-container id="{{ $identityDialogId }}" aria-labelledby="identity-title-{{ $referral->id }}" aria-describedby="identity-sub-{{ $referral->id }}">
    <div class="rv-modal__head">
        <div>
            <p class="rv-modal__eyebrow">Referral #{{ $referral->id }}</p>
            <h2 id="identity-title-{{ $referral->id }}">Identity Disclosure Consent</h2>
            <p class="rv-modal__sub" id="identity-sub-{{ $referral->id }}">Share contact details for this approved referral.</p>
        </div>
        <button type="button" class="rv-icon-btn" data-identity-close aria-label="Close identity disclosure consent">
            <x-ui-icon name="close"  />
        </button>
    </div>

    <form data-identity-form @if($identitySaved) data-identity-saved="1" @endif method="POST" action="{{ route('identity.store',$referral, false) }}" autocomplete="off" novalidate>
        @csrf
        <div class="rv-modal__body">
            <ol class="rv-steps" aria-label="Referral progress">
                <li data-done>Adviser approval</li>
                <li data-done>Referral consent</li>
                <li data-current>Identity disclosure</li>
                <li>Professional release</li>
            </ol>

            <p class="rv-hint">Details are encrypted in the Identity Vault. {{ $referral->planned_professional_id && ! $referral->professional_id ? 'When you submit, they go securely to the Professional chosen for this referral.' : 'A COMPASS Adviser controls release to the assigned Professional.' }} Helpers and Moderators cannot view them. Retention: up to {{ \App\Services\DataRetention::days('identity_vault.retention_days') }} days. Withdrawing the referral stops future Professional access.</p>
            <section data-focus-panel data-focus-label="View referral consent">@include('partials.referral-consent-terms')</section>
            <label class="rv-consent rv-consent--gate">
                <input type="checkbox" name="identity_disclosure" value="1" required @checked($identitySaved) @disabled($identitySaved)>
                <span>I voluntarily consent to storing these details and their authorized disclosure for this referral.</span>
            </label>
            <p class="rv-hint rv-gate-hint" data-identity-gate-hint @if($identitySaved) hidden @endif>Tick the box to open the contact form.</p>
            <fieldset data-identity-fields hidden disabled>
                <legend>Help Seeker information</legend>
                <div class="rv-grid">
                    <div class="rv-field rv-full"><label for="identity-alias-{{ $referral->id }}">Help Seeker Username</label><input id="identity-alias-{{ $referral->id }}" value="{{ $referral->session?->seeker?->generated_alias ?? '' }}" readonly></div>
                    <div class="rv-field rv-full"><label for="identity-{{ $referral->id }}-real_name">Full name</label><input id="identity-{{ $referral->id }}-real_name" name="real_name" type="text" maxlength="200" autocomplete="name" required><p class="rv-hint">The name the Professional will use when they contact you.</p><p class="rv-error" data-error-for="real_name"></p></div>
                    <div class="rv-field"><label for="identity-{{ $referral->id }}-age">Age <span class="rv-opt">(optional)</span></label><input id="identity-{{ $referral->id }}-age" name="age" type="number" min="1" max="120"><p class="rv-error" data-error-for="age"></p></div>
                    <div class="rv-field"><label for="identity-{{ $referral->id }}-gender">Gender <span class="rv-opt">(optional)</span></label><select id="identity-{{ $referral->id }}-gender" name="gender"><option value="">Select</option><option value="female">Female</option><option value="male">Male</option><option value="non_binary">Non-binary</option><option value="prefer_not_to_say">Prefer not to say</option></select><p class="rv-error" data-error-for="gender"></p></div>
                    <div class="rv-field"><label for="identity-{{ $referral->id }}-phone_number">Contact number</label><input id="identity-{{ $referral->id }}-phone_number" name="phone_number" type="tel" maxlength="30" autocomplete="tel"><p class="rv-error" data-error-for="phone_number"></p></div>
                    <div class="rv-field"><label for="identity-{{ $referral->id }}-email">Email</label><input id="identity-{{ $referral->id }}-email" name="email" type="email" maxlength="254" autocomplete="email"><p class="rv-error" data-error-for="email"></p></div>
                    <p class="rv-hint rv-full">Provide a contact number or email.</p>
                </div>
                <div class="rv-emergency-contact"><label class="rv-consent"><input type="checkbox" name="emergency_contact_authorized" value="1" data-emergency-contact-authorized><span>I authorize an emergency contact, if needed.</span></label>
                <div class="rv-grid" data-emergency-contact-fields hidden>
                    @foreach(['emergency_contact_name'=>'Name','emergency_contact_relationship'=>'Relationship','emergency_contact_phone'=>'Contact number'] as $field=>$label)
                    <div class="rv-field"><label for="identity-{{ $referral->id }}-{{ $field }}">{{ $label }}</label><input id="identity-{{ $referral->id }}-{{ $field }}" name="{{ $field }}" type="{{ $field==='emergency_contact_phone' ? 'tel' : 'text' }}" maxlength="200" data-emergency-contact-input disabled><p class="rv-error" data-error-for="{{ $field }}"></p></div>
                    @endforeach
                </div></div>
                <label class="rv-consent"><input type="checkbox" name="share_earlier_summaries" value="1" @checked($referral->seeker_history_shared_at)><span>Share the summaries of my earlier COMPASS chats with this Professional <span class="rv-opt">(optional)</span>. They see what you already talked about, so you do not have to repeat it.</span></label>
            </fieldset>


            <p class="rv-alert" role="alert" data-identity-result></p>

            <div class="rv-done" data-identity-done @if($identitySaved) data-shown="1" @endif>

                <h3>Details stored securely</h3>
                <p data-identity-done-text>{{ $identitySaved ? "Your details are saved. A COMPASS Adviser will coordinate the next step." : "" }}</p>
            </div>
        </div>

        <div class="rv-modal__foot">
            <button type="button" class="rv-btn" data-identity-close data-identity-dismiss>Not now</button>
            <button type="submit" class="rv-btn primary" data-identity-submit disabled @if($identitySaved) hidden @endif>
                <x-ui-icon name="lock"  />Submit details securely
            </button>
        </div>
    </form>
</{{ $identityTag }}>

@if(!$embeddedIdentity && (string)(session('identity_referral_id') ?? request('identity')) === (string)$referral->id)
    <script>document.addEventListener('DOMContentLoaded',()=>document.getElementById('{{ $identityDialogId }}').showModal());</script>
@endif

@once
<script>
(() => {
    const CLOSE = '[data-identity-close]';
    document.addEventListener('change', event => {
        if (!event.target.matches('[data-emergency-contact-authorized]')) return;
        const form = event.target.form, enabled = event.target.checked;
        form.querySelector('[data-emergency-contact-fields]').hidden = !enabled;
        form.querySelectorAll('[data-emergency-contact-input]').forEach(input => { input.disabled = !enabled; if (!enabled) input.value = ''; });
    });
    document.addEventListener('input', event => { const form=event.target.closest('[data-identity-form]'); if(form && !form.dataset.identitySaved) { form.dataset.dirty='1'; document.dispatchEvent(new Event('compass-identity-dirty')); } });

    document.addEventListener('click', event => {
        const opener = event.target.closest(CLOSE);
        if (opener) {
            const container = opener.closest('[data-identity-container]');
            const form = container.querySelector('form');
            if (form?.dataset.dirty === '1' && !form.dataset.identitySaved && !window.confirm('Discard your unsaved contact details?')) return;
            if (container?.tagName === 'DIALOG') container.close(); else document.dispatchEvent(new Event('compass-identity-close')); return;
        }
        const dialog = event.target.closest('dialog[id^="identity-dialog-"]');
        if (!dialog || event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        if (outside) dialog.close();
    });

    document.addEventListener('change', event => {
        const form = event.target.closest('[data-identity-form]');
        if (!form || form.dataset.identitySaved) return;
        const submit = form.querySelector('[data-identity-submit]');
        const consented = !!form.querySelector('[name="identity_disclosure"]')?.checked;
        if (submit) submit.disabled = !consented;
        const fields = form.querySelector('[data-identity-fields]');
        if (fields) { fields.hidden = !consented; fields.disabled = !consented; }
        const gateHint = form.querySelector('[data-identity-gate-hint]');
        if (gateHint) gateHint.hidden = consented;
    });

    document.addEventListener('submit', async event => {
        const form = event.target.closest('[data-identity-form]');
        if (!form) return;
        event.preventDefault();
        if (form.dataset.identitySaved || form.dataset.submitting === '1') return;

        const result = form.querySelector('[data-identity-result]');
        const submit = form.querySelector('[data-identity-submit]');
        const fields = form.querySelector('[data-identity-fields]');
        const done = form.querySelector('[data-identity-done]');
        const doneText = form.querySelector('[data-identity-done-text]');
        const consent = form.querySelector('[name="identity_disclosure"]');

        form.querySelectorAll('[data-error-for]').forEach(node => {
            node.textContent = '';
            delete node.dataset.shown;
        });
        form.querySelectorAll('[aria-invalid]').forEach(input => input.removeAttribute('aria-invalid'));
        result.textContent = '';

        if (!consent?.checked) {
            result.textContent = 'Please confirm the identity disclosure consent before submitting your details.';
            consent?.focus();
            return;
        }

        form.dataset.submitting = '1';
        submit.disabled = true;
        const label = submit.innerHTML;
        submit.textContent = 'Storing securely…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {Accept: 'application/json'},
                body: new FormData(form),
            });
            const body = await response.json().catch(() => ({message: response.status === 419 ? 'Your sign-in session expired. Refresh the page and sign in before trying again.' : 'The server could not confirm your submission. Please check your referral status before retrying.'}));
            if (!response.ok) {
                const errors = body.errors || {};
                Object.entries(errors).forEach(([field, messages]) => {
                    const slot = form.querySelector(`[data-error-for="${field}"]`);
                    const input = form.querySelector(`[name="${field}"]`);
                    if (slot) { slot.textContent = [].concat(messages).join(' '); slot.dataset.shown = '1'; }
                    if (input) {
                        input.setAttribute('aria-invalid', 'true');
                        input.addEventListener('input', () => {
                            input.removeAttribute('aria-invalid');
                            if (slot) { slot.textContent = ''; delete slot.dataset.shown; }
                        }, {once: true});
                    }
                });
                const summary = Object.values(errors).flat().join(' ');
                if (summary) result.textContent = summary;
                else if (body.message) result.textContent = body.message;
                const firstBad = form.querySelector('[aria-invalid="true"]');
                (firstBad || consent).focus();
                submit.disabled = false;
                submit.innerHTML = label;
                return;
            }

            fields.querySelectorAll("input, textarea").forEach(input => input.value = "");
            consent.checked = true;
            consent.disabled = true;
            form.dataset.identitySaved = '1';
            delete form.dataset.dirty;
            submit.hidden = true;
            fields.hidden = true;
            submit.textContent = "Submitted";
            fields.disabled = true;
            doneText.textContent = body.message || 'Your details were stored. A COMPASS Adviser can now authorize release to the assigned Professional.';
            done.dataset.shown = '1';
            const dismiss = form.querySelector('[data-identity-dismiss]');
            if (dismiss) dismiss.textContent = 'Close';
            document.dispatchEvent(new Event('compass-identity-saved'));
        } catch (error) {
            result.textContent = 'We could not confirm the submission. Check your connection and referral status before retrying.';
            submit.disabled = false;
            submit.innerHTML = label;
        } finally {
            delete form.dataset.submitting;
        }
    });
})();
</script>
@endonce
