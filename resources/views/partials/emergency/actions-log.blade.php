    <section class="cm-card" aria-labelledby="ecLogTitle">
        <h2 id="ecLogTitle">Actions taken</h2>
        @if($actions->isEmpty())
            <p class="cm-muted">No actions recorded yet.@unless($terminal) After you call a hotline, check on the Helper or join the session, use <strong>Record an action</strong> so everyone on the case knows.@endunless</p>
        @else
            <ul class="ec-log">
                @foreach($actions as $entry)
                    <li>
                        <span class="ec-log-icon" aria-hidden="true"><x-ui-icon :name="$entry->action === \App\Models\EmergencyCoordinationAction::GUIDED ? 'send' : (str_starts_with($entry->action, 'called') ? 'phone' : 'check-circle')" size="16" /></span>
                        <span><strong>{{ $entry->label }}</strong>@if($entry->note)<span class="ec-log-note">{{ $entry->note }}</span>@endif<small>{{ $entry->actor_name }} · {{ $entry->created_at->timezone('Asia/Manila')->format('M d, g:i A') }}</small></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
