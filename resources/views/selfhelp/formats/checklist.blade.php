{{-- Checklist resource (for example Sleep Hygiene): ticks are saved. Needs $toolConfig, $resource, $progress, $companion. --}}
@php($ticked = collect($progress->checklist ?? []))
<section class="ck" data-checklist data-url="{{ route('selfhelp.checklist', $resource->id) }}" aria-labelledby="ckTitle">
    <div class="ck-top">
        <p id="ckTitle" role="heading" aria-level="2"><span data-count>0 done</span></p>
        <div class="tool-bar" aria-hidden="true"><span data-bar></span></div>
        <span class="tool-note">Your ticks are saved for next time.</span>
    </div>
    <div class="ck-groups">
        @foreach($toolConfig['groups'] as $g => $group)
            <fieldset class="ck-group" style="border:1px solid #e2e8e4">
                <legend class="sr-only">{{ $group['title'] }}</legend>
                <h3 aria-hidden="true">{{ $group['title'] }}</h3>
                @foreach($group['items'] as $i => $item)
                    @php($key = $g.'-'.$i)
                    <label class="ck-item"><input type="checkbox" data-key="{{ $key }}" @checked($ticked->contains($key))><span>{{ $item }}</span></label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
    @if($toolConfig['note'])<p class="tool-note" style="font-size:15px">{{ $toolConfig['note'] }}</p>@endif
    @if($companion)
        <div class="gd-try">
            <p><strong>Try this tonight</strong>{{ $companion->title }} · {{ $companion->duration }}</p>
            <a class="tool-btn tool-btn--soft" href="{{ route('selfhelp.show', $companion->id) }}">Start <x-ui-icon name="arrow-right" /></a>
        </div>
    @endif
</section>
