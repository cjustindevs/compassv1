{{-- Helper assignment for an open emergency. Needs $case, $role, $current, $canAssign, $helpers, $helperChoices. --}}
        @if(!$current)<p>This record has been superseded by a newer emergency report. Open the Active tab for the current incident.</p>
        @elseif($case->helper_id)<p>Helper assignment is recorded. Acceptance and support progress remain visible in the operational session list.</p>
        @elseif($canAssign)
            <p>Assign an eligible Helper for temporary peer support. Emergency coordination continues separately.</p>
            <button type="button" class="cm-button cm-primary" data-dialog-open="emergency-assignment">Assign Helper</button>
            <dialog id="emergency-assignment" class="workflow-dialog" aria-labelledby="assignment-title">
            <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="assignment-title">Assign Helper</h2><p>Readiness, duty, capacity and risk suitability are rechecked when you confirm.</p></div><button type="button" data-dialog-close aria-label="Close assignment">&times;</button></header>
            <form method="POST" data-helper-options="{{ route($role.'.emergency.helpers', [$case->source, $case->id]) }}" action="{{ route($role.'.emergency.assign', [$case->source, $case->id]) }}">
                @csrf
                <div class="workflow-dialog__body">
                <label>Find a Helper<input type="search" data-helper-search placeholder="Search eligible Helpers" autocomplete="off"></label>
                <div class="cm-field"><label for="emergencyHelper">Eligible Helper</label>
                <select name="helper_id" id="emergencyHelper" required><option value="">Select a Helper</option>
                    @foreach($helpers as $helper)<option value="{{ $helper['id'] }}">{{ $helper['label'] }}</option>@endforeach
                </select></div>
                <p data-helper-reason role="status">{{ $helperChoices['reason'] }}</p>
                @include('partials.helper-unavailable', ['choices'=>$helperChoices])
                </div>
                <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button class="cm-button cm-primary" type="submit" @disabled($helpers->isEmpty())>Confirm assignment</button></footer>
            </form>
            </dialog>
            @if($helpers->isEmpty())<p>No eligible Helper is available for assignment. Adviser coordination does not require waiting 15 minutes.</p>@endif
            <form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button cm-primary" type="submit">Request Adviser Escalation</button></form>
        @else<p>No queued assignment is actionable for this record. Review the current request state with the responsible Adviser.</p>
            <form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button" type="submit">Request Adviser Escalation</button></form>
        @endif
