<?php

namespace App\Http\Controllers;

use App\Models\Helper;
use App\Models\HelperAttendance;
use App\Models\HelperCompetencyHistory;
use App\Models\Session;
use App\Models\TrainingRecord;
use App\Services\AdviserScope;
use App\Services\HelperAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Helper attendance and Helper progress (Dec 23). Moderators see every Helper and verify duties;
 * Advisers see their own Helpers, read-only.
 */
class StaffAttendanceController extends Controller
{
    private function helpers(Request $request): Collection
    {
        $user = $request->user();
        abort_unless($user?->is_active && in_array($user->role, ['moderator', 'adviser'], true), 403);
        $query = Helper::with('user')->orderBy('first_name')->orderBy('last_name');
        if ($user->role === 'adviser') {
            $query->where('adviser_id', app(AdviserScope::class)->actor($user)->id);
        } elseif ($request->input('helpers') === 'mine' && $user->moderator) {
            $query->whereIn('id', \App\Models\ModeratorPairing::current()->where('moderator_id', $user->moderator->id)->pluck('helper_id'));
        }

        return $query->get();
    }

    private function range(Request $request): array
    {
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'helper_id' => 'nullable|integer']);
        $to = $request->input('to', now('Asia/Manila')->toDateString());
        $from = $request->input('from', \Illuminate\Support\Carbon::parse($to)->subDays(13)->toDateString());

        return [$from, $to];
    }

    public function index(Request $request): \Illuminate\View\View|StreamedResponse
    {
        $helpers = $this->helpers($request);
        [$from, $to] = $this->range($request);
        $ids = $request->filled('helper_id') ? $helpers->pluck('id')->intersect([(int) $request->input('helper_id')]) : $helpers->pluck('id');
        $service = app(HelperAttendanceService::class);
        if ($request->input('export') === 'csv') {
            \App\Services\SupportAudit::record('helper_attendance_exported', $request->user(), ['from' => $from, 'to' => $to, 'rows' => $service->query($ids, $from, $to)->count()]);

            return response()->streamDownload(function () use ($service, $ids, $from, $to) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Helper', 'Duty date', 'Duty time', 'Time in', 'Time out', 'Remarks', 'Recorded time', 'Verified time', 'Verified by', 'Verification note']);
                foreach ($service->query($ids, $from, $to)->get() as $row) {
                    fputcsv($out, [$row->helper?->full_name, $row->schedule?->date?->format('Y-m-d'), $row->schedule?->shift_label,
                        $row->time_in?->copy()->timezone('Asia/Manila')->format('g:i A'), $row->time_out?->copy()->timezone('Asia/Manila')->format('g:i A'),
                        implode(', ', $row->remarks()), HelperAttendance::hoursLabel($row->workedMinutes()),
                        $row->verified_at ? HelperAttendance::hoursLabel($row->verified_minutes) : 'Not verified', $row->verifier?->moderator?->full_name ?? '', $row->verification_note ?? '']);
                }
                fclose($out);
            }, 'helper-attendance-'.$from.'-to-'.$to.'.csv', ['Content-Type' => 'text/csv']);
        }
        $records = $service->query($ids, $from, $to)->paginate(25)->withQueryString();
        $totals = $service->totals($ids, $from, $to);

        return view('staff.attendance', compact('helpers', 'records', 'totals', 'from', 'to'));
    }

    public function verify(Request $request, HelperAttendance $record): RedirectResponse
    {
        abort_unless($request->user()?->role === 'moderator', 403);
        $data = $request->validate(['verified_minutes' => 'nullable|integer|min:0|max:1440', 'verification_note' => 'nullable|string|max:300']);
        $record = app(HelperAttendanceService::class)->verify($record, $request->user(), isset($data['verified_minutes']) ? (int) $data['verified_minutes'] : null, $data['verification_note'] ?? null);

        return back()->with('success', 'Verified '.HelperAttendance::hoursLabel($record->verified_minutes).' for '.$record->helper->full_name.'.');
    }

    /** Helper progress: training, verified duty hours, attendance, sessions and evaluations, one row per Helper. */
    public function progress(Request $request): \Illuminate\View\View
    {
        $helpers = $this->helpers($request);
        $ids = $helpers->pluck('id');
        $semesterStart = now('Asia/Manila')->subMonths(6)->toDateString();
        $attendance = app(HelperAttendanceService::class)->totals($ids, $semesterStart, now('Asia/Manila')->toDateString());
        $training = TrainingRecord::whereIn('helper_id', $ids)->where('status', 'verified')->selectRaw('helper_id, SUM(hours) as hours, COUNT(*) as records')->groupBy('helper_id')->get()->keyBy('helper_id');
        $sessions = Session::whereIn('helper_id', $ids)->whereIn('session_status', [Session::STATUS_COMPLETED, Session::STATUS_EVALUATED])->selectRaw('helper_id, COUNT(*) as total')->groupBy('helper_id')->pluck('total', 'helper_id');
        $evaluations = HelperCompetencyHistory::whereIn('helper_id', $ids)->orderBy('evaluation_date')->orderBy('id')->get(['helper_id', 'overall_score', 'competency_level', 'evaluation_date'])->groupBy('helper_id');
        $pairedWith = \App\Models\ModeratorPairing::current()->with('moderator')->whereIn('helper_id', $ids)->get()->keyBy('helper_id');

        return view('staff.helper-progress', compact('helpers', 'attendance', 'training', 'sessions', 'evaluations', 'pairedWith', 'semesterStart'));
    }
}
