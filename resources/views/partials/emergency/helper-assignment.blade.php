{{-- Helper assignment for an open emergency. Needs $case, $role, $current, $canAssign, $helpers, $helperChoices. --}}
        @if(!$current)<p class="ec-help">A newer emergency report replaced this one. Open the Active tab for the current case.</p>
        @elseif($case->helper_id)<p class="ec-help">A Helper is assigned. Their acceptance and progress show in the case overview.</p>
        @elseif($canAssign)
            <p class="ec-help">A Helper trained for emergencies can stay with the Seeker while the Adviser coordinates.</p>
            @if($helpers->isEmpty())<p class="ec-reason" role="status"><x-ui-icon name="circle-info" /> No Helper is free and trained for emergencies right now. Ask an Adviser to step in; you do not need to wait.</p>@endif
            <div class="ec-assign-actions">
            <button type="button" class="cm-button @if($helpers->isNotEmpty()) cm-primary @endif" data-dialog-open="emergency-assignment" @disabled($helpers->isEmpty())>Assign a Helper</button>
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
            <form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button @if($helpers->isEmpty()) cm-primary @endif" type="submit">Ask an Adviser to step in</button></form>
            </div>
        @else<p class="ec-help">There is no waiting request to assign a Helper to. Check the current state with the coordinating Adviser.</p>
            <div class="ec-assign-actions"><form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button" type="submit">Ask an Adviser to step in</button></form></div>
        @endif
