<?php

/**
 * Panel, Dec 23: a real "two people press the same button at the same moment" check on PostgreSQL.
 *
 * Each scenario starts two separate PHP processes that wait for the same instant and then do the same action.
 * The check passes when exactly one action succeeds, the other person gets a plain message, and the database
 * holds exactly one result.
 *
 * Runs ONLY against an empty test database named "pgtest" on PostgreSQL (it rebuilds that database):
 *   DB_CONNECTION=pgsql DB_DATABASE=pgtest DB_PORT=55432 ... php tests/Race/two-at-once.php
 */

use App\Models\Adviser;
use App\Models\AppointmentRequest;
use App\Models\ConsentRecord;
use App\Models\Helper;
use App\Models\HelperAttendance;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperHelpRequest;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\ModeratorPairing;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\SessionTakeover;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'pgtest') {
    fwrite(STDERR, "Refusing to run: this check rebuilds the database, so it only runs on PostgreSQL with DB_DATABASE=pgtest.\n");
    exit(2);
}

$options = getopt('', ['worker:', 'who:', 'at:', 'ids:']);

/** The actions. Each returns a short success note or throws with the message the person would see. */
$actions = [
    'booking' => function (array $ids, int $who) {
        $referral = Referral::findOrFail($ids['referrals'][$who]);
        $seeker = User::findOrFail($ids['seekers'][$who]);
        app(App\Services\AppointmentBooking::class)->request($referral, $seeker, $ids['slot'], null);

        return 'asked for the time';
    },
    'help_answer' => function (array $ids, int $who) {
        app(App\Services\HelperHelpRequests::class)->answer(Session::findOrFail($ids['session']), User::findOrFail($ids['moderators'][$who]));

        return 'answered the request for help';
    },
    'takeover' => function (array $ids, int $who) {
        $moderator = User::findOrFail($ids['moderators'][$who]);
        Auth::setUser($moderator);
        app(App\Services\SessionTakeovers::class)->start(Session::findOrFail($ids['session']), $moderator, 'The Seeker needs a faster answer.');

        return 'took over the chat';
    },
    'pairing' => function (array $ids, int $who) {
        Auth::setUser(User::findOrFail($ids['actors'][$who]));
        app(App\Services\ModeratorPairings::class)->pair(Helper::findOrFail($ids['helper']), Moderator::findOrFail($ids['moderators'][$who]), '2nd semester 2026-2027', now('Asia/Manila')->addMonths(4)->toDateString());

        return 'paired the Helper';
    },
    'time_in' => function (array $ids, int $who) {
        Auth::setUser(User::findOrFail($ids['helper_user']));
        app(App\Services\HelperAttendanceService::class)->timeIn(Helper::findOrFail($ids['helper']));

        return 'timed in';
    },
    'close_review' => function (array $ids, int $who) {
        $adviser = User::findOrFail($ids['adviser_user']);
        Auth::setUser($adviser);
        app(App\Services\ReviewClosing::class)->close(SessionReport::findOrFail($ids['report']), $adviser, $who === 0 ? 'satisfactory' : 'needs_improvement', 'Closing comment from tab '.($who + 1).'.');

        return 'closed the review';
    },
    'accept_referral' => function (array $ids, int $who) {
        $user = User::findOrFail($ids['professional_user']);
        Auth::setUser($user);
        app(App\Services\ReferralManagementService::class)->acceptReferral(Referral::findOrFail($ids['referral']), $user->psychologyProfessional, [
            'starts_at' => now('Asia/Manila')->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i'), 'ends_at' => now('Asia/Manila')->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i'),
            'meeting_format' => 'video', 'meeting_details' => 'Link by email.']);

        return 'accepted the referral';
    },
    'verify_duty' => function (array $ids, int $who) {
        $moderator = User::findOrFail($ids['moderators'][$who]);
        Auth::setUser($moderator);
        app(App\Services\HelperAttendanceService::class)->verify(HelperAttendance::findOrFail($ids['record']), $moderator, null, null);

        return 'verified the duty';
    },
    'approve_or_cancel' => function (array $ids, int $who) {
        $request = AppointmentRequest::findOrFail($ids['request']);
        if ($who === 0) {
            $user = User::findOrFail($ids['professional_user']);
            Auth::setUser($user);
            app(App\Services\AppointmentBooking::class)->approve($request, $user, 'video', 'Link by email.');

            return 'the Professional approved the time';
        }
        app(App\Services\AppointmentBooking::class)->cancel($request, User::findOrFail($ids['seeker_user']));

        return 'the Seeker cancelled the request';
    },
];

