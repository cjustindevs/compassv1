{{--
    Sound choices for this device (saved in the browser, read by public/js/compass-sounds.js).
    Call sounds are shown only to the roles that take voice calls (Seekers and Helpers).
--}}
@props(['calls' => false])
@once
<style>
.sound-settings{margin-top:20px;padding-top:18px;border-top:1px solid var(--compass-border,#e3ebe6)}
.sound-settings h3{margin:0;font-size:16px;font-weight:650;color:var(--compass-text,#173a2b)}
.sound-settings>p{margin:4px 0 8px;font-size:13px;color:var(--compass-muted,#5d7368)}
.sound-settings .sound-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:12px 0;border-bottom:1px solid var(--compass-divider,#eef3f0)}
.sound-settings .sound-row:last-of-type{border-bottom:0}
.sound-settings .sound-row strong{display:block;font-size:14px;font-weight:600;color:var(--compass-text,#1f2937)}
.sound-settings .sound-row span.sound-desc{display:block;margin-top:2px;font-size:13px;color:var(--compass-muted,#6b7280)}
.sound-settings .sound-switch{position:relative;display:inline-flex;flex:none;width:46px;height:26px;cursor:pointer}
.sound-settings .sound-switch input{position:absolute;inset:0;z-index:1;width:100%;height:100%;margin:0;opacity:0;cursor:pointer}
.sound-settings .sound-switch span{position:absolute;inset:0;pointer-events:none;border-radius:999px;background:#cfd8d3;transition:background .15s}
.sound-settings .sound-switch span::after{content:'';position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.2);transition:transform .15s}
.sound-settings .sound-switch input:checked+span{background:#04a052}
.sound-settings .sound-switch input:checked+span::after{transform:translateX(20px)}
.sound-settings .sound-switch input:focus-visible+span{outline:2px solid #04a052;outline-offset:3px}
.sound-settings .sound-status{min-height:18px;margin:6px 0 0;font-size:12px;color:#027039}
@media(prefers-reduced-motion:reduce){.sound-settings .sound-switch span,.sound-settings .sound-switch span::after{transition:none}}
</style>
@endonce
<section {{ $attributes->class('sound-settings') }} aria-labelledby="sound-settings-title" data-sound-settings>
    <h3 id="sound-settings-title">Sounds</h3>
    <p>Saved on this device only, so a phone can stay quiet while a laptop still plays sounds.</p>
    <div class="sound-row">
        <div><strong id="sound-messages-label">Message and notification sounds</strong><span class="sound-desc">A soft chime for a new chat message or notification.</span></div>
        <label class="sound-switch"><input type="checkbox" role="switch" data-sound-setting="messages" aria-labelledby="sound-messages-label" checked><span aria-hidden="true"></span></label>
    </div>
    @if($calls)
    <div class="sound-row">
        <div><strong id="sound-calls-label">Call sounds</strong><span class="sound-desc">Ringtone for an incoming call, ringback while you call, and a tone when a call ends.</span></div>
        <label class="sound-switch"><input type="checkbox" role="switch" data-sound-setting="calls" aria-labelledby="sound-calls-label" checked><span aria-hidden="true"></span></label>
    </div>
    @endif
    <p class="sound-status" data-sound-status role="status"></p>
</section>
