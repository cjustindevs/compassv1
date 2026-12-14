<?php

namespace App\Http\Controllers;

use App\Models\Helper;
use App\Models\Notification;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\User;
use App\Services\HelperEligibilityService;
use App\Services\HelperMatchingService;
use App\Services\ModeratorEmergencyCases;
use App\Services\SupportAudit;
use App\Services\QueueHelperOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Operational coordination only: never exposes transcripts or screening answers. */
class EmergencyCoordinationController extends Controller
{
    private function incident(string $source, int $id, bool $history = false): object
    {
        abort_unless(auth()->user()?->is_active && in_array(auth()->user()->role, ['moderator', 'adviser'], true), 403);
        if (auth()->user()->role === 'adviser') app(\App\Services\AdviserScope::class)->actor();
        abort_unless(in_array($source, ['emergency_alerts', 'incident_reports'], true), 404);

        return app(ModeratorEmergencyCases::class)->query($history)->where('source', $source)->where('id', $id)->firstOrFail();
    }

    public function show(string $source, int $id)
    {
        $case = $this->incident($source, $id, true);
        $session = Session::find($case->session_id);
        $terminal = in_array($case->status, ModeratorEmergencyCases::TERMINAL, true) || $case->archived_at;
        $current = app(ModeratorEmergencyCases::class)->active()->where('source', $source)->where('id', $id)->exists();
        $canAssign = $current && ! $terminal && $session?->queue_request_id && ! $session->helper_id && $session->session_status === Session::STATUS_WAITING;
        $helperChoices = $canAssign ? app(QueueHelperOptions::class)->forSession($session, Helper::with('user', 'adviser.user')->orderBy('first_name')->get())
            : ['helpers'=>[], 'unavailable'=>[], 'reason'=>'No queued assignment is actionable. Ask the responsible Adviser to review the support request.'];
        $helpers = collect($helperChoices['helpers']);
        $timeline = $this->timeline($case);
        $hotlines = \App\Models\EmergencyResource::where('status', 'active')->whereNull('archived_at')->orderBy('agency_name')->limit(6)->get(['agency_name', 'hotline', 'description']);
        $watchUrl = $session && $session->isActive() && in_array($session->session_type, ['chat', 'voice'], true) && ! $session->is_test_record
            && app(\App\Services\VoiceSupervisionService::class)->canSupervise(auth()->user(), $session->loadMissing('helper'))
            ? route(auth()->user()->role.'.live.show', $session->id) : null;
        $recipients = $terminal ? collect() : $this->coordinators($case);

        return response()->view('emergency-coordination', compact('case', 'terminal', 'current', 'canAssign', 'helpers', 'helperChoices', 'timeline', 'hotlines', 'watchUrl', 'recipients'))->header('Cache-Control', 'private, no-store');
    }

    /** What has happened so far, in order, so anyone opening the case sees where it stands. */
    private function timeline(object $case): array
    {
        $at = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value) : null;
        $by = ['helper' => 'by the Helper', 'seeker' => 'by the Seeker', 'moderator' => 'by a Moderator', 'adviser' => 'by an Adviser'][$case->detected_by] ?? 'by automatic screening';
        $steps = [
            ['label' => 'Emergency raised '.$by, 'at' => $at($case->triggered_at)],
            ['label' => 'Coordinator notified', 'at' => $at($case->adviser_notified_at)],
            ['label' => 'Acknowledged by the coordinator', 'at' => $at($case->acknowledged_at)],
            ['label' => $case->helper_id && ! $case->helper_accepted_at ? 'Helper assigned, awaiting acceptance' : 'Helper accepted', 'at' => $at($case->helper_accepted_at), 'pending' => $case->helper_id && ! $case->helper_accepted_at],
            ['label' => 'Referred to a Professional', 'at' => $at($case->professional_referred_at ?? $case->escalated_at)],
            ['label' => 'Resolved', 'at' => $at($case->resolved_at)],
        ];

