{{-- Interactive self-help tool: start (how do you feel? + options) -> run -> done (how do you feel now?). Needs $format, $toolConfig, $resource. --}}
@php
    $kicker = ['breathing' => 'Breathing exercise', 'grounding' => 'Grounding · 5-4-3-2-1', 'relaxation' => 'Muscle relaxation', 'guided' => 'Guided practice'][$format];
    $feelings = ['Very tense', 'Tense', 'Okay', 'Calm', 'Very calm'];
    $isSeeker = auth()->user()?->role === 'seeker';
    $guidedTotal = $format === 'guided' ? (int) ceil(collect($toolConfig['cues'] ?? [])->sum('seconds') / 60) : null;
@endphp
<section class="tool" data-tool="{{ $format }}" aria-labelledby="toolTitle">
    <script type="application/json" data-tool-config>@json($toolConfig)</script>

    {{-- Start --}}
    <div class="tool-stage" data-stage="start" style="display:grid;gap:20px">
        <div class="tool-head">
            <div>
                <p class="tool-kicker">{{ $kicker }}</p>
                <p class="tool-title" id="toolTitle" role="heading" aria-level="2" data-focus>
                    @switch($format)
                        @case('breathing') Breathe with the circle @break
                        @case('grounding') Come back to the here and now @break
                        @case('relaxation') Tense, then let go @break
                        @default {{ $resource->title }}
                    @endswitch
                </p>
                <p class="tool-sub">
                    @switch($format)
                        @case('breathing') Pick a rhythm and a length. Breathe in as the circle grows and out as it shrinks. Stop whenever you like. @break
                        @case('grounding') Five quick rounds, one sense at a time. Type the things you notice, or just say them in your head. Nothing you type is saved. @break
                        @case('relaxation') {{ count($toolConfig['groups']) }} muscle groups. For each one, tense for {{ $toolConfig['tense'] }} seconds, then release for {{ $toolConfig['release'] }}. The timer moves on by itself. @break
                        @default About {{ $guidedTotal }} {{ $guidedTotal === 1 ? 'minute' : 'minutes' }}. Find a comfortable position; each step moves on by itself. Turn on the voice guide to listen with your eyes closed.
                    @endswitch
                </p>
            </div>
        </div>

        @if($format === 'breathing')
            <div>
                <p class="tool-label" id="patternLabel">Rhythm</p>
                <div class="tool-row" role="radiogroup" aria-labelledby="patternLabel">
                    @foreach($toolConfig['patterns'] as $pattern)
                        <label class="tool-pick"><input type="radio" name="pattern" value="{{ $pattern['key'] }}" @checked($pattern['key'] === $toolConfig['pattern'])><span>{{ $pattern['label'] }} <small>{{ $pattern['detail'] }}</small></span></label>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="tool-label" id="lengthLabel">Length</p>
                <div class="tool-row" role="radiogroup" aria-labelledby="lengthLabel">
                    @foreach($toolConfig['minutes'] as $minutes)
                        <label class="tool-pick"><input type="radio" name="minutes" value="{{ $minutes }}" @checked($minutes === 3)><span>{{ $minutes }} min</span></label>
                    @endforeach
                </div>
            </div>
        @endif

        <div>
            <p class="tool-label" id="feelBefore">How do you feel right now? <span class="tool-note" style="display:inline">(optional)</span></p>
            <div class="tool-feel" data-feel="before" role="group" aria-labelledby="feelBefore">
                @foreach($feelings as $i => $label)<button type="button" data-value="{{ $i + 1 }}" aria-pressed="false">{{ $label }}</button>@endforeach
            </div>
        </div>

        <div class="tool-actions">
            <button type="button" class="tool-btn tool-btn--go" data-start><x-ui-icon name="play" /> Start</button>
            <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-voice aria-pressed="false"><x-ui-icon name="microphone" /> Voice guide</button>
            <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-music aria-pressed="false" hidden><x-ui-icon name="play-circle" /> <span data-music-label>Calming music</span></button>
            @if($format === 'breathing')<button type="button" class="tool-btn tool-btn--soft tool-toggle" data-sound aria-pressed="false"><x-ui-icon name="bell" /> Soft tone</button>@endif
        </div>
        <label class="tool-voice-pick" data-voice-picker hidden>
            <span>Voice</span>
            <select data-voice-choice aria-label="Voice for the voice guide"></select>
        </label>
    </div>

    {{-- Run --}}
    <div class="tool-stage" data-stage="run" hidden style="display:grid;gap:18px">
        @if($format === 'breathing')
            <div class="br-stage" data-focus aria-live="polite">
                <div class="br-ring" aria-hidden="true"></div>
                <div class="br-circle" data-circle aria-hidden="true"></div>
                <div class="br-text"><span class="br-phase" data-phase>Breathe in</span><span class="br-count" data-count>4</span></div>
            </div>
            <p class="br-cycles" data-cycles>First breath</p>
            <div class="tool-bar" aria-hidden="true"><span data-bar></span></div>
            <div class="tool-meta"><span data-left></span><span>Breathe through your nose if you can</span></div>
            <div class="tool-actions" style="justify-content:center">
                <button type="button" class="tool-btn tool-btn--soft" data-pause>Pause</button>
                <button type="button" class="tool-btn tool-btn--quiet" data-stop>Finish</button>
                <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-music aria-pressed="false" hidden><x-ui-icon name="play-circle" /> <span data-music-label>Calming music</span></button>
            </div>
        @elseif($format === 'grounding')
            <ul class="gr-senses" data-senses aria-hidden="true"></ul>
            <div class="gr-card" data-focus aria-live="polite">
                <span class="gr-icon" data-icon data-sprite="{{ asset('images/compass-icons.svg') }}?v={{ filemtime(public_path('images/compass-icons.svg')) }}" aria-hidden="true"></span>
                <p class="gr-ask" data-ask></p>
                <p class="gr-hint" data-hint></p>
                <div class="gr-items" data-items></div>
            </div>
            <div class="tool-actions">
                <button type="button" class="tool-btn tool-btn--go" data-next>Next sense</button>
                <button type="button" class="tool-btn tool-btn--quiet" data-stop>Finish early</button>
                <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-voice aria-pressed="false"><x-ui-icon name="microphone" /> Voice guide</button>
            <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-music aria-pressed="false" hidden><x-ui-icon name="play-circle" /> <span data-music-label>Calming music</span></button>
            </div>
        @elseif($format === 'relaxation')
            <div class="rx-now" data-focus aria-live="polite">
                <div class="rx-dial" data-dial aria-hidden="true"><span><b data-num>5</b><small>seconds</small></span></div>
                <div>
                    <span class="rx-phase" data-phase>Tense</span>
                    <p class="rx-group" data-group></p>
                    <p class="rx-instr" data-instr></p>
                    <p class="rx-next" data-next-group></p>
                </div>
            </div>
            <ul class="rx-list" data-list aria-label="Muscle groups"></ul>
            <div class="tool-actions">
                <button type="button" class="tool-btn tool-btn--soft" data-pause>Pause</button>
                <button type="button" class="tool-btn tool-btn--soft" data-skip>Skip this group</button>
                <button type="button" class="tool-btn tool-btn--quiet" data-stop>Finish</button>
                <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-voice aria-pressed="false"><x-ui-icon name="microphone" /> Voice guide</button>
            <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-music aria-pressed="false" hidden><x-ui-icon name="play-circle" /> <span data-music-label>Calming music</span></button>
            </div>
        @else
            <div class="gd-card" data-focus aria-live="polite">
                <p class="gd-title" data-cue-title></p>
                <p class="gd-text" data-cue-text></p>
            </div>
            <div class="tool-bar" aria-hidden="true"><span data-bar></span></div>
            <div class="tool-meta"><span data-step></span><span data-left></span></div>
            <div class="tool-actions">
                <button type="button" class="tool-btn tool-btn--soft" data-pause>Pause</button>
                <button type="button" class="tool-btn tool-btn--soft" data-skip>Next</button>
                <button type="button" class="tool-btn tool-btn--quiet" data-stop>Finish</button>
                <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-voice aria-pressed="false"><x-ui-icon name="microphone" /> Voice guide</button>
            <button type="button" class="tool-btn tool-btn--soft tool-toggle" data-music aria-pressed="false" hidden><x-ui-icon name="play-circle" /> <span data-music-label>Calming music</span></button>
            </div>
        @endif
    </div>

    {{-- Done --}}
    <div class="tool-stage" data-stage="done" hidden style="display:grid;gap:18px">
        <div>
            <p class="tool-kicker">Well done</p>
            <p class="tool-title" role="heading" aria-level="2" data-focus>You took a moment for yourself.</p>
        </div>
        <div>
            <p class="tool-label" id="feelAfter">How do you feel now?</p>
            <div class="tool-feel" data-feel="after" role="group" aria-labelledby="feelAfter">
                @foreach($feelings as $i => $label)<button type="button" data-value="{{ $i + 1 }}" aria-pressed="false">{{ $label }}</button>@endforeach
            </div>
        </div>
        <p class="tool-result" data-result role="status" hidden></p>
        @if($format === 'guided' && ! empty($toolConfig['notes']))
            <ul class="gd-notes">
                @foreach($toolConfig['notes'] as $note)<li><b>{{ $note['title'] }}</b>{{ $note['text'] }}</li>@endforeach
            </ul>
        @endif
        <div class="tool-actions">
            <button type="button" class="tool-btn tool-btn--soft" data-again><x-ui-icon name="refresh" /> Do it again</button>
            @if($isSeeker)<a class="tool-btn tool-btn--soft" href="{{ route('seeker.journal', ['entry' => 'new']) }}"><x-ui-icon name="edit" /> Write in my Mood Journal</a>@endif
            <a class="tool-btn tool-btn--quiet" href="{{ route('selfhelp') }}">Back to Self-Help</a>
        </div>
    </div>
</section>
