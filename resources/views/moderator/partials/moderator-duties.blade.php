{{-- Moderator duty days (Dec 23), on the same Schedules page as Helper duty. Moderators set them; Advisers read them. --}}
@php
    $canEditDuties = auth()->user()->role === 'moderator';
    $from = \Illuminate\Support\Carbon::parse($date, 'Asia/Manila')->toDateString();
    $moderatorDuties = \App\Models\ModeratorDuty::with('moderator', 'cover')->whereDate('date', '>=', $from)->whereDate('date', '<=', \Illuminate\Support\Carbon::parse($from)->addDays(14)->toDateString())
        ->orderBy('date')->orderBy('shift_start')->get();
    $activeModerators = \App\Models\Moderator::whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('first_name')->get();
@endphp
<section class="duty-card schedule-section" id="moderator-duties" aria-labelledby="moderatorDutiesTitle">
    <header class="schedule-section-head"><h2 id="moderatorDutiesTitle">Moderator duty</h2><p>Moderator duty days from {{ \Illuminate\Support\Carbon::parse($from)->format('M j') }} for 14 days. During their duty, a Moderator answers their paired Helpers. If a Moderator is absent, a covering colleague or the Moderators on duty take their Helpers.</p></header>
    @if($canEditDuties)
        <form method="POST" action="{{ route('moderator.duties.store') }}" class="md-form">
            @csrf
            <label>Moderator<select name="moderator_id" required>@foreach($activeModerators as $option)<option value="{{ $option->id }}" @selected((string) old('moderator_id', auth()->user()->moderator?->id) === (string) $option->id)>{{ $option->full_name }}</option>@endforeach</select></label>
            <label>Date<input type="date" name="date" required min="{{ now('Asia/Manila')->toDateString() }}" value="{{ old('date', $from) }}"></label>
            <label>Starts<input type="time" name="shift_start" required value="{{ old('shift_start', '18:00') }}"></label>
            <label>Ends<input type="time" name="shift_end" required value="{{ old('shift_end', '23:00') }}"></label>
            <button type="submit" class="duty-button">Add Moderator duty</button>
        </form>
    @endif
    <div class="duty-table"><table>
        <thead><tr><th>Moderator</th><th>Date</th><th>Time</th><th>Status</th>@if($canEditDuties)<th>Action</th>@endif</tr></thead>
        <tbody>
        @forelse($moderatorDuties as $duty)
            <tr>
                <td><strong>{{ $duty->moderator?->full_name }}</strong></td>
                <td>{{ $duty->date->format('M j, Y') }}</td>
                <td>{{ $duty->label() }}</td>
                <td>@if($duty->status === \App\Models\ModeratorDuty::ABSENT)Absent{{ $duty->cover ? ' · covered by '.$duty->cover->full_name : ' · Helpers go to the Moderators on duty' }}@else Scheduled @endif</td>
                @if($canEditDuties)
                <td>
                    @if($duty->status !== \App\Models\ModeratorDuty::ABSENT)
                        <details><summary>Mark absent</summary>
                            <form method="POST" action="{{ route('moderator.duties.absent', $duty->id) }}" class="md-form">
                                @csrf
                                <label>Covering Moderator<select name="cover_moderator_id"><option value="">No cover: Moderators on duty take the Helpers</option>@foreach($activeModerators->where('id', '!=', $duty->moderator_id) as $option)<option value="{{ $option->id }}">{{ $option->full_name }}</option>@endforeach</select></label>
                                <label>Note <small>(optional)</small><input name="absence_note" maxlength="300"></label>
                                <button type="submit" class="duty-button">Mark absent</button>
                            </form>
                        </details>
                    @endif
                    <form method="POST" action="{{ route('moderator.duties.destroy', $duty->id) }}" data-confirm="Remove this duty?" data-confirm-text="Remove">@csrf<button type="submit" class="btn-outline">Remove</button></form>
                </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $canEditDuties ? 5 : 4 }}">No Moderator duty in these 14 days.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<style>.md-form{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:end;margin:0 0 14px}.md-form label{display:grid;gap:4px;font-weight:600;font-size:15px}.md-form :is(input,select){font:inherit;font-weight:400;min-height:44px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px}</style>
