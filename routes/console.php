<?php

use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Services\AdviserSupervisionMaintenance;
use App\Services\DutySchedulingService;
use App\Services\EmergencyReviewReminders;
use App\Services\EmergencyStaffNotifications;
use App\Services\HelperMatchingService;
use App\Services\HelperWorkflowMaintenance;
use App\Services\MeteredTurnService;
use App\Services\NotificationRetentionService;
use App\Services\QueueManagementService;
use App\Services\ReferralAppointmentService;
use App\Services\SessionDurationService;
use App\Services\SessionReconnectionService;
use App\Services\StaffMailService;
use App\Services\StaleQueueRequests;
use App\Services\SupportAudit;
use App\Services\VoiceConfiguration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('voice:prepare', function () {
    $availability = app(VoiceConfiguration::class)->availability();
    if (in_array($availability, ['disabled', 'configuration_missing', 'migration_missing'], true)) {
        $this->warn('Voice relay readiness: '.$availability.'. See docs/VOICE_CALL_SETUP.md.');
        $issues = app(VoiceConfiguration::class)->configurationIssues();
        if ($issues) {
            $this->warn('Check Render environment entries: '.implode(', ', $issues));
        }

        return 0;
    }
    if (! app(MeteredTurnService::class)->prepare()) {
        $this->error('Unable to prepare the voice relay. Check the free TURN account, quota and server settings.');

        return 1;
    }
    $this->info('Voice relay credentials prepared. Newly created credentials need two minutes to propagate.');
    $this->info('Voice signaling host: '.(app(VoiceConfiguration::class)->publicSocket()['host'] ?: 'current website').'.');

    return 0;
})->purpose('Prepare and rotate expiring TURN credentials without revealing secrets');

Artisan::command('voice:status', function () {
    $this->info('Voice relay readiness: '.app(VoiceConfiguration::class)->availability());
    $this->info('Voice signaling host: '.(app(VoiceConfiguration::class)->publicSocket()['host'] ?: 'current website').'.');
    $issues = app(VoiceConfiguration::class)->configurationIssues();
    if ($issues) {
        $this->warn('Check Render environment entries: '.implode(', ', $issues));
    }
})->purpose('Show voice availability without displaying credentials');

Schedule::command('voice:prepare')->everyFiveMinutes()->withoutOverlapping()
    ->when(fn () => app(VoiceConfiguration::class)->configured());

// Data retention rules (Admin > Data Retention): sensitive fields are blanked before rows are deleted.
Schedule::call(fn () => app(\App\Services\DataRetention::class)->run('voice_signals'))
    ->everyMinute()->name('purge-expired-voice-signals')->withoutOverlapping();

Schedule::call(fn () => app(StaffMailService::class)->deliver())->everyMinute()->name('deliver-staff-mail')->withoutOverlapping();
// System Health shows when background tasks last ran.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever(\App\Services\SystemHealthMonitor::SCHEDULER_KEY, now()->timestamp))->everyMinute()->name('system-health-heartbeat');
Schedule::call(fn () => app(DutySchedulingService::class)->remind())->hourly()->name('remind-helper-duty')->withoutOverlapping();

Schedule::call(fn () => app(StaleQueueRequests::class)->expire())
    ->everyMinute()->name('expire-stale-queue')->withoutOverlapping();
// An emergency referral the Seeker withdrew: remind the Moderators every 15 minutes until its safety review is recorded.
Schedule::call(fn () => app(\App\Services\ReferralWithdrawal::class)->remindPending())
    ->everyMinute()->name('remind-withdrawal-safety-review')->withoutOverlapping();

Schedule::call(fn () => app(\App\Services\DataRetention::class)->run('seeker_drafts'))
    ->hourly()->name('purge-expired-seeker-drafts')->withoutOverlapping();
Schedule::command('retention:run sign_in_sessions password_resets health_samples voice_recordings')->dailyAt('03:00')->withoutOverlapping();
// Availability figures on System Health: one check every 5 minutes.
Schedule::command('health:sample')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(fn () => app(QueueManagementService::class)->checkQueueAging())
    ->everyTwoMinutes();

Schedule::call(function () {
    Helper::where('availability', 'break')
        ->where('break_started_at', '<=', now()->subMinutes(\App\Support\ProgramRules::breakTimeoutMinutes()))
        ->get()
        ->each(function (Helper $helper) {
            $helper->setAvailability('unavailable', 'Auto-marked after break timeout');
            Log::info('Helper auto-marked unavailable after break timeout', ['helper_id' => $helper->id]);
        });
})->everyFiveMinutes();

Schedule::call(function () {
    Helper::where('current_shift_sessions', '>', 0)->update(['current_shift_sessions' => 0]);
    Log::info('Helper shift sessions reset');
})->dailyAt('00:00'); // duty hours are customizable up to midnight, so the per-shift count resets at the day boundary

Schedule::call(function () {
    Helper::where('current_shift_sessions', '>', 0)->update(['current_shift_sessions' => 0]);
    Log::info('Helper shift sessions reset at start of day');
})->dailyAt('06:00');

