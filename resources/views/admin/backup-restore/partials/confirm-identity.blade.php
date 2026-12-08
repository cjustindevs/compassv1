{{-- Password and authenticator code, asked again before a backup leaves or replaces the data. --}}
<fieldset class="dialog-fieldset backup-identity">
    <legend>Confirm it's you</legend>
    <div class="form-grid {{ $needsCode ? 'form-grid-two' : '' }}">
        <label class="admin-field">
            <span>Your password</span>
            <input name="password" type="password" autocomplete="current-password" required>
            @error('password', $bag) <small class="field-validation">{{ $message }}</small> @enderror
        </label>
        @if ($needsCode)
            <label class="admin-field">
                <span>Authenticator code</span>
                <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" pattern="[0-9 ]*" required>
                @error('code', $bag) <small class="field-validation">{{ $message }}</small> @enderror
            </label>
        @endif
    </div>
</fieldset>
