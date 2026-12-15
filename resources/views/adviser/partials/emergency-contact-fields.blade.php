{{-- Fields of one emergency contact, used by "Add contact" and by each contact's in-place edit. --}}
<div class="erx-grid">
    <x-ui.field label="Agency name" :for="'agency'.$key">
        <input id="agency{{ $key }}" name="agency_name" value="{{ $value($hotline, 'agency_name') }}" required maxlength="255">
        @if($showErrors)@error('agency_name')<span class="erx-field-error" role="alert">{{ $message }}</span>@enderror @endif
    </x-ui.field>
    <x-ui.field label="Telephone number" :for="'hotline'.$key">
        <input id="hotline{{ $key }}" name="hotline" value="{{ $value($hotline, 'hotline') }}" required maxlength="50" inputmode="tel" placeholder="e.g. 1553 or 0917-899-8727">
        @if($showErrors)@error('hotline')<span class="erx-field-error" role="alert">{{ $message }}</span>@enderror @endif
    </x-ui.field>
    <x-ui.field label="Shown to" :for="'vis'.$key">
        <select id="vis{{ $key }}" name="visibility" data-control="select">
            <option value="public">Everyone</option>
            <option value="internal" @selected($value($hotline, 'visibility') === 'internal')>Staff only</option>
        </select>
    </x-ui.field>
    <x-ui.field label="Status" :for="'status'.$key">
        <select id="status{{ $key }}" name="status" data-control="select">
            <option value="active">Active</option>
            <option value="inactive" @selected($value($hotline, 'status') === 'inactive')>Inactive</option>
        </select>
    </x-ui.field>
    <x-ui.field label="Review due" :for="'review'.$key">
        <input id="review{{ $key }}" type="date" name="review_date" data-control="date" min="{{ \App\Rules\NotPastDate::min($reviewValue($hotline)) }}" value="{{ $reviewValue($hotline) }}">
        @if($showErrors)@error('review_date')<span class="erx-field-error" role="alert">{{ $message }}</span>@enderror @endif
    </x-ui.field>
    <x-ui.field label="Description" :for="'desc'.$key" class="erx-wide">
        <input id="desc{{ $key }}" name="description" value="{{ $value($hotline, 'description') }}" maxlength="1000" placeholder="What the line is for and when it is open">
        @if($showErrors)@error('description')<span class="erx-field-error" role="alert">{{ $message }}</span>@enderror @endif
    </x-ui.field>
</div>
