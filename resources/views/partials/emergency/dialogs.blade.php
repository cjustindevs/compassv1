{{-- Record an action, Guide the Helper and Message the coordinator dialogs. Include only while the case is open. --}}
<dialog id="ecRecord" class="workflow-dialog" aria-labelledby="ecRecordTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecRecordTitle">Record an action</h2><p>Everyone on this case sees it, and the coordinator is notified. Do not include the Seeker's personal or clinical details.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.record', [$case->source, $case->id]) }}" data-ec-choice-form>
        @csrf
        <input type="hidden" name="_ec_form" value="ecRecord">
        <div class="workflow-dialog__body">
            <fieldset class="ec-choices"><legend class="sr-only">What did you do?</legend>
                @foreach(\App\Models\EmergencyCoordinationAction::ACTIONS as $key => $label)
                    <label class="ec-choice"><input type="radio" name="action" value="{{ $key }}" required @checked(old('action') === $key)> <span><strong>{{ $label }}</strong></span></label>
                @endforeach
            </fieldset>
            <label class="ec-note"><span>Note <span class="cm-muted" data-ec-note-hint>(optional)</span></span><textarea name="note" rows="2" maxlength="300" data-ec-note-for="other" placeholder="For example: Campus security is on the way to the dormitory.">{{ old('_ec_form') === 'ecRecord' ? old('note') : '' }}</textarea></label>
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Record action</button></footer>
    </form>
</dialog>
@if($canGuide)
<dialog id="ecGuide" class="workflow-dialog" aria-labelledby="ecGuideTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecGuideTitle">Guide the Helper</h2><p>{{ trim($case->helper_first_name.' '.$case->helper_last_name) ?: 'The Helper' }} gets a notification in their session. The Seeker does not see it.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.guide', [$case->source, $case->id]) }}" data-ec-choice-form>
        @csrf
        <input type="hidden" name="_ec_form" value="ecGuide">
        <div class="workflow-dialog__body">
            <fieldset class="ec-choices"><legend class="sr-only">Guidance</legend>
                @foreach(\App\Models\EmergencyCoordinationAction::GUIDANCE as $key => $text)
                    <label class="ec-choice"><input type="radio" name="guidance" value="{{ $key }}" required @checked(old('guidance') === $key)> <span><strong>{{ $text ?? 'Write your own guidance' }}</strong></span></label>
                @endforeach
            </fieldset>
            <label class="ec-note" data-ec-own hidden><span>Your guidance</span><textarea name="note" rows="2" maxlength="300" data-ec-note-for="note" placeholder="For example: Keep the chat open; an Adviser is calling campus security.">{{ old('_ec_form') === 'ecGuide' ? old('note') : '' }}</textarea></label>
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Send to Helper</button></footer>
    </form>
</dialog>
@endif
@if($recipients->isNotEmpty())
<dialog id="ecMessage" class="workflow-dialog" aria-labelledby="ecMessageTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecMessageTitle">Message the coordinator</h2><p>Sends a notification to {{ $recipients->map->full_name->join(', ', ' and ') }}. Do not include the Seeker's personal or clinical details.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.message', [$case->source, $case->id]) }}" class="ec-message" data-ec-message>
        <div class="workflow-dialog__body">
            <input type="hidden" name="_ec_form" value="ecMessage">
            @csrf
            <fieldset>
                <legend class="sr-only">Message</legend>
                <label class="ec-choice"><input type="radio" name="kind" value="backup" @checked(old('kind', 'backup') === 'backup')> <span><strong>Offer backup</strong><small>Tell them you are available to help with this case.</small></span></label>
                <label class="ec-choice"><input type="radio" name="kind" value="update" @checked(old('kind') === 'update')> <span><strong>Ask for an update</strong><small>Ask for a short status update.</small></span></label>
                <label class="ec-choice"><input type="radio" name="kind" value="note" @checked(old('kind') === 'note')> <span><strong>Write a message</strong><small>Up to 300 characters.</small></span></label>
            </fieldset>
            <label class="ec-note" data-ec-note @if(old('kind') !== 'note') hidden @endif><span class="sr-only">Your message</span><textarea name="note" rows="3" maxlength="300" placeholder="For example: The Helper asked for guidance; I am staying on the chat.">{{ old('note') }}</textarea></label>
            @error('note')<p class="cm-error" role="alert">{{ $message }}</p>@enderror
            @error('kind')<p class="cm-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Send message</button></footer>
    </form>
</dialog>
@endif
