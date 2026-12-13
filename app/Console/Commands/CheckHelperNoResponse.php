<?php

namespace App\Console\Commands;

use App\Models\Helper;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use App\Models\VoiceCall;
use App\Services\SupportAudit;
use App\Services\VoiceCallService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckHelperNoResponse extends Command
{
    protected $signature = 'sessions:check-no-response';
    protected $description = 'Escalate active sessions where the Seeker has waited five minutes for a Helper reply';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(5);
        $escalated = 0;

        Session::where('session_status', Session::STATUS_ACTIVE)
            ->whereNull('no_response_escalated_at')
            ->whereNotNull('start_time')
            ->where('start_time', '<=', $cutoff)
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('last_helper_message_at')
                    ->orWhere('last_helper_message_at', '<=', $cutoff);
            })
            ->eachById(function (Session $session) use (&$escalated) {
                DB::transaction(function () use ($session, &$escalated) {
                    $session = Session::lockForUpdate()->findOrFail($session->id);
                    if (! $session->isActive() || $session->no_response_escalated_at) {
                        return;
                    }
                    // A Seeker who has left is not waiting on the Helper.
                    if (app(\App\Services\SessionReconnectionService::class)->seekerAway($session)) {
                        return;
                    }
                    // A live audio conversation is a response even when nobody types.
                    $connected = VoiceCall::where('session_id', $session->id)->where('status', 'connected')
                        ->whereNotNull('connected_at')->get();
                    if ($connected->contains(fn ($call) => ! app(VoiceCallService::class)->stale($call))) {
                        return;
                    }

                    $lastResponse = $session->last_helper_message_at ?? $session->start_time;
                    $lastAudio = VoiceCall::where('session_id', $session->id)->whereNotNull('connected_at')
                        ->orderByRaw('COALESCE(ended_at, connected_at) DESC')->first();
                    $audioAt = $lastAudio?->ended_at ?? $lastAudio?->connected_at;
                    if ($audioAt && $audioAt->gt($lastResponse)) {
                        $lastResponse = $audioAt;
                    }
                    // A Helper is only "not responding" when someone is waiting on them: either they have not
                    // replied at all since the session started, or the Seeker's latest message is unanswered.
                    // Two people pausing quietly, or a Seeker who has left, is not a Helper failure.
                    $responded = $session->last_helper_message_at || $audioAt;
                    $lastSeeker = Message::where('session_id', $session->id)->where('sender', 'seeker')->max('sent_datetime');
                    $lastSeeker = $lastSeeker ? \Illuminate\Support\Carbon::parse($lastSeeker) : null;
                    if (! $responded) {
                        $waitingSince = $session->start_time;
                    } elseif ($lastSeeker && $lastSeeker->gt($lastResponse)) {
                        $waitingSince = $lastSeeker;
                    } else {
                        return;
                    }
                    // Give a completed call the same response window as a message.
                    if ($waitingSince->gt(now()->subMinutes(5))) {
                        return;
                    }
                    $minutes = max(5, (int) $waitingSince->diffInMinutes(now()));

                    $session->update(['no_response_escalated_at' => now()]);

                    $adviserUserId = $session->helper?->adviser?->user_account_id;
                    $moderatorIds = User::where('role', 'moderator')->where('is_active', true)->pluck('id');

                    foreach ($adviserUserId ? [$adviserUserId] : [] as $userId) {
                        Notification::create([
                            'user_account_id' => $userId,
                            'title' => 'Helper not responding',
                            'message' => 'Session #' . $session->id . ': the Seeker has waited for a Helper reply for ' . $minutes . ' minutes when detected. Open the session for current status.',
                            'notification_type' => 'session',
                            'type_icon' => 'fa-comment-slash',
                            'link' => '/adviser/sessions/' . $session->id,
                        ]);
                    }

                    foreach ($moderatorIds as $moderatorUserId) {
                        Notification::create([
                            'user_account_id' => $moderatorUserId,
                            'title' => 'Helper not responding',
                            'message' => 'Session #' . $session->id . ': the Seeker has waited for a Helper reply for ' . $minutes . ' minutes when detected. Review the current connection before reassigning.',
                            'notification_type' => 'session',
                            'type_icon' => 'fa-comment-slash',
                            'link' => '/moderator/queue',
                        ]);
                    }

                    SupportAudit::record('helper_no_response_escalated', $session, [
                        'last_helper_message_at' => $session->last_helper_message_at,
                    ]);

                    $escalated++;
                });
            });

        $this->info("Escalated {$escalated} active session(s) with a helper no-response window.");

        return self::SUCCESS;
    }
}
