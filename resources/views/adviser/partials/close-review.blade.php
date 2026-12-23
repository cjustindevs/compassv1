{{-- Panel, Dec 23: the Adviser's final button. Needs: $report. --}}
@php($closing = app(\App\Services\ReviewClosing::class))
@if($report->reviewClosed())
    <x-ui.card title="Review closed" class="mb-4" id="close-review">
        <p class="text-base"><x-ui.badge :tone="$report->review_result === 'satisfactory' ? 'green' : 'amber'">{{ $report->reviewResultLabel() }}</x-ui.badge>
            <span class="text-gray-600">Closed by {{ $report->reviewCloser?->name ?? 'an Adviser' }} on {{ $report->review_closed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT</span></p>
        <p class="ui-prose mt-2" style="white-space:pre-wrap">{{ $report->review_closing_comment }}</p>
        <p class="text-sm text-gray-500 mt-2">A closed review can no longer be corrected or evaluated again.</p>
    </x-ui.card>
@elseif($closing->canClose($report))
    <x-ui.card title="Close review" class="mb-4" id="close-review">
        <p class="text-sm text-gray-600">Give your final remark after reading the evaluation. Closing locks the documentation and the evaluation, and the Helper is told.</p>
        <form method="POST" action="{{ route('adviser.evaluate.close', $report->id) }}" class="grid gap-3 mt-3" data-confirm="Close this review?" data-confirm-message="The documentation and the evaluation can no longer be changed after this." data-confirm-text="Close review">
            @csrf
            <fieldset class="flex flex-wrap gap-3">
                <legend class="text-base font-semibold mb-1">Final remark</legend>
                @foreach(\App\Models\SessionReport::REVIEW_RESULTS as $value => $label)
                    <label class="inline-flex items-center gap-2 border rounded-lg px-4 py-2 text-base cursor-pointer" style="min-height:44px"><input type="radio" name="review_result" value="{{ $value }}" required @checked(old('review_result') === $value)> {{ $label }}</label>
                @endforeach
            </fieldset>
            @if(isset($errors) && $errors->has('review_result'))<p class="ui-field-error" role="alert">{{ $errors->first('review_result') }}</p>@endif
            <label class="grid gap-1 text-base font-semibold" for="review_closing_comment">Closing comment
                <textarea id="review_closing_comment" name="review_closing_comment" rows="3" required minlength="{{ \App\Services\ReviewClosing::COMMENT_MIN }}" maxlength="{{ \App\Services\ReviewClosing::COMMENT_MAX }}" class="form-input font-normal" data-char-counter placeholder="For example: You kept the Seeker safe and summarised their worries well. Next time, ask about support at home earlier.">{{ old('review_closing_comment') }}</textarea>
            </label>
            @if(isset($errors) && $errors->has('review_closing_comment'))<p class="ui-field-error" role="alert">{{ $errors->first('review_closing_comment') }}</p>@endif
            <div><button type="submit" class="btn-primary">Close review</button></div>
        </form>
    </x-ui.card>
@endif
