<?php

namespace App\Http\Controllers;

use App\Models\TrainingRecord;
use App\Services\TrainingRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Training Record Management: Helpers submit training they attended; their Adviser verifies it. */
class TrainingRecordController extends Controller
{
    public function store(Request $request, TrainingRecordService $records): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->is_active && $user->role === 'helper' && $user->helper, 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(TrainingRecord::TYPES))],
            'title' => 'required|string|max:160',
            'provider' => 'nullable|string|max:160',
            'completed_on' => 'required|date|before_or_equal:today|after_or_equal:2021-01-01',
            'hours' => 'required|numeric|min:0.5|max:200',
            'proof_note' => 'required|string|min:5|max:1000',
        ], [
            'completed_on.before_or_equal' => 'The date cannot be in the future.',
            'hours.min' => 'Enter at least half an hour.',
            'proof_note.required' => 'Describe your proof, for example the certificate or attendance record.',
        ]);
        $records->submit($user->helper, ['type' => $data['type'], 'title' => trim($data['title']), 'provider' => $data['provider'] ? trim($data['provider']) : null,
            'completed_on' => $data['completed_on'], 'hours' => round((float) $data['hours'] * 2) / 2, 'proof_note' => trim($data['proof_note'])]);

        return redirect()->to(route('helper.training').'#training-records')->with('success', 'Training record sent to your Adviser for verification.');
    }

    public function review(Request $request, TrainingRecord $record, TrainingRecordService $records): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->is_active && $user->role === 'adviser' && $user->adviser && $record->helper?->adviser_id === $user->adviser->id, 403);
        $data = $request->validate([
            'decision' => 'required|in:verified,rejected',
            'review_note' => 'nullable|required_if:decision,rejected|string|max:1000',
        ], ['review_note.required_if' => 'Say why the record is not verified.']);
        $records->review($record, $user, $data['decision'], $data['review_note'] ?? null);

        return redirect()->to(route('adviser.training').'#training-records')
            ->with('success', $data['decision'] === 'verified' ? 'Training record verified.' : 'Training record marked as not verified.');
    }
}
