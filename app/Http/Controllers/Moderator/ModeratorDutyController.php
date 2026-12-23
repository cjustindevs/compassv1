<?php

namespace App\Http\Controllers\Moderator;

use App\Http\Controllers\Controller;
use App\Models\Moderator;
use App\Models\ModeratorDuty;
use App\Services\ModeratorDuties;
use App\Services\SupportAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Moderator duty days on the Schedules page (Dec 23): set by Moderators or Advisers; mark a colleague absent with a cover. */
class ModeratorDutyController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->is_active && in_array($request->user()->role, ['moderator', 'adviser'], true), 403);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'moderator_id' => 'required|integer|exists:moderators,id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'shift_start' => 'required|date_format:H:i',
            'shift_end' => 'required|date_format:H:i',
        ], ['date.after_or_equal' => 'Choose today or a later date.', 'shift_start.required' => 'Enter when the duty starts.', 'shift_end.required' => 'Enter when the duty ends.']);
        $duty = app(ModeratorDuties::class)->schedule(Moderator::with('user')->findOrFail($data['moderator_id']), $data['date'], $data['shift_start'], $data['shift_end']);

        return back()->with('success', 'Duty saved for '.$duty->moderator->full_name.' on '.$duty->date->format('M d, Y').', '.$duty->label().'.');
    }

    public function absent(Request $request, ModeratorDuty $duty): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['cover_moderator_id' => 'nullable|integer|exists:moderators,id', 'absence_note' => 'nullable|string|max:300']);
        $duty = app(ModeratorDuties::class)->markAbsent($duty, $data['cover_moderator_id'] ?? null, $data['absence_note'] ?? null);

        return back()->with('success', $duty->moderator->full_name.' is marked absent on '.$duty->date->format('M d, Y').'.'
            .($duty->cover ? ' '.$duty->cover->full_name.' covers their Helpers.' : ' Their Helpers go to the Moderators on duty.'));
    }

    public function destroy(Request $request, ModeratorDuty $duty): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_if($duty->date->lt(now('Asia/Manila')->startOfDay()), 422, 'Past duties are kept for the record.');
        SupportAudit::record('moderator_duty_removed', $duty, ['date' => $duty->date->toDateString()]);
        $duty->delete();

        return back()->with('success', 'Duty removed.');
    }
}
