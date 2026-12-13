{{-- The Seeker's own earlier messages from before a Helper handoff. Expects $earlier (Message collection). --}}
@if($earlier->isNotEmpty())
<style>
.earlier-conversation{margin:10px 12px;border:1px solid #e5e7eb;border-radius:12px;background:#fafafa;font:13px/1.55 Inter,system-ui,sans-serif}
.earlier-conversation summary{cursor:pointer;padding:12px 16px;font-weight:700;color:#374151}
.earlier-conversation summary:focus-visible{outline:2px solid #087642;outline-offset:2px;border-radius:12px}
.earlier-list{list-style:none;margin:0;padding:0 16px 8px;display:grid;gap:8px;max-height:320px;overflow-y:auto}
.earlier-list li{max-width:85%;padding:8px 12px;border-radius:12px;background:#fff;border:1px solid #eceef1;white-space:pre-wrap;word-break:break-word}
.earlier-list li.is-mine{justify-self:end;background:#eef7f2;border-color:#d4eadc}
.earlier-list small{display:block;color:#6b7280;font-size:11px;margin-bottom:2px}
.earlier-divider{margin:0;padding:10px 16px 14px;color:#6b7280;font-size:12px;border-top:1px dashed #d1d5db}
</style>
<details class="earlier-conversation">
    <summary>Your earlier conversation ({{ $earlier->count() }} {{ \Illuminate\Support\Str::plural('message', $earlier->count()) }})</summary>
    <ul class="earlier-list">
        @foreach($earlier as $message)
            <li class="{{ $message->sender === 'seeker' ? 'is-mine' : '' }}"><small>{{ $message->sender === 'seeker' ? 'You' : 'Previous Helper' }}, {{ $message->time_formatted }}</small>{{ $message->message_text }}</li>
        @endforeach
    </ul>
    <p class="earlier-divider">Your new Helper can't see the messages above. Share as much or as little as you like.</p>
</details>
@endif
