{{-- Handoff brief for a replacement Helper. Expects $brief from SessionHandoffService::brief(). Never shows chat content. --}}
@once
<style>
.handoff-brief{border:1px solid #cce6d7;background:#f6fbf8;border-radius:12px;padding:0;margin:10px 12px;font:13px/1.55 Inter,system-ui,sans-serif;color:#1f2937}
.handoff-brief summary{cursor:pointer;padding:12px 16px;font-weight:700;color:#087642;list-style-position:inside}
.handoff-brief summary:focus-visible{outline:2px solid #087642;outline-offset:2px;border-radius:12px}
.handoff-body{padding:0 16px 14px;display:grid;gap:10px}
.handoff-tags{display:flex;flex-wrap:wrap;gap:6px}
.handoff-tags span{background:#fff;border:1px solid #d8e9df;border-radius:999px;padding:2px 10px;font-size:12px;font-weight:600}
.handoff-tags .is-alert{border-color:#f3b4b4;color:#b42318;background:#fff5f5}
.handoff-label{font-size:11px;font-weight:700;color:#6b7280;margin:0}
.handoff-body p{margin:0}
.handoff-history{margin:0;padding-left:18px}
</style>
@endonce
<details class="handoff-brief" {{ ($open ?? true) ? 'open' : '' }}>
    <summary>Handoff brief: this conversation started with another Helper</summary>
    <div class="handoff-body">
        <div class="handoff-tags">
            <span>{{ $brief['mode'] }}</span>
            <span class="{{ $brief['emergency'] ? 'is-alert' : '' }}">Risk: {{ $brief['risk'] }}</span>
            @if($brief['minutes_in'] !== null)<span>{{ $brief['minutes_in'] }} min in</span>@endif
            @if($brief['minutes_left'] !== null)<span>{{ $brief['minutes_left'] }} min left</span>@endif
            @if($brief['handovers'] > 1)<span>Handed over {{ $brief['handovers'] }} times</span>@endif
        </div>
        <p>The previous Helper lost their connection and the Seeker asked to continue with someone else. The earlier messages are private and not shared with you. The Seeker can still see them, so let them choose how much to repeat.</p>
        <div>
            <p class="handoff-label">Concern</p>
            <p><strong>{{ $brief['screening']['concern_category'] }}</strong></p>
        </div>
        <div>
            <p class="handoff-label">Screening</p>
            <p>{{ $brief['screening']['summary'] }}</p>
        </div>
        <div>
            <p class="handoff-label">In their words, when they asked for support</p>
            <p>{{ $brief['screening']['description'] ?: 'No description provided for this request.' }}</p>
        </div>
        <div>
            <p class="handoff-label">History with COMPASS</p>
            @if($brief['history']['total'] === 0)
                <p>No earlier sessions.</p>
            @else
                <p>{{ $brief['history']['total'] }} earlier {{ \Illuminate\Support\Str::plural('session', $brief['history']['total']) }}{{ $brief['history']['with_you'] ? ', '.$brief['history']['with_you'].' with you' : '' }}.</p>
                <ul class="handoff-history">
                    @foreach($brief['history']['sessions'] as $past)
                        <li>{{ $past['date']?->format('M j, Y') ?? 'Date unavailable' }}: {{ $past['concern'] }}, {{ strtolower($past['mode']) }}{{ $past['result'] ? ', '.strtolower($past['result']) : '' }}{{ $past['follow_up'] ? '. Follow-up: '.$past['follow_up'] : '' }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if($brief['emergency'])
            <p><strong>Emergency session.</strong> Follow the responsible Adviser's instructions and the emergency plan.</p>
        @endif
        <p class="handoff-label">Start by introducing yourself and asking what they would like to continue with.</p>
    </div>
</details>
