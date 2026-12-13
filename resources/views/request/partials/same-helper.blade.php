{{-- Seekers who finished a session before can ask for the same Helper again. Matching tries that
     Helper first; if they are not available, another Helper is matched and sees this request in the brief. --}}
@php($previousHelper = app(\App\Services\SeekerHistoryService::class)->previousHelper(auth()->user()?->helpSeeker))
@if($previousHelper)
    <label class="flex items-start gap-2 text-sm mt-3 request-same-helper">
        <input type="checkbox" name="same_helper" value="1" @checked(old('same_helper', $draft?->payload['same_helper'] ?? false))>
        <span><strong>Talk with my previous Helper again, if they're available.</strong> If they aren't, another Helper is matched and can see how your earlier sessions went.</span>
    </label>
    @error('same_helper')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
@endif