if (isset($options['worker'])) {
    $ids = json_decode(base64_decode($options['ids']), true);
    $who = (int) $options['who'];
    // Wait for the agreed instant, so both processes act together.
    while (microtime(true) < (float) $options['at']) {
        usleep(500);
    }
    try {
        $note = $actions[$options['worker']]($ids, $who);
        echo json_encode(['ok' => true, 'message' => $note]), "\n";
    } catch (ValidationException $e) {
        echo json_encode(['ok' => false, 'message' => collect($e->errors())->flatten()->first()]), "\n";
    } catch (HttpException $e) {
        echo json_encode(['ok' => false, 'message' => $e->getMessage(), 'status' => $e->getStatusCode()]), "\n";
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'crash' => true, 'message' => get_class($e).': '.$e->getMessage()]), "\n";
    }
    exit(0);
}

// ---------------------------------------------------------------- set-up (parent process)
Artisan::call('migrate:fresh', ['--force' => true]);

$make = [
    'user' => fn (string $role) => User::factory()->create(['role' => $role, 'is_active' => true]),
];
$adviserUser = $make['user']('adviser');
$adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Lea', 'last_name' => 'Cruz', 'email' => $adviserUser->email]);
$helperUser = $make['user']('helper');
$helper = Helper::create(['user_account_id' => $helperUser->id, 'adviser_id' => $adviser->id, 'first_name' => 'Rina', 'last_name' => 'Helper', 'email' => $helperUser->email]);
$moderators = collect(['Nina', 'Omar'])->map(function ($first) use ($make) {
    $user = $make['user']('moderator');
    Moderator::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Mod', 'email' => $user->email, 'status' => 'available']);

    return $user;
});
$seekerSession = function (?Helper $helper, string $status = 'active') use ($make) {
    $user = $make['user']('seeker');
    $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Seeker'.$user->id, 'age' => 20, 'gender' => 'female']);

    return [$user, Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper?->id, 'risk_level' => 'low', 'session_type' => 'chat', 'session_status' => $status,
        'helper_accepted_at' => now()->subMinutes(20), 'start_time' => now()->subMinutes(20), 'created_date' => now()->subMinutes(25),
        'end_time' => $status === 'active' ? null : now()->subMinutes(5)])];
};
$proUser = $make['user']('professional');
$professional = PsychologyProfessional::create(['user_account_id' => $proUser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $proUser->email, 'is_available' => true,
    'weekly_availability' => collect(PsychologyProfessional::DAYS)->map(fn () => ['start' => '08:00', 'end' => '20:00'])->all()]);
$referralFor = function (User $seekerUser, Session $session, string $status) use ($professional, $adviser) {
    $referral = Referral::create(['session_id' => $session->id, 'professional_id' => $professional->id, 'adviser_id' => $adviser->id, 'approved_at' => now(),
        'help_seeker_consent' => true, 'status' => $status, 'referral_reason' => 'Ongoing worry', 'referral_date' => now()]);
    ConsentRecord::create(['seeker_id' => $session->seeker_id, 'referral_id' => $referral->id, 'document_type' => 'informed_consent', 'purpose' => 'referral',
        'version' => App\Services\ConsentService::VERSION, 'decision' => 'accepted', 'consent_given' => true, 'consent_date' => now()]);

    return $referral;
};

$scenarios = [];