        return array_map(fn ($step) => $step + ['pending' => false], $steps);
    }

    /** The people responsible for the case (coordinator and primary Adviser), other than whoever is looking. */
    private function coordinators(object $case)
    {
        return \App\Models\Adviser::with('user')->whereIn('id', array_filter([(int) $case->adviser_id, (int) $case->primary_adviser_id]))->get()
            ->filter(fn ($adviser) => $adviser->user?->is_active && (int) $adviser->user_account_id !== (int) auth()->id())->values();
    }

    /** A short message to the case's coordinator and primary Adviser: offer backup, ask for an update, or a note. */
    public function message(Request $request, string $source, int $id)
    {
        $case = $this->incident($source, $id, true);
        abort_if(in_array($case->status, ModeratorEmergencyCases::TERMINAL, true) || $case->archived_at, 409, 'This emergency has concluded.');
        $data = $request->validate([
            'kind' => 'required|in:backup,update,note',
            'note' => 'nullable|required_if:kind,note|string|max:300',
        ], ['note.required_if' => 'Write your message.', 'note.max' => 'Keep the message to 300 characters.']);
        $recipients = $this->coordinators($case);
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['kind' => 'No coordinator is assigned yet. Use Request Adviser Escalation instead.']);
        }
        $sender = $request->user();
        $name = $sender->role === 'adviser' ? ($sender->adviser?->full_name ?? $sender->name) : ($sender->moderator?->full_name ?? $sender->name);
        $role = $sender->role === 'adviser' ? 'Adviser' : 'Moderator';
        [$title, $text] = match ($data['kind']) {
            'backup' => [$name.' can back you up', $name.' ('.$role.') is available to help with this emergency.'],
            'update' => [$name.' asked for an update', $name.' ('.$role.') asked for a short status update on this emergency.'],
            default => ['Message from '.$name, $name.' ('.$role.'): '.trim($data['note'])],
        };
        foreach ($recipients as $adviser) {
            Notification::create(['user_account_id' => $adviser->user_account_id, 'notification_type' => 'emergency',
                'emergency_alert_id' => $source === 'emergency_alerts' ? $id : null,
                'title' => 'Emergency #'.$id.': '.$title, 'message' => mb_substr($text, 0, 500),
                'link' => route('adviser.emergency.coordinate', [$source, $id], false)]);
        }
        SupportAudit::record('emergency_coordination_message_sent', Session::find($case->session_id) ?? $sender, ['source' => $source, 'incident_id' => $id, 'kind' => $data['kind'], 'recipients' => $recipients->pluck('user_account_id')->all()]);

        return back()->with('success', 'Message sent to '.$recipients->map->full_name->join(', ', ' and ').'.');
    }

    public function helperOptions(string $source, int $id)
    {
        $case = $this->incident($source, $id, true);
        $session = Session::find($case->session_id);
        $actionable = app(ModeratorEmergencyCases::class)->active()->where('source', $source)->where('id', $id)->exists()
            && $session?->queue_request_id && !$session->helper_id && $session->session_status === Session::STATUS_WAITING;
        $choices = $actionable ? app(QueueHelperOptions::class)->forSession($session, Helper::with('user', 'adviser.user')->get())
            : ['helpers'=>[], 'unavailable'=>[], 'reason'=>'The case changed or already has a Helper. Refresh to view the current assignment.'];

        return response()->json($choices)->header('Cache-Control', 'private, no-store');
    }

    public function assign(Request $request, string $source, int $id)
    {
        $case = $this->incident($source, $id);
        $data = $request->validate(['helper_id' => 'required|integer|exists:helpers,id']);
        $session = Session::findOrFail($case->session_id);
        abort_unless($session->queue_request_id, 409, 'This emergency has no pending support request. Coordinate with the Adviser.');
        DB::transaction(function () use ($source, $id, $session, $data) {
            // Same queue-first lock order as automatic matching.
            $queue = QueueRequest::lockForUpdate()->findOrFail($session->queue_request_id);
            DB::table($source)->where('id', $id)->lockForUpdate()->first();
            $case = $this->incident($source, $id);
            abort_if(in_array($case->status, ModeratorEmergencyCases::TERMINAL, true) || $case->archived_at, 409, 'This emergency has concluded.');
            $result = app(HelperMatchingService::class)->manualAssign($queue, (int) $data['helper_id'], false, false, 'emergency_coordination');
            if (! $result instanceof Session) {
                throw ValidationException::withMessages(['helper_id' => is_string($result) ? $result : 'The request changed. Refresh its assignment status.']);
            }
            SupportAudit::record('emergency_helper_assigned', $result, ['source' => $source, 'incident_id' => $id]);
        }, 3);

        return back()->with('success', 'Helper assigned. Awaiting Helper acceptance.');
    }

    public function escalate(string $source, int $id)
    {
        $this->incident($source, $id);
        DB::transaction(function () use ($source, $id) {
            DB::table($source)->where('id', $id)->lockForUpdate()->first();
            $case = $this->incident($source, $id);
            abort_if(in_array($case->status, ModeratorEmergencyCases::TERMINAL, true) || $case->archived_at, 409, 'This emergency has concluded.');
            $session = Session::findOrFail($case->session_id);
            abort_if($session->helper_id, 409, 'A Helper is already assigned. Refresh the emergency.');
            $coordinator = trim($case->adviser_first_name.' '.$case->adviser_last_name) ?: 'Awaiting assignment';
            foreach (User::where('role', 'adviser')->where('is_active', true)->get() as $user) {
                $assigned = (int)$case->adviser_id === (int)$user->adviser?->id;
                Notification::withoutGlobalScopes()->firstOrCreate([
                    'user_account_id' => $user->id, 'title' => $assigned ? 'Emergency needs your coordination' : 'Shared emergency coordination request',
                    'link' => route('adviser.emergency.coordinate', [$source, $id], false),
                ], ['notification_type' => 'emergency', 'emergency_alert_id' => $source === 'emergency_alerts' ? $id : null,
                    'message' => 'Coordinator: '.$coordinator.'. '.($assigned ? 'Review eligible Helpers and coordinate the next action.' : 'Shared awareness: coordinate with the responsible reviewer.'),
                    'popup_event_key' => 'emergency:coordination:'.$source.':'.$id.':'.($case->adviser_id ?? 'unassigned')]);
            }
            SupportAudit::record('emergency_coordination_requested', $session, ['source' => $source, 'incident_id' => $id]);
        }, 3);

        return back()->with('success', 'Advisers notified to coordinate emergency support.');
    }
}