Schedule::call(function () {
    Session::where('session_status', Session::STATUS_COMPLETED)
        ->where('end_time', '<=', now()->subHours(48))
        ->where('seeker_evaluation_submitted', false)
        ->get()
        ->each(function (Session $session) {
            $session->update([
                'auto_completed' => true,
                'auto_completed_at' => now(),
            ]);

            Log::info('Session auto-completed', ['session_id' => $session->id]);
        });
})->daily();

Schedule::command('sessions:mark-abandoned')->hourly();
Schedule::command('identity-vault:purge-expired')->daily()->withoutOverlapping();
// Automatic encrypted backup to external storage; does nothing until BACKUP_DISK and BACKUP_ENCRYPTION_KEY are set.
Schedule::command('backups:run')->dailyAt('02:00')->withoutOverlapping(120);

Schedule::call(function () {
    Session::where('session_status', 'active')
        ->where('start_time', '<=', now()->subMinutes(\App\Support\ProgramRules::sessionMinutes()))
        ->eachById(fn ($session) => app(SessionDurationService::class)->expire($session));
})->everyMinute()->name('expire-chat-sessions')->withoutOverlapping();

Schedule::call(fn () => app(HelperMatchingService::class)->matchWaitingRequests())
    ->everyMinute()->name('match-waiting-seekers')->withoutOverlapping();

Schedule::call(function () {
    Session::where('session_status', 'active')->whereNull('warning_sent_at')->where('start_time', '<=', now()->subMinutes(max(1, \App\Support\ProgramRules::sessionMinutes() - 5)))->where('start_time', '>', now()->subMinutes(\App\Support\ProgramRules::sessionMinutes()))->eachById(function ($session) {
        DB::transaction(function () use ($session) {
            $session = Session::lockForUpdate()->findOrFail($session->id);
            if ($session->warning_sent_at || ! $session->isActive()) {
                return;
            }
            $session->update(['warning_sent_at' => now()]);
            foreach (array_filter([$session->seeker?->user_account_id, $session->helper?->user_account_id]) as $id) {
                Notification::withoutGlobalScopes()->firstOrCreate(['user_account_id'=>$id,'popup_event_key'=>'session-ending:'.$session->id],
                    ['title'=>'Five minutes remaining','message'=>'Please begin wrapping up. This session closes at the 90-minute limit.','notification_type'=>'session',
                        'link'=>$id===$session->helper?->user_account_id ? '/helper/cases/'.$session->id : '/seeker/requests/'.$session->id]);
            }
            SupportAudit::record('session_duration_warning', $session);
        });
    });
})->everyMinute()->name('warn-session-duration')->withoutOverlapping();

Schedule::call(fn () => app(HelperWorkflowMaintenance::class)->run())->everyMinute()->name('maintain-helper-workflow')->withoutOverlapping();

Schedule::command('sessions:check-no-response')->everyMinute()->withoutOverlapping();

Schedule::call(fn () => app(AdviserSupervisionMaintenance::class)->run())->hourly()->name('adviser-supervision-follow-up')->withoutOverlapping();

// Referral Aging: daily reminders for referrals waiting on staff past the turnaround period.
Schedule::call(fn () => app(\App\Services\ReferralAging::class)->run())->hourly()->name('referral-aging-reminders')->withoutOverlapping();
Schedule::call(fn () => app(ReferralAppointmentService::class)->sendReminders())->everyMinute()->name('referral-appointment-reminders')->withoutOverlapping();

Schedule::call(fn () => app(SessionReconnectionService::class)->detect())->everyMinute()->name('detect-helper-disconnections')->withoutOverlapping();
// Calls nobody is reporting in on any more are closed and their recordings finalized.
Schedule::call(fn () => app(\App\Services\VoiceCallService::class)->sweepStale())->everyMinute()->name('close-stalled-voice-calls')->withoutOverlapping();

Schedule::call(fn () => app(EmergencyReviewReminders::class)->run())->everyMinute()->name('emergency-review-reminders')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\UnassignedRequestReminders::class)->run())->everyMinute()->name('unassigned-request-reminders')->withoutOverlapping();

Schedule::call(fn () => app(NotificationRetentionService::class)->run())->daily()->name('auto-archive-read-notifications')->withoutOverlapping();

Artisan::command('emergencies:sync-notifications', function () {
    app(EmergencyStaffNotifications::class)->reconcileOpen();
    $this->info('Open emergency notifications synchronized for all active Advisers and Moderators.');
})->purpose('Deliver missing notices for open emergency cases without duplicating existing notices');

// Dec 23: Moderator-Helper pairings end at the semester end or when either account is deactivated.
Schedule::call(fn () => app(\App\Services\ModeratorPairings::class)->endStale())->dailyAt('00:10')->timezone('Asia/Manila')->name('end-stale-moderator-pairings')->withoutOverlapping();

// Dec 23: time out Helpers still timed in when their duty ends, and mark duties with no time in as Absent.
Schedule::call(fn () => app(\App\Services\HelperAttendanceService::class)->sweep())->everyFiveMinutes()->name('helper-attendance-sweep')->withoutOverlapping();

// Dec 23: a Seeker who does not answer is reminded daily, then the referral goes back to the Adviser; unanswered time requests expire.
Schedule::call(fn () => app(\App\Services\SeekerNoAnswer::class)->run())->hourly()->name('seeker-no-answer')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\AppointmentBooking::class)->expire())->everyFifteenMinutes()->name('expire-appointment-requests')->withoutOverlapping();