// 1. Two Seekers ask for the same Professional time.
[$s1, $sess1] = $seekerSession(null, 'completed');
[$s2, $sess2] = $seekerSession(null, 'completed');
$r1 = $referralFor($s1, $sess1, Referral::STATUS_ACCEPTED);
$r2 = $referralFor($s2, $sess2, Referral::STATUS_ACCEPTED);
$slot = app(App\Services\AppointmentBooking::class)->openSlots($r1)->first()['starts_at']->format('Y-m-d H:i');
$scenarios['booking'] = ['Two Seekers ask for the same time with the same Professional', ['referrals' => [$r1->id, $r2->id], 'seekers' => [$s1->id, $s2->id], 'slot' => $slot],
    fn () => AppointmentRequest::whereIn('referral_id', [$r1->id, $r2->id])->where('status', AppointmentRequest::PENDING)->count()];

// 2. Two Moderators answer the same Ask Moderator for help.
[, $live] = $seekerSession($helper);
HelperHelpRequest::create(['session_id' => $live->id, 'helper_id' => $helper->id, 'status' => HelperHelpRequest::OPEN, 'active_session_id' => $live->id]);
$scenarios['help_answer'] = ['Two Moderators answer the same request for help', ['session' => $live->id, 'moderators' => $moderators->pluck('id')->all()],
    fn () => HelperHelpRequest::where('status', HelperHelpRequest::ANSWERED)->count()];

// 3. Two Moderators take over the same chat.
[, $live2] = $seekerSession($helper);
$scenarios['takeover'] = ['Two Moderators take over the same chat', ['session' => $live2->id, 'moderators' => $moderators->pluck('id')->all()],
    fn () => SessionTakeover::whereNotNull('active_session_id')->count()];

// 4. Two Moderators pair the same Helper with themselves.
$pairHelperUser = $make['user']('helper');
$pairHelper = Helper::create(['user_account_id' => $pairHelperUser->id, 'adviser_id' => $adviser->id, 'first_name' => 'Paolo', 'last_name' => 'Helper', 'email' => $pairHelperUser->email]);
$scenarios['pairing'] = ['Two Moderators pair the same Helper', ['helper' => $pairHelper->id, 'moderators' => Moderator::orderBy('id')->pluck('id')->all(), 'actors' => $moderators->pluck('id')->all()],
    fn () => ModeratorPairing::current()->where('helper_id', $pairHelper->id)->count()];

// 5. A Helper presses Time in on two devices.
$local = now('Asia/Manila');
HelperSchedule::create(['helper_id' => $helper->id, 'date' => $local->toDateString(), 'shift_start' => $local->copy()->subMinutes(5)->format('H:i'),
    'shift_end' => $local->copy()->addHours(2)->min($local->copy()->endOfDay())->format('H:i'), 'is_active' => true, 'created_by' => $adviserUser->id]);
$scenarios['time_in'] = ['A Helper times in on two devices at once', ['helper' => $helper->id, 'helper_user' => $helperUser->id],
    fn () => HelperAttendance::where('helper_id', $helper->id)->count()];

// 6. The Adviser closes the same review from two tabs.
[, $done] = $seekerSession($helper, 'completed');
$report = SessionReport::create(['session_id' => $done->id, 'session_summary' => 'Listened and planned next steps.', 'personal_reflection' => 'I summarised before advising.']);
HelperCompetencyHistory::forceCreate(['report_id' => $report->id, 'helper_id' => $helper->id, 'adviser_id' => $adviser->id, 'overall_score' => 4, 'competency_level' => 'proficient', 'evaluation_date' => now()]);
$scenarios['close_review'] = ['The Adviser closes the same review from two tabs', ['report' => $report->id, 'adviser_user' => $adviserUser->id],
    fn () => SessionReport::whereKey($report->id)->whereNotNull('review_closed_at')->count()];

// 7. A Professional accepts the same referral twice (double click).
[$s3, $sess3] = $seekerSession(null, 'completed');
$pending = $referralFor($s3, $sess3, Referral::STATUS_PENDING_PROFESSIONAL);
$scenarios['accept_referral'] = ['A Professional accepts the same referral twice', ['referral' => $pending->id, 'professional_user' => $proUser->id],
    fn () => ReferralAppointment::where('referral_id', $pending->id)->count()];

