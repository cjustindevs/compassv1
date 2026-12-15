@php($since = \Illuminate\Support\Carbon::parse($case->triggered_at))
        <section class="cm-card" aria-labelledby="ecTimelineTitle">
            <h2 id="ecTimelineTitle">Response timeline</h2>
            <ol class="ec-timeline">
                @foreach($timeline as $step)
                    <li class="{{ $step['at'] ? 'is-done' : ($step['pending'] ? 'is-pending' : 'is-waiting') }}">
                        <span class="ec-dot" aria-hidden="true"></span>
                        <span class="ec-step">{{ $step['label'] }}</span>
                        <span class="ec-when">@if($step['at']){{ $step['at']->copy()->timezone('Asia/Manila')->format('M d, g:i A') }}@unless($loop->first) · {{ $since->diffForHumans($step['at'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }} {{ $step['at']->lt($since) ? 'before' : 'after' }} @endunless @elseif($step['pending']) In progress @else Not yet @endif</span>
                    </li>
                @endforeach
            </ol>
        </section>
