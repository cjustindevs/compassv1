{{-- Guide resource: In 30 seconds, quick self-check, sections, myth vs fact, try this now. Needs $guide, $sectionKey, $companion, $resource. --}}
<div class="gd" data-guide>
    @if($sectionKey === 'coping')
        <div class="gd-hotlines" role="note">
            <p>In danger right now? Call for help first. You do not have to wait.</p>
            <a href="tel:911"><x-ui-icon name="phone" /> Call 911</a>
            <a href="tel:1553"><x-ui-icon name="phone" /> NCMH 1553</a>
        </div>
    @endif

    <div class="gd-summary">
        <p>In 30 seconds</p>
        <p>{{ $guide['summary'] }}</p>
    </div>

    @if($guide['check'])
        <section class="gd-panel" data-selfcheck aria-labelledby="gdCheck">
            <h2 id="gdCheck">Quick self-check</h2>
            <p>Tick what feels true for you lately. Only you can see this, and it is not a diagnosis.</p>
            <div class="gd-check">
                @foreach($guide['check']['items'] as $item)
                    <label><input type="checkbox"><span>{{ $item }}</span></label>
                @endforeach
            </div>
            <div class="gd-tip" data-tip role="status" hidden>
                <strong data-tip-count></strong>
                {!! nl2br(e($guide['check']['tip'])) !!}
            </div>
        </section>
    @endif

    @if($guide['sections'])
        <div class="gd-sections">
            @foreach($guide['sections'] as $i => $section)
                <details class="gd-section" @if($i === 0) open @endif>
                    <summary>{{ $section['title'] ?: $resource->title }}</summary>
                    <div class="gd-section-body">
                        @foreach($section['paragraphs'] as $paragraph)<p>{!! nl2br(e($paragraph)) !!}</p>@endforeach
                        @if($section['items'])
                            @if($section['ordered'])<ol>@else<ul>@endif
                            @foreach($section['items'] as $item)<li>{{ $item }}</li>@endforeach
                            @if($section['ordered'])</ol>@else</ul>@endif
                        @endif
                    </div>
                </details>
            @endforeach
        </div>
    @endif

    @if($guide['myths'])
        <section aria-labelledby="gdMyths">
            <h2 id="gdMyths" class="section-heading">Myth or fact?</h2>
            <div class="gd-myths">
                @foreach($guide['myths'] as $myth)
                    <button type="button" class="gd-myth" data-myth="{{ $myth['myth'] }}" data-fact="{{ $myth['fact'] }}" aria-pressed="false" data-myth-card>
                        <span>Myth</span>
                        <p>{{ $myth['myth'] }}</p>
                        <small>Tap to see the fact</small>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    @if($companion)
        <div class="gd-try">
            <p><strong>Try this now</strong>{{ $companion->title }}@if($companion->duration) · {{ $companion->duration }}@endif</p>
            <a class="tool-btn tool-btn--soft" href="{{ route('selfhelp.show', $companion->id) }}">Start <x-ui-icon name="arrow-right" /></a>
        </div>
    @endif
</div>