// 8. Two Moderators verify the same finished duty.
$yesterday = now('Asia/Manila')->subDay();
$duty = HelperSchedule::create(['helper_id' => $pairHelper->id, 'date' => $yesterday->toDateString(), 'shift_start' => '09:00', 'shift_end' => '12:00', 'is_active' => true, 'created_by' => $adviserUser->id]);
$record = HelperAttendance::create(['helper_id' => $pairHelper->id, 'helper_schedule_id' => $duty->id, 'time_in' => $yesterday->copy()->setTime(9, 0)->utc(), 'time_out' => $yesterday->copy()->setTime(12, 0)->utc(), 'minutes_late' => 0]);
$scenarios['verify_duty'] = ['Two Moderators verify the same duty', ['record' => $record->id, 'moderators' => $moderators->pluck('id')->all()],
    fn () => HelperAttendance::whereKey($record->id)->whereNotNull('verified_by')->count()];

// 9. The Professional approves a time while the Seeker cancels it.
[$s4, $sess4] = $seekerSession(null, 'completed');
$r4 = $referralFor($s4, $sess4, Referral::STATUS_ACCEPTED);
$timeRequest = app(App\Services\AppointmentBooking::class)->request($r4, $s4, app(App\Services\AppointmentBooking::class)->openSlots($r4)->last()['starts_at']->format('Y-m-d H:i'), null);
$scenarios['approve_or_cancel'] = ['The Professional approves a time while the Seeker cancels it', ['request' => $timeRequest->id, 'professional_user' => $proUser->id, 'seeker_user' => $s4->id],
    function () use ($timeRequest) {
        $status = $timeRequest->fresh()->status;
        $appointments = ReferralAppointment::where('referral_id', $timeRequest->referral_id)->where('status', 'scheduled')->count();

        // One answer is kept: approved with its appointment, or cancelled with none.
        return (int) (($status === AppointmentRequest::APPROVED && $appointments === 1) || ($status === AppointmentRequest::CANCELLED && $appointments === 0));
    }];

// ---------------------------------------------------------------- run
$php = PHP_BINARY;
$failed = 0;
echo "Two people at once (PostgreSQL, two separate processes)\n\n";
foreach ($scenarios as $key => [$title, $ids, $count]) {
    $at = sprintf('%.4f', microtime(true) + 3.0);
    $procs = [];
    foreach ([0, 1] as $who) {
        $cmd = [$php, __FILE__, '--worker='.$key, '--who='.$who, '--at='.$at, '--ids='.base64_encode(json_encode($ids))];
        $procs[$who] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$who]);
    }
    $results = [];
    foreach ($procs as $who => $proc) {
        $out = stream_get_contents($pipes[$who][1]);
        $err = stream_get_contents($pipes[$who][2]);
        proc_close($proc);
        $lines = array_values(array_filter(explode("\n", trim($out))));
        $results[$who] = json_decode(end($lines) ?: 'null', true) ?? ['ok' => false, 'crash' => true, 'message' => trim($err) ?: 'no output'];
    }
    $winners = collect($results)->where('ok', true)->count();
    $crashed = collect($results)->contains(fn ($r) => ! empty($r['crash']));
    $stored = $count();
    $pass = $winners === 1 && ! $crashed && $stored === 1;
    $failed += $pass ? 0 : 1;
    $loser = collect($results)->firstWhere('ok', false);
    printf("%s %s\n   first: %s\n   second: %s\n   stored: %d\n\n", $pass ? 'PASS' : 'FAIL', $title,
        collect($results)->firstWhere('ok', true)['message'] ?? '(none)', $loser['message'] ?? '(none)', $stored);
}
echo $failed ? "$failed scenario(s) failed.\n" : 'All '.count($scenarios)." scenarios passed: one action stands, the other person gets a plain message.\n";
exit($failed ? 1 : 0);
