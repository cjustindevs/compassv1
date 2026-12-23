<?php

namespace App\Services;

use App\Models\Adviser;
use App\Models\AdviserFeedback;
use App\Models\AuditLog;
use App\Models\ConcernCategory;
use App\Models\ConsentRecord;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelperAttendance;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\HelpSeekerEvaluation;
use App\Models\Message;
use App\Models\Moderator;
use App\Models\ModeratorGuidanceNote;
use App\Models\ModeratorPairing;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\QueueRequest;
use App\Models\ReadinessCheck;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\ReferralCompletionReview;
use App\Models\ScreeningResponse;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\User;
use App\Models\VoiceCall;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A realistic, fictional history so COMPASS looks like it has been in use for about three months:
 * extra Seekers, finished chat and voice sessions with believable conversations, reports, ratings,
 * Adviser evaluations, referrals, resolved emergencies, Helper duty days and encrypted identity-vault
 * records. Nothing is open or upcoming, so no reminders, emails or queues are triggered.
 *
 * Every record ID is kept in one audit entry, so remove() takes the whole batch out again
 * (accounts are deactivated, not deleted). All people, names and contact details are fictional.
 */
class ShowcaseData
{
    public const BATCH = 'showcase-2026-12-v1';

    public const ACTION = 'showcase_data_imported';

    public const SESSIONS = 120;

    public const CANCELLED = 10;

    public const DAYS = 84;

    /** Recorded on its own, so a deployment that already has the batch still gets Paolo Reyes's team once. */
    public const TEAM_ACTION = 'showcase_team_imported';

    public const TEAM_SESSIONS = 45;

    /** Helpers supervised by Paolo Reyes: [email, first, last, competency level, focus areas]. Password Helper@123. */
    public const TEAM = [
        ['lea@compass.local', 'Lea', 'Fernandez', 4, 'Anxiety, Academic Stress, Self-Care'],
        ['josh@compass.local', 'Josh', 'Gonzales', 3, 'Relationships, Family Concerns, Peer Support'],
        ['riza@compass.local', 'Riza', 'Mercado', 4, 'Grief, Wellbeing, Mindfulness'],
    ];

    /** Recorded on its own, so a deployment that already has the batch still gets the report history once. */
    public const REPORTS_ACTION = 'showcase_reports_imported';

    /** Panel, Dec 23 practice records (attendance, pairings, fuller notes, closed reviews), added once. */
    public const PRACTICE_ACTION = 'showcase_practice_imported';

    /** Advisers who supervise no Helper get two, so their reports have data: adviser email => TEAM-style rows. Password Helper@123. */
    public const REPORT_TEAMS = [
        'camille@compass.local' => [
            ['nico@compass.local', 'Nico', 'Villanueva', 3, 'Academic Stress, Time Management'],
            ['ella@compass.local', 'Ella', 'Panganiban', 4, 'Anxiety, Family Concerns'],
        ],
        'miguel@compass.local' => [
            ['paul@compass.local', 'Paul', 'Soriano', 3, 'Relationships, Self-Esteem'],
            ['jade@compass.local', 'Jade', 'Robles', 4, 'Grief, Stress, Wellbeing'],
        ],
    ];

    public const REPORT_TEAM_SESSIONS = 18;

    /** Referrals every active Professional receives: [days ago the chat took place, status]. Three fall in the default 30-day view. */
    public const PROFESSIONAL_CASES = [
        [4, 'in_progress'], [9, 'completed'], [16, 'completed'], [22, 'in_progress'],
        [27, 'completed'], [41, 'completed'], [58, 'completed'], [76, 'completed'],
    ];

    /** Accounts added so every role has enough to try: [role, email, first, last, password]. */
    public const STAFF = [
        ['adviser', 'paolo@compass.local', 'Paolo', 'Reyes', 'Adviser@123'],
        ['moderator', 'bianca@compass.local', 'Bianca', 'Lim', 'Moderator@123'],
    ];

    /** Fictional Seekers: [first, last, alias, age, gender]. Password Seeker@123, demo domain. */
    public const SEEKERS = [
        ['Bea', 'Santos', 'GentleMeadow27', 19, 'female'], ['Carlo', 'Mendoza', 'SteadyPine41', 20, 'male'],
        ['Dana', 'Cruz', 'QuietHarbor08', 21, 'female'], ['Enzo', 'Garcia', 'BrightTrail52', 18, 'male'],
        ['Faith', 'Aquino', 'SoftLantern19', 22, 'female'], ['Gio', 'Ramos', 'CalmSummit33', 20, 'male'],
        ['Hannah', 'Bautista', 'KindWillow60', 19, 'female'], ['Ivan', 'Torres', 'StillRiver14', 23, 'male'],
        ['Janelle', 'Flores', 'WarmBreeze77', 20, 'female'], ['Kyle', 'Dizon', 'OpenSky45', 21, 'male'],
        ['Lara', 'Castillo', 'MorningDew29', 18, 'female'], ['Mico', 'Pascual', 'SilverCreek66', 22, 'male'],
        ['Nina', 'Valdez', 'HopefulBay11', 19, 'female'], ['Oscar', 'Salazar', 'BraveCedar38', 24, 'male'],
        ['Patricia', 'Navarro', 'TenderField53', 20, 'female'], ['Rey', 'Manalo', 'EasyTide21', 21, 'male'],
        ['Sam', 'Lopez', 'ClearStone90', 19, 'nonbinary'], ['Tricia', 'Domingo', 'SunlitGrove17', 22, 'female'],
        ['Uriel', 'Santiago', 'PatientOak48', 20, 'male'], ['Vina', 'Ocampo', 'GoldenReed25', 18, 'female'],
    ];

    private array $manifest = [];

    /** @var int[]|null Accounts created by earlier loads of this batch. */
    private ?array $earlierAccounts = null;

    private CarbonImmutable $now;

    /** The batch currently in place: its latest import, unless a removal was recorded after it (audit entries are append-only). */
    public function existing(): ?AuditLog
    {
        return $this->current(self::ACTION, 'showcase_data_removed');
    }

    /** Paolo Reyes's Helpers and their history, when in place. */
    public function teamExisting(): ?AuditLog
    {
        return $this->current(self::TEAM_ACTION, 'showcase_team_removed');
    }

    /** The report history for every Professional and for Advisers without Helpers, when in place. */
    public function reportsExisting(): ?AuditLog
    {
        return $this->current(self::REPORTS_ACTION, 'showcase_reports_removed');
    }

    /** Attendance, Moderator pairings, fuller notes and closed reviews, when in place. */
    public function practiceExisting(): ?AuditLog
    {
        return $this->current(self::PRACTICE_ACTION, 'showcase_practice_removed');
    }

    private function current(string $imported, string $removed): ?AuditLog
    {
        $row = AuditLog::whereIn('action', [$imported, $removed])->where('description', self::BATCH)->latest('id')->first();

        return $row?->action === $imported ? $row : null;
    }

    private function vaultIds(AuditLog $batch, string $action): array
    {
        return AuditLog::where('action', $action)->where('description', self::BATCH)->where('id', '>', $batch->id)
            ->latest('id')->first()?->metadata['vault_ids'] ?? [];
    }

    public function import(): array
    {
        $this->now = CarbonImmutable::now();
        mt_srand(20261213);

        $result = DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261213, 1)');
            }
            if ($batch = $this->existing()) {
                return ['created' => false, 'counts' => $batch->metadata['counts'] ?? []];
            }

            return Model::withoutEvents(function () {
                $this->accounts();
                $helpers = Helper::with('adviser')->whereNotNull('adviser_id')
                    ->whereHas('user', fn ($q) => $q->where('role', 'helper')->where('is_active', true))
                    ->whereHas('adviser.user', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
                $seekers = HelpSeeker::with('user')->whereHas('user', fn ($q) => $q->where('role', 'seeker')->where('is_active', true))->orderBy('id')->get();
                $professionals = PsychologyProfessional::whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
                $concerns = ConcernCategory::where('is_active', true)->orderBy('id')->get();
                if ($helpers->isEmpty() || $seekers->isEmpty() || $professionals->isEmpty() || $concerns->isEmpty()) {
                    throw new RuntimeException('Active Helpers with an Adviser, Seekers, Professionals and concern categories are required.');
                }
                $moderators = User::where('role', 'moderator')->where('is_active', true)->pluck('id');

                $this->sessions($helpers, $seekers, $professionals, $concerns, $moderators);
                $this->cancelledRequests($seekers, $concerns);
                $this->dutyDays($helpers);

                foreach ($helpers as $helper) {
                    $helper->syncSessionCounters();
                }
                $counts = array_map('count', $this->manifest);
                AuditLog::create(['action' => self::ACTION, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
                    'metadata' => ['batch' => self::BATCH, 'counts' => $counts, 'record_ids' => $this->manifest,
                        'notifications_sent' => false, 'source' => 'fictional showcase history']]);

                return ['created' => true, 'counts' => $counts];
            });
        }, 3);

        // The identity vault is a separate database, so it is filled after the main batch is saved.
        if ($result['created']) {
            $result['counts'] += $this->vault('showcase_vault_imported');
        }
        $result['team'] = $this->team();
        $result['reports'] = $this->reportHistory();
        $result['practice'] = $this->practice();

        return $result;
    }

    /**
     * Report history, added once: every active Professional receives PROFESSIONAL_CASES referrals (in progress and
     * completed), and each Adviser in REPORT_TEAMS who supervises no active Helper gets two Helpers with finished sessions.
     */
    public function reportHistory(): array
    {
        $this->now = CarbonImmutable::now();
        $this->manifest = [];
        $this->referred = [];
        mt_srand(20261216);

        $result = DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261213, 3)');
            }
            if ($batch = $this->reportsExisting()) {
                return ['created' => false, 'counts' => $batch->metadata['counts'] ?? []];
            }

            return Model::withoutEvents(function () {
                $seekers = HelpSeeker::with('user')->whereHas('user', fn ($q) => $q->where('role', 'seeker')->where('is_active', true))->orderBy('id')->get();
                $professionals = PsychologyProfessional::whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
                $concerns = ConcernCategory::where('is_active', true)->orderBy('id')->get();
                $moderators = User::where('role', 'moderator')->where('is_active', true)->pluck('id');
                if ($seekers->isEmpty() || $professionals->isEmpty() || $concerns->isEmpty()) {
                    return ['created' => false, 'counts' => []];
                }
                $base = 41101;
                foreach (self::REPORT_TEAMS as $email => $members) {
                    $adviser = Adviser::with('user')->whereHas('user', fn ($q) => $q->where('email', $email)->where('role', 'adviser')->where('is_active', true))->first();
                    if (! $adviser || $adviser->helpers()->whereHas('user', fn ($q) => $q->where('is_active', true))->exists()) {
                        continue;
                    }
                    $helpers = $this->teamAccounts($adviser, $members, $base);
                    $base += count($members);
                    if ($helpers->isNotEmpty()) {
                        $this->sessions($helpers, $seekers, $professionals, $concerns, $moderators, self::REPORT_TEAM_SESSIONS);
                    }
                }
                // Duty days only for the new Helpers' sessions; the referral sessions below reuse Helpers who already have them.
                $this->dutyDays(Helper::whereIn('email', collect(self::REPORT_TEAMS)->flatten(1)->pluck(0))->get());
                $helpers = Helper::with('adviser')->whereNotNull('adviser_id')->where('verification_status', 'verified')
                    ->whereHas('user', fn ($q) => $q->where('role', 'helper')->where('is_active', true))
                    ->whereHas('adviser.user', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
                if ($helpers->isEmpty()) {
                    return ['created' => false, 'counts' => []];
                }
                foreach ($professionals as $professional) {
                    $this->sessions($helpers, $seekers, $professionals, $concerns, $moderators, count(self::PROFESSIONAL_CASES),
                        ['professional' => $professional, 'cases' => self::PROFESSIONAL_CASES]);
                }
                foreach ($helpers as $helper) {
                    $helper->syncSessionCounters();
                }
                $counts = array_map('count', $this->manifest);
                AuditLog::create(['action' => self::REPORTS_ACTION, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
                    'metadata' => ['batch' => self::BATCH, 'counts' => $counts, 'record_ids' => $this->manifest,
                        'notifications_sent' => false, 'source' => 'fictional showcase history']]);

                return ['created' => true, 'counts' => $counts];
            });
        }, 3);

        if ($result['created']) {
            $result['counts'] += $this->vault('showcase_reports_vault_imported');
        }

        return $result;
    }

    /**
     * Paolo Reyes (the showcase Adviser) gets three fictional Helpers with a finished history, so his
     * Helper list and Performance Analytics have data. Runs once, and only while he supervises no active Helper.
     */
    public function team(): array
    {
        $this->now = CarbonImmutable::now();
        $this->manifest = [];
        $this->referred = [];
        mt_srand(20261215);

        $result = DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261213, 2)');
            }
            if ($batch = $this->teamExisting()) {
                return ['created' => false, 'counts' => $batch->metadata['counts'] ?? []];
            }
            $adviser = Adviser::with('user')->whereHas('user', fn ($q) => $q->where('email', self::STAFF[0][1])->where('role', 'adviser')->where('is_active', true))->first();
            if (! $adviser || $adviser->helpers()->whereHas('user', fn ($q) => $q->where('is_active', true))->exists()) {
                return ['created' => false, 'counts' => []];
            }

            return Model::withoutEvents(function () use ($adviser) {
                $helpers = $this->teamAccounts($adviser, self::TEAM, 41001);
                $seekers = HelpSeeker::with('user')->whereHas('user', fn ($q) => $q->where('role', 'seeker')->where('is_active', true))->orderBy('id')->get();
                $professionals = PsychologyProfessional::whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
                $concerns = ConcernCategory::where('is_active', true)->orderBy('id')->get();
                if ($helpers->isEmpty() || $seekers->isEmpty() || $professionals->isEmpty() || $concerns->isEmpty()) {
                    throw new RuntimeException('Paolo Reyes\'s Helpers, active Seekers, Professionals and concern categories are required.');
                }
                $moderators = User::where('role', 'moderator')->where('is_active', true)->pluck('id');

                $this->sessions($helpers, $seekers, $professionals, $concerns, $moderators, self::TEAM_SESSIONS);
                $this->dutyDays($helpers);
                foreach ($helpers as $helper) {
                    $helper->syncSessionCounters();
                }
                $counts = array_map('count', $this->manifest);
                AuditLog::create(['action' => self::TEAM_ACTION, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
                    'metadata' => ['batch' => self::BATCH, 'adviser_id' => $adviser->id, 'counts' => $counts, 'record_ids' => $this->manifest,
                        'notifications_sent' => false, 'source' => 'fictional showcase history']]);

                return ['created' => true, 'counts' => $counts];
            });
        }, 3);

        if ($result['created']) {
            $result['counts'] += $this->vault('showcase_team_vault_imported');
        }

        return $result;
    }

    /** A team's accounts: new ones are created verified and supervised by the Adviser; ones an earlier load created are switched back on. */
    private function teamAccounts(Adviser $adviser, array $members, int $studentBase)
    {
        foreach ($members as $i => [$email, $first, $last, $level, $areas]) {
            if ($this->reuse($email, 'Helper@123')) {
                continue;
            }
            $joined = $this->now->subDays(self::DAYS + 10);
            $user = $this->put(User::class, ['name' => "$first $last", 'email' => $email, 'password' => Hash::make('Helper@123'), 'role' => 'helper',
                'is_active' => true, 'email_verified_at' => $joined, 'approval_status' => 'approved', 'approved_at' => $joined], $joined);
            $this->put(Helper::class, ['user_account_id' => $user->id, 'adviser_id' => $adviser->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email,
                'student_id' => '2023-'.sprintf('%05d', $studentBase + $i), 'status' => 'offline', 'competency_level' => $level, 'max_concurrent_sessions' => 2,
                'specializations' => $areas, 'bio' => 'Peer helper dedicated to active listening, empathy, and compassionate support.', 'preferred_language' => 'English',
                'verification_status' => 'verified', 'verified_at' => $joined, 'verified_by' => $adviser->user_account_id, 'training_verified' => true,
                'qualification_evidence' => 'Completed the COMPASS peer helper training.'], $joined);
        }

        return Helper::with('adviser')->where('adviser_id', $adviser->id)->whereIn('email', array_column($members, 0))
            ->whereHas('user', fn ($q) => $q->where('role', 'helper')->where('is_active', true))->orderBy('id')->get();
    }

    /**
     * Panel, Dec 23, added once on top of the history: time in and time out for every finished showcase duty (mostly
     * on time, some Late, a few Left early, a few Absent days), verified by a Moderator except the last few days;
     * current-semester Moderator pairings (at most 10 Helpers each) with a private guidance note; observations and
     * reflections in full sentences that meet the documentation limits; and closed reviews on most evaluated sessions.
     */
    public function practice(): array
    {
        $this->now = CarbonImmutable::now();
        $this->manifest = [];
        mt_srand(20261223);

        return DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261213, 4)');
            }
            if ($batch = $this->practiceExisting()) {
                return ['created' => false, 'counts' => $batch->metadata['counts'] ?? []];
            }
            $batches = array_filter([$this->existing(), $this->teamExisting(), $this->reportsExisting()]);
            $ids = fn (string $table) => collect($batches)->flatMap(fn (AuditLog $b) => $b->metadata['record_ids'][$table] ?? [])->unique()->values()->all();
            $moderators = Moderator::with('user')->whereHas('user', fn ($q) => $q->where('role', 'moderator')->where('is_active', true))->orderBy('id')->get();
            if (! $batches || $moderators->isEmpty()) {
                return ['created' => false, 'counts' => []];
            }

            return Model::withoutEvents(function () use ($ids, $moderators) {
                $paired = $this->pairings($moderators, Helper::whereHas('user', fn ($q) => $q->where('role', 'helper')->where('is_active', true))
                    ->where('verification_status', 'verified')->orderBy('id')->get());
                $this->attendance(HelperSchedule::with('helper')->whereIn('id', $ids('helper_schedules'))->orderBy('date')->get(), $moderators, $paired);
                $fuller = $this->fullerNotes($ids('session_reports'));
                $closed = $this->closeReviews($ids('session_reports'));
                $counts = array_map('count', $this->manifest) + ['session_reports_filled' => $fuller, 'reviews_closed' => $closed];
                AuditLog::create(['action' => self::PRACTICE_ACTION, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
                    'metadata' => ['batch' => self::BATCH, 'counts' => $counts, 'record_ids' => $this->manifest,
                        'notifications_sent' => false, 'source' => 'fictional showcase history']]);

                return ['created' => true, 'counts' => $counts];
            });
        }, 3);
    }

    /** The semester now, as a Moderator would name it, with its dates. @return array{0: string, 1: string, 2: string} */
    private function semester(): array
    {
        $today = $this->now->setTimezone('Asia/Manila');
        $y = (int) $today->format('Y');
        [$name, $start, $end] = match (true) {
            $today->month >= 8 => ['1st Semester '.$y.'–'.($y + 1), "$y-08-01", ($y + 1).'-01-15'],
            $today->month <= 5 && ! ($today->month === 1 && $today->day <= 15) => ['2nd Semester '.($y - 1).'–'.$y, "$y-01-16", "$y-05-31"],
            $today->month === 1 => ['1st Semester '.($y - 1).'–'.$y, ($y - 1).'-08-01', "$y-01-15"],
            default => ['Midyear '.$y, "$y-06-01", "$y-07-31"],
        };
        $configured = config('analytics.semester_end');
        if ($configured && CarbonImmutable::parse($configured)->isFuture()) {
            $end = CarbonImmutable::parse($configured)->toDateString();
        }

        return [$name, config('analytics.semester_start') ?: $start, $end];
    }

    /** Pair Helpers who have no Moderator yet, spreading them over the Moderators (at most MAX_HELPERS each). @return array<int, int> helper id => moderator user id */
    private function pairings($moderators, $helpers): array
    {
        [$semester, $starts, $ends] = $this->semester();
        $load = ModeratorPairing::current()->selectRaw('moderator_id, COUNT(*) as n')->groupBy('moderator_id')->pluck('n', 'moderator_id')->map(fn ($n) => (int) $n)->all();
        $current = ModeratorPairing::current()->pluck('moderator_id', 'helper_id')->all();
        $byId = $moderators->keyBy('id');
        $paired = collect($current)->map(fn ($moderatorId) => $byId[$moderatorId]?->user_account_id)->filter()->all();
        foreach ($helpers as $helper) {
            if (isset($current[$helper->id])) {
                continue;
            }
            $moderator = $moderators->filter(fn ($m) => ($load[$m->id] ?? 0) < ModeratorPairing::MAX_HELPERS)->sortBy(fn ($m) => [$load[$m->id] ?? 0, $m->id])->first();
            if (! $moderator) {
                break;
            }
            $at = CarbonImmutable::parse($starts, 'Asia/Manila')->addDays(mt_rand(0, 6))->setTime(9, 0)->utc();
            $at = $at->isFuture() ? $this->now->subDay() : $at;
            $this->put(ModeratorPairing::class, ['moderator_id' => $moderator->id, 'helper_id' => $helper->id, 'semester' => $semester,
                'starts_on' => $at->setTimezone('Asia/Manila')->toDateString(), 'ends_on' => $ends, 'active_helper_id' => $helper->id,
                'created_by' => $moderator->user_account_id], $at);
            $note = $this->put(ModeratorGuidanceNote::class, ['moderator_id' => $moderator->id, 'helper_id' => $helper->id,
                'body' => self::GUIDANCE[mt_rand(0, count(self::GUIDANCE) - 1)]], $at->addDays(mt_rand(7, 30))->min($this->now));
            $load[$moderator->id] = ($load[$moderator->id] ?? 0) + 1;
            $paired[$helper->id] = $moderator->user_account_id;
        }

        return $paired;
    }

    /** Time in and time out for each finished duty, plus a few Absent days; verified by a Moderator except the last 3 days. */
    private function attendance($schedules, $moderators, array $paired): void
    {
        $taken = HelperAttendance::whereIn('helper_schedule_id', $schedules->pluck('id'))->pluck('helper_schedule_id')->flip();
        $today = $this->now->setTimezone('Asia/Manila')->toDateString();
        $verifier = fn (int $helperId) => $paired[$helperId] ?? $moderators[mt_rand(0, $moderators->count() - 1)]->user_account_id;
        foreach ($schedules as $duty) {
            if ($taken->has($duty->id) || $duty->date->format('Y-m-d') >= $today) {
                continue;
            }
            [$start, $end] = HelperAttendance::shiftWindow($duty);
            $start = CarbonImmutable::instance($start);
            $end = CarbonImmutable::instance($end);
            $roll = mt_rand(1, 100);
            $in = $roll <= 9 ? $start->addMinutes(mt_rand(16, 38)) : $start->subMinutes(mt_rand(0, 25))->addMinutes(mt_rand(0, 1) * mt_rand(1, 10));
            $leftEarly = $roll > 9 && $roll <= 13;
            $auto = ! $leftEarly && mt_rand(1, 100) <= 12;
            $out = $leftEarly ? $end->subMinutes(mt_rand(25, 70)) : ($auto ? $end : $end->subMinutes(mt_rand(0, 4)));
            $this->attend($duty->helper_id, $duty->id, $start, $end, $in, $out, $leftEarly, $auto, false, $verifier($duty->helper_id));
        }
        // A few Helpers missed one duty with no time in.
        foreach ($schedules->pluck('helper')->filter()->unique('id') as $helper) {
            if (mt_rand(1, 100) > 30) {
                continue;
            }
            $day = $this->now->setTimezone('Asia/Manila')->subDays(mt_rand(6, 60))->toDateString();
            if (HelperSchedule::where('helper_id', $helper->id)->whereDate('date', $day)->exists()) {
                continue;
            }
            $start = CarbonImmutable::parse($day.' 13:00', 'Asia/Manila');
            $duty = $this->put(HelperSchedule::class, ['helper_id' => $helper->id, 'date' => $day, 'shift_start' => '13:00:00', 'shift_end' => '17:00:00',
                'is_recurring' => false, 'is_active' => true, 'created_by' => $helper->user_account_id, 'approved_by' => $helper->adviser_id,
                'approved_at' => $start->subDays(3)->utc()], $start->subDays(4)->utc());
            $this->attend($helper->id, $duty->id, $start, $start->addHours(4), null, null, false, false, true, $verifier($helper->id));
        }
    }

    private function attend(int $helperId, int $dutyId, CarbonImmutable $start, CarbonImmutable $end, ?CarbonImmutable $in, ?CarbonImmutable $out, bool $leftEarly, bool $auto, bool $absent, int $verifier): void
    {
        $late = $in && $in->gt($start) ? (int) floor($start->diffInSeconds($in) / 60) : 0;
        $worked = $absent ? 0 : (int) floor($in->max($start)->diffInSeconds($out->min($end)) / 60);
        $verified = $end->addHours(mt_rand(1, 20));
        $verify = $verified->lt($this->now->subDays(3));
        $this->put(HelperAttendance::class, ['helper_id' => $helperId, 'helper_schedule_id' => $dutyId, 'time_in' => $in?->utc(), 'time_out' => $out?->utc(),
            'minutes_late' => $late, 'left_early' => $leftEarly, 'auto_timed_out' => $auto, 'absent' => $absent,
            'verified_by' => $verify ? $verifier : null, 'verified_at' => $verify ? $verified->utc() : null, 'verified_minutes' => $verify ? $worked : null,
            'verification_note' => null], ($in ?? $end)->utc());
    }

    /** Observations and reflections in full sentences, long enough for the documentation limits. Returns how many reports changed. */
    private function fullerNotes(array $reportIds): int
    {
        $changed = 0;
        SessionReport::whereIn('id', $reportIds)->orderBy('id')->chunkById(200, function ($reports) use (&$changed) {
            foreach ($reports as $report) {
                $fill = [];
                if (mb_strlen(trim((string) $report->observations)) < \App\Support\DocumentationGuide::min('observations')) {
                    $fill['observations'] = self::OBSERVATIONS[mt_rand(0, count(self::OBSERVATIONS) - 1)];
                }
                if (mb_strlen(trim((string) $report->personal_reflection)) < \App\Support\DocumentationGuide::min('personal_reflection')) {
                    $fill['personal_reflection'] = self::REFLECTIONS[mt_rand(0, count(self::REFLECTIONS) - 1)];
                }
                if ($fill) {
                    $report->forceFill($fill)->saveQuietly();
                    $changed++;
                }
            }
        });

        return $changed;
    }

    /** Most evaluated sessions have their review closed by the Helper's Adviser. Returns how many were closed. */
    private function closeReviews(array $reportIds): int
    {
        $closed = 0;
        SessionReport::with('session.helper.adviser')->whereIn('id', $reportIds)->where('adviser_reviewed', true)->whereNull('review_closed_at')->orderBy('id')
            ->chunkById(200, function ($reports) use (&$closed) {
                foreach ($reports as $report) {
                    $adviser = $report->session?->helper?->adviser;
                    if (! $adviser || mt_rand(1, 100) > 75) {
                        continue;
                    }
                    $score = (float) HelperCompetencyHistory::where('report_id', $report->id)->latest('id')->value('overall_score');
                    $result = $score > 0 && $score < 3 ? 'needs_improvement' : 'satisfactory';
                    $at = CarbonImmutable::instance($report->reviewed_date ?? $report->created_date ?? $this->now)->addDays(mt_rand(1, 3))->min($this->now);
                    $report->forceFill(['review_result' => $result, 'review_closing_comment' => self::CLOSINGS[$result][mt_rand(0, count(self::CLOSINGS[$result]) - 1)],
                        'review_closed_by' => $adviser->user_account_id, 'review_closed_at' => $at])->saveQuietly();
                    $closed++;
                }
            });

        return $closed;
    }

    /** Remove the batch and Paolo's team: records are deleted children first; accounts they added are deactivated. */
    public function remove(bool $deactivateAccounts = true): array
    {
        $removed = [];
        foreach ([[$this->practiceExisting(), 'showcase_practice_vault_imported', 'showcase_practice_removed'],
            [$this->reportsExisting(), 'showcase_reports_vault_imported', 'showcase_reports_removed'],
            [$this->teamExisting(), 'showcase_team_vault_imported', 'showcase_team_removed'], [$this->existing(), 'showcase_vault_imported', 'showcase_data_removed']] as [$batch, $vault, $done]) {
            if ($batch) {
                foreach ($this->removeBatch($batch, $vault, $done, $deactivateAccounts) as $table => $count) {
                    $removed[$table] = ($removed[$table] ?? 0) + $count;
                }
            }
        }

        return $removed;
    }

    private function removeBatch(AuditLog $batch, string $vaultAction, string $removedAction, bool $deactivateAccounts): array
    {
        $removed = [];
        $vault = $this->vaultIds($batch, $vaultAction);
        if ($vault && $this->cipher()) {
            $db = DB::connection('identity_vault');
            foreach (['idv_release_records' => 'release_id', 'idv_access_logs' => 'log_id', 'idv_identities' => 'identity_id'] as $table => $key) {
                $removed[$table] = $db->table($table)->whereIn($key, $vault[$table] ?? [])->delete();
            }
        }
        DB::transaction(function () use ($batch, $deactivateAccounts, $removedAction, &$removed) {
            $ids = $batch->metadata['record_ids'] ?? [];
            $users = $ids['users'] ?? [];
            unset($ids['users'], $ids['help_seekers'], $ids['helpers'], $ids['advisers'], $ids['moderators']);
            // Tables point at each other in both directions (an alert at a later referral, a referral's consent
            // beside earlier account consents), so delete newest tables first and retry any a reference still holds.
            $left = array_reverse($ids, true);
            for ($pass = 0; $left && $pass < 6; $pass++) {
                foreach ($left as $table => $rows) {
                    try {
                        $removed[$table] = DB::transaction(fn () => DB::table($table)->whereIn('id', $rows)->delete());
                        unset($left[$table]);
                    } catch (\Illuminate\Database\QueryException) {
                        // Still referenced; try again on the next pass.
                    }
                }
            }
            if ($left) {
                throw new RuntimeException('Some showcase records are referenced by newer records and were kept: '.implode(', ', array_keys($left)));
            }
            if ($deactivateAccounts && $users) {
                User::whereIn('id', $users)->update(['is_active' => false, 'password' => Hash::make(Str::random(64)), 'remember_token' => null]);
            }
            AuditLog::create(['action' => $removedAction, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
                'metadata' => ['removed' => $removed]]);
        });

        return $removed;
    }

    private function put(string $class, array $data, ?CarbonImmutable $time = null): Model
    {
        $time ??= $this->now;
        $row = $class::forceCreate($data + ['created_at' => $time, 'updated_at' => $time]);
        $this->manifest[$row->getTable()][] = $row->getKey();

        return $row;
    }

    /**
     * An account an earlier load of this batch created and its removal switched off is switched back on with its
     * listed password. Any other existing account with the same email is left exactly as it is.
     * Returns true when the email is taken (so no new account is created).
     */
    private function reuse(string $email, string $password): bool
    {
        $user = User::where('email', $email)->first();
        if (! $user) {
            return false;
        }
        $this->earlierAccounts ??= AuditLog::whereIn('action', [self::ACTION, self::TEAM_ACTION, self::REPORTS_ACTION])->where('description', self::BATCH)->get()
            ->flatMap(fn ($log) => $log->metadata['record_ids']['users'] ?? [])->map(fn ($id) => (int) $id)->all();
        if (! $user->is_active && in_array((int) $user->id, $this->earlierAccounts, true)) {
            $user->forceFill(['is_active' => true, 'password' => Hash::make($password)])->save();
            $this->manifest['users'][] = $user->id;
            if ($user->role === 'seeker' && ($seeker = $user->helpSeeker()->value('id'))) {
                $joined = CarbonImmutable::parse($user->created_at);
                foreach (['privacy_policy', 'informed_consent'] as $purpose) {
                    $this->consent($seeker, $purpose, $joined);
                }
            }
        }

        return true;
    }

    private function consent(int $seeker, string $purpose, CarbonImmutable $at): void
    {
        $this->put(ConsentRecord::class, ['seeker_id' => $seeker, 'document_type' => $purpose, 'purpose' => $purpose,
            'scope' => 'Peer support, as described in the Privacy Notice', 'version' => ConsentService::VERSION, 'decision' => 'accepted',
            'consent_given' => true, 'consent_date' => $at, 'withdrawn' => false], $at);
    }

    private function accounts(): void
    {
        foreach (self::STAFF as [$role, $email, $first, $last, $password]) {
            if ($this->reuse($email, $password)) {
                continue;
            }
            $user = $this->put(User::class, ['name' => "$first $last", 'email' => $email, 'password' => Hash::make($password), 'role' => $role,
                'is_active' => true, 'email_verified_at' => $this->now->subDays(90), 'approval_status' => 'approved', 'approved_at' => $this->now->subDays(90)], $this->now->subDays(90));
            $profile = ['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email];
            $role === 'adviser' ? $this->put(Adviser::class, $profile) : $this->put(Moderator::class, $profile + ['assigned_shift' => 'Afternoon Shift', 'status' => 'available']);
        }
        foreach (self::SEEKERS as $i => [$first, $last, $alias, $age, $gender]) {
            $email = strtolower($first).'.'.strtolower($last).'@compass.local';
            if ($this->reuse($email, 'Seeker@123')) {
                continue;
            }
            $joined = $this->now->subDays(self::DAYS + 6 - (int) ($i * self::DAYS / count(self::SEEKERS)));
            $user = $this->put(User::class, ['name' => "$first $last", 'email' => $email, 'password' => Hash::make('Seeker@123'), 'role' => 'seeker',
                'is_active' => true, 'email_verified_at' => $joined, 'approval_status' => 'approved', 'approved_at' => $joined], $joined);
            $this->put(HelpSeeker::class, ['user_account_id' => $user->id, 'generated_alias' => $alias, 'age' => $age, 'gender' => $gender,
                'account_created' => $joined, 'pseudo_id' => (string) Str::uuid(), 'is_verified' => true, 'verified_at' => $joined], $joined);
            foreach (['privacy_policy', 'informed_consent'] as $purpose) {
                $this->consent($user->helpSeeker()->value('id'), $purpose, $joined);
            }
        }
    }

    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_first($weights);
    }

    /** $force (report history): ['professional' => who receives every referral, 'cases' => PROFESSIONAL_CASES-style rows]. */
    private function sessions($helpers, $seekers, $professionals, $concerns, $moderators, int $count = self::SESSIONS, array $force = []): void
    {
        $zone = 'Asia/Manila';
        for ($i = 0; $i < $count; $i++) {
            // More sessions in recent weeks than at the start, as a new service grows.
            $daysAgo = $force ? $force['cases'][$i][0] : max(1, (int) floor(self::DAYS * (1 - sqrt(($i + 0.5) / $count))) + mt_rand(0, 2));
            $start = CarbonImmutable::now($zone)->startOfDay()->subDays($daysAgo)->setTime(mt_rand(8, 20), mt_rand(0, 11) * 5)->utc();
            $helper = $helpers[mt_rand(0, $helpers->count() - 1)];
            $seeker = $seekers[($i * 7 + mt_rand(0, 3)) % $seekers->count()];
            $concern = $concerns[mt_rand(0, $concerns->count() - 1)];
            $voice = mt_rand(1, 100) <= 25;
            $risk = $force ? (mt_rand(1, 100) <= 60 ? 'moderate' : 'high') : $this->pick(['low' => 55, 'moderate' => 30, 'high' => 12, 'emergency' => 3]);
            $minutes = $voice ? mt_rand(15, 50) : mt_rand(22, 85);
            $reason = $this->pick(['participant_ended' => 88, 'duration_limit' => 8, 'seeker_disconnected' => 4]);
            if ($reason === 'duration_limit') {
                $minutes = \App\Support\ProgramRules::sessionMinutes();
            }
            $end = $start->addMinutes($minutes);
            $submitted = $start->subMinutes(mt_rand(2, 14));
            $evaluated = $daysAgo > 7 && mt_rand(1, 100) <= 80;
            $documented = $force || $daysAgo > 1 || mt_rand(1, 100) <= 60;
            $result = $force ? 'needs_referral' : ($risk === 'emergency' || ($risk === 'high' && mt_rand(1, 100) <= 55) || mt_rand(1, 100) <= 4 ? 'needs_referral'
                : ($risk === 'moderate' && mt_rand(1, 100) <= 45 ? 'needs_follow_up' : (mt_rand(1, 100) <= 15 ? 'needs_follow_up' : 'stable')));
            $moderator = $moderators->isEmpty() ? null : $moderators[mt_rand(0, $moderators->count() - 1)];

            $queue = $this->put(QueueRequest::class, ['seeker_id' => $seeker->id, 'request_date' => $submitted, 'request_status' => 'assigned',
                'priority_level' => $risk, 'preferred_session_type' => $voice ? 'voice' : 'chat', 'assigned_helper_id' => $helper->id,
                'queued_at' => $submitted, 'first_processed_at' => $submitted->addSeconds(40), 'helper_proposed_at' => $submitted->addMinute(),
                'helper_accepted_at' => $start, 'assigned_at' => $start, 'matched_date' => $start, 'completed_at' => $end], $submitted);
            $session = $this->put(Session::class, [
                'seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'review_adviser_id' => $helper->adviser_id, 'queue_request_id' => $queue->id,
                'concern_id' => $concern->id, 'concern_category' => $concern->concern_name, 'session_type' => $voice ? 'voice' : 'chat',
                'voice_recording_consent' => $voice, 'helper_recording_consent_at' => $voice ? $start : null,
                'session_status' => $evaluated ? 'evaluated' : 'completed', 'completion_status' => 'completed', 'completion_reason' => $reason,
                'auto_completed' => $reason === 'duration_limit', 'auto_completed_at' => $reason === 'duration_limit' ? $end : null,
                'risk_level' => $risk, 'requires_closer_monitoring' => $risk === 'moderate', 'elevated_priority' => $risk !== 'low',
                'start_time' => $start, 'end_time' => $end, 'duration' => $minutes, 'created_date' => $submitted, 'submitted_at' => $submitted,
                'helper_accepted_at' => $start, 'peer_support_approved_at' => $submitted, 'match_method' => 'automatic', 'match_status' => 'accepted',
                'workflow_state' => 'session_completed', 'documentation_status' => $documented ? 'submitted' : 'pending',
                'documentation_notified_at' => $documented ? null : $this->now, 'seeker_evaluation_submitted' => false,
                'last_helper_message_at' => $end->subMinutes(2), 'helper_heartbeat_at' => $end, 'seeker_heartbeat_at' => $end, 'preferred_language' => 'English',
                'matching_details' => ['method' => 'automatic', 'concern' => $concern->concern_name],
            ], $submitted);
            $this->screening($session, $seeker, $concern->concern_name, $risk, $submitted);
            $this->trail($session, $seeker, $helper, $moderator, $submitted, $start, $end, $reason);
            $this->conversation($session, $seeker, $helper, $concern->concern_name, $start, $end, $voice);
            if ($voice) {
                $this->put(VoiceCall::class, ['id' => (string) Str::orderedUuid(), 'session_id' => $session->id,
                    'caller_user_id' => $helper->user_account_id, 'callee_user_id' => $seeker->user_account_id, 'status' => 'ended',
                    'accepted_at' => $start->addMinutes(1), 'caller_connected_at' => $start->addMinutes(1), 'callee_connected_at' => $start->addMinutes(1),
                    'connected_at' => $start->addMinutes(1), 'ended_at' => $end->subMinutes(1), 'end_reason' => 'participant_left'], $start);
            }
            if (! $documented) {
                continue;
            }
            $report = $this->report($session, $concern->concern_name, $risk, $result, $end);
            if (mt_rand(1, 100) <= 86) {
                $this->rating($session, $end);
            }
            if ($evaluated) {
                $this->evaluation($report, $helper, $end->addDays(mt_rand(1, 4)));
            }
            $alert = null;
            if ($risk === 'emergency') {
                $alert = $this->put(EmergencyAlert::class, ['session_id' => $session->id, 'seeker_id' => $seeker->id, 'adviser_id' => $helper->adviser_id,
                    'trigger_reason' => 'Screening answers showed the Seeker was not safe. The Helper followed the safety steps and the Adviser took over coordination.',
                    'triggered_at' => $start->addMinutes(6), 'status' => 'resolved', 'professional_referred' => true, 'professional_referred_at' => $start->addMinutes(20),
                    'resolved_at' => $end->addDays(1), 'resolution_notes' => 'Seeker confirmed safe with a support person present. Linked to a Professional for follow-up.'], $start->addMinutes(6));
            }
            if ($result === 'needs_referral') {
                $this->referral($session, $seeker, $helper, $force['professional'] ?? $professionals[mt_rand(0, $professionals->count() - 1)], $risk, $start, $end, $daysAgo, $alert,
                    $force ? $force['cases'][$i][1] : null);
            }
        }
    }

    private function screening(Session $session, HelpSeeker $seeker, string $concern, string $risk, CarbonImmutable $at): void
    {
        $level = ['low' => 1, 'moderate' => 2, 'high' => 3, 'emergency' => 4][$risk];
        $this->put(ScreeningResponse::class, ['seeker_id' => $seeker->id, 'session_id' => $session->id,
            'responses' => ['concern_category' => $concern, 'concern_description' => $this->line(self::DESCRIPTIONS, $concern),
                'recurring_distress' => $level >= 2, 'difficulty_coping' => $level >= 2, 'severe_distress' => $level >= 3],
            'risk_level' => $risk, 'priority' => 5 - $level, 'action' => $risk === 'emergency' ? 'emergency_escalation' : ($risk === 'high' ? 'adviser_review_required' : 'normal_queuing'),
            'reason' => 'Classified from the Seeker\'s screening answers', 'classified_at' => $at, 'classified_by' => 'system',
            'is_active' => false, 'is_complete' => true, 'instrument_version' => CompactScreening::VERSION, 'rule_code' => 'compact_'.$risk,
            'review_status' => 'complete', 'actor_id' => $seeker->user_account_id, 'evidence_source' => 'seeker_responses'], $at);
    }

    /** The audit entries the activity feeds and reports are built from. */
    private function trail(Session $session, HelpSeeker $seeker, Helper $helper, ?int $moderator, CarbonImmutable $submitted, CarbonImmutable $start, CarbonImmutable $end, string $reason): void
    {
        foreach ([
            ['request_submitted', $seeker->user_account_id, 'seeker', $submitted, []],
            ['match_recommended', null, 'session', $submitted->addMinute(), ['helper_id' => $helper->id]],
            ['helper_accepted', $helper->user_account_id, 'helper', $start->subSeconds(30), []],
            ['session_started', $helper->user_account_id, 'helper', $start, []],
            ['session_completed', $reason === 'participant_ended' ? $helper->user_account_id : null, 'session', $end, ['reason' => $reason]],
        ] as [$action, $user, $module, $at, $meta]) {
            $this->put(AuditLog::class, ['user_account_id' => $user, 'action' => $action, 'module' => $module, 'description' => str_replace('_', ' ', ucfirst($action)).' for session #'.$session->id,
                'target_type' => $session->getTable(), 'target_id' => $session->id, 'outcome' => 'success', 'metadata' => $meta], $at);
        }
        if ($moderator && mt_rand(1, 100) <= 20) {
            $this->put(AuditLog::class, ['user_account_id' => $moderator, 'action' => 'queue_priority_changed', 'module' => 'moderator',
                'description' => 'Queue priority reviewed for session #'.$session->id, 'target_type' => $session->getTable(), 'target_id' => $session->id, 'outcome' => 'success', 'metadata' => []], $submitted->addMinutes(2));
        }
    }

    private function conversation(Session $session, HelpSeeker $seeker, Helper $helper, string $concern, CarbonImmutable $start, CarbonImmutable $end, bool $voice): void
    {
        $lines = $voice ? [['helper', 'Hi! I\'m here. I\'ll call you now so we can talk, okay?'], ['seeker', 'Okay po, ready na ako.'],
            ['seeker', 'Thank you for the call. It helped to say it out loud.'], ['helper', 'Thank you for trusting me today. Take care, and you can reach out again anytime.']]
            : self::CONVERSATIONS[$this->group($concern)][mt_rand(0, count(self::CONVERSATIONS[$this->group($concern)]) - 1)];
        $step = max(1, intdiv(max(1, (int) $start->diffInMinutes($end)) - 2, count($lines)));
        foreach ($lines as $n => [$sender, $text]) {
            $at = $start->addMinutes(1 + $n * $step)->addSeconds(mt_rand(0, 50));
            $this->put(Message::class, ['session_id' => $session->id, 'sender' => $sender,
                'sender_id' => $sender === 'helper' ? $helper->user_account_id : $seeker->user_account_id,
                'message_text' => $text, 'sent_datetime' => $at, 'is_transcript' => true, 'transcript' => $text, 'transcript_generated_at' => $at, 'is_reviewed' => false], $at);
        }
    }

    private function report(Session $session, string $concern, string $risk, string $result, CarbonImmutable $end): SessionReport
    {
        $group = $this->group($concern);
        $at = $end->addMinutes(mt_rand(8, 90));

        return $this->put(SessionReport::class, ['session_id' => $session->id,
            'session_summary' => self::SUMMARIES[$group][mt_rand(0, count(self::SUMMARIES[$group]) - 1)],
            'personal_reflection' => self::REFLECTIONS[mt_rand(0, count(self::REFLECTIONS) - 1)],
            'help_seeker_condition' => ['stable' => 'Calmer by the end of the session and able to name a next step.', 'needs_follow_up' => 'Somewhat better, but the concern is ongoing. Agreed to check in again.',
                'needs_referral' => 'Still distressed at the end of the session. Agreed to be connected with a Professional.'][$result],
            'observations' => self::OBSERVATIONS[mt_rand(0, count(self::OBSERVATIONS) - 1)],
            'actions_taken' => $result === 'needs_referral' ? 'Explained the referral process and asked for the Seeker\'s consent.' : 'Explored options together and agreed on one small step.',
            'risk_level_assessed' => $risk, 'referral_recommended' => $result === 'needs_referral', 'session_result' => $result,
            'follow_up_plan' => ['stable' => mt_rand(0, 1) ? 'No follow-up needed. Reminded them they can request support again anytime.' : null,
                'needs_follow_up' => 'Check in within the week about the plan we agreed on.', 'needs_referral' => 'Referral to a Professional; Adviser to confirm the appointment.'][$result],
            'skills_applied' => array_slice(HelperReadinessService::SKILLS, 0, mt_rand(3, 5)),
            'adviser_reviewed' => false, 'created_date' => $at, 'documented_at' => $at, 'summary_submitted_at' => $at, 'reflection_submitted_at' => $at,
            'documentation_late' => false], $at);
    }

    private function rating(Session $session, CarbonImmutable $end): void
    {
        $answers = [];
        foreach (EvaluationInstrument::OPTIONS as $field => $options) {
            $answers[$field] = $options[(int) $this->pick([0 => 58, 1 => 32, 2 => 8, 3 => 2]) % count($options)];
        }
        $scores = EvaluationInstrument::scores($answers);
        $this->put(HelpSeekerEvaluation::class, $scores + ['session_id' => $session->id, 'answers' => $answers, 'instrument_version' => EvaluationInstrument::VERSION,
            'submitted_at' => $end->addMinutes(2), 'overall_score' => EvaluationInstrument::overall($answers),
            'comments' => mt_rand(1, 100) <= 55 ? self::COMMENTS[mt_rand(0, count(self::COMMENTS) - 1)] : null], $end->addMinutes(2));
        $session->forceFill(['seeker_evaluation_submitted' => true])->save();
    }

    private function evaluation(SessionReport $report, Helper $helper, CarbonImmutable $at): void
    {
        $data = [];
        foreach (CompetencyRubric::CRITERIA as $key => $criterion) {
            $data[$key] = (int) $this->pick([5 => 40, 4 => 45, 3 => 13, 2 => 2]);
        }
        $score = CompetencyRubric::score($data);
        $level = CompetencyRubric::level($score);
        $history = ['report_id' => $report->id, 'helper_id' => $helper->id, 'adviser_id' => $helper->adviser_id, 'evaluation_date' => $at,
            'rubric_version' => CompetencyRubric::VERSION, 'evidence' => ['session_report_id' => $report->id], 'overall_score' => $score, 'competency_level' => $level,
            'evaluation_period' => $at->setTimezone('Asia/Manila')->format('F Y'), 'remarks' => self::FEEDBACK[mt_rand(0, count(self::FEEDBACK) - 1)][2]];
        foreach (CompetencyRubric::CRITERIA as $key => $criterion) {
            $history[$criterion[2]] = $data[$key];
        }
        $evaluation = $this->put(HelperCompetencyHistory::class, $history, $at);
        [$strengths, $improve, $note] = self::FEEDBACK[mt_rand(0, count(self::FEEDBACK) - 1)];
        $this->put(AdviserFeedback::class, ['report_id' => $report->id, 'adviser_id' => $helper->adviser_id, 'status' => 'completed', 'feedback_text' => $note,
            'strengths' => $strengths, 'improvement_areas' => $improve, 'competency_rating' => $score, 'competency_level' => $level, 'training_recommendation' => $note,
            'follow_up_action' => $score >= 3.5 ? 'Continue current practice' : 'Review the listening module with your Adviser', 'acknowledgment_required' => true,
            'acknowledged_at' => $at->addDays(1), 'created_date' => $at], $at);
        $report->forceFill(['adviser_reviewed' => true, 'reviewed_date' => $at])->save();
        $this->put(AuditLog::class, ['user_account_id' => $helper->adviser?->user_account_id, 'action' => 'competency_evaluated', 'module' => 'adviser',
            'description' => 'Competency evaluation recorded', 'target_type' => $evaluation->getTable(), 'target_id' => $evaluation->id, 'outcome' => 'success', 'metadata' => []], $at);
    }

    private array $referred = [];

    private function referral(Session $session, HelpSeeker $seeker, Helper $helper, PsychologyProfessional $professional, string $risk, CarbonImmutable $start, CarbonImmutable $end, int $daysAgo, ?EmergencyAlert $alert, ?string $status = null): void
    {
        $done = $status === null ? $daysAgo > 21 : $status === Referral::STATUS_COMPLETED;
        $approved = $end->addHours(mt_rand(2, 20));
        $consent = $approved->addHours(mt_rand(1, 10));
        $accepted = $consent->addHours(mt_rand(2, 24));
        $appointment = $accepted->addDays(mt_rand(1, 4))->setTime(mt_rand(9, 16), 0);
        if ($appointment->gte($this->now->subHours(2))) {
            $appointment = $this->now->subDays(1)->setTime(10, 0);
        }
        // Completed a week after the first appointment, or sooner for a recent referral, never in the future.
        $completed = $appointment->addDays(max(1, min(7, intdiv((int) $appointment->diffInHours($this->now), 24) - 1)));
        if ($completed->gt($this->now->subHours(3))) {
            $completed = $this->now->subHours(3);
        }
        // Since Dec 15 the Professional's Complete closes the referral and the Adviser marks the report as read.
        $read = $status === null || $completed->lt($this->now->subDays(ReferralCompletionService::REOPEN_DAYS));
        $referral = $this->put(Referral::class, ['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $helper->adviser_id,
            'professional_id' => $professional->id, 'priority_level' => $risk === 'low' ? 'moderate' : $risk, 'help_seeker_consent' => true, 'identity_disclosed' => true,
            'referral_reason' => 'The Seeker\'s concern needs support beyond peer listening. They agreed to talk with a Professional.',
            'referral_date' => $end, 'reviewed_at' => $approved, 'approved_at' => $approved, 'review_notes' => 'Referral appropriate. Seeker consent to be requested.',
            'consent_requested_at' => $approved, 'consent_obtained_at' => $consent, 'professional_notified_at' => $consent, 'accepted_at' => $accepted,
            'status' => $done ? Referral::STATUS_COMPLETED : Referral::STATUS_IN_PROGRESS, 'stage_started_at' => $done ? $completed : $accepted,
            'completed_at' => $done ? $completed : null, 'closed_date' => $done ? $completed : null,
            'outcome' => $done ? 'Seeker attended the sessions and reports feeling more able to cope.' : null], $end);
        $this->put(ConsentRecord::class, ['seeker_id' => $seeker->id, 'session_id' => $session->id, 'referral_id' => $referral->id, 'document_type' => 'informed_consent',
            'purpose' => 'referral', 'scope' => 'Referral to a Professional, sharing contact details', 'version' => ConsentService::VERSION, 'decision' => 'accepted',
            'consent_given' => true, 'consent_date' => $consent, 'withdrawn' => false], $consent);
        $this->put(ReferralAppointment::class, ['referral_id' => $referral->id, 'professional_id' => $professional->id, 'created_by' => $professional->user_account_id,
            'starts_at' => $appointment, 'ends_at' => $appointment->addHour(), 'meeting_format' => mt_rand(0, 1) ? 'in_person' : 'online',
            'meeting_details' => 'Guidance and Counseling Office, Room 204', 'status' => 'completed', 'seeker_response' => 'confirmed', 'responded_at' => $accepted->addHours(3)], $accepted);
        $this->put(ProfessionalNote::class, ['referral_id' => $referral->id, 'professional_id' => $professional->id, 'session_id' => $session->id,
            'intervention_type' => 'counseling_session', 'notes' => 'Initial session completed. Discussed coping strategies and agreed on follow-up sessions.'], $appointment->addHour());
        if ($done) {
            $this->put(ReferralCompletionReview::class, ['referral_id' => $referral->id, 'professional_id' => $professional->id, 'submitted_by' => $professional->user_account_id,
                'summary' => 'Completed three sessions. The Seeker is coping better and knows how to reach support again.', 'follow_up_required' => false,
                'review_status' => $read ? 'confirmed' : ReferralCompletionService::CLOSED, 'reviewed_by' => $read ? $helper->adviser?->user_account_id : null,
                'review_notes' => $read ? 'Outcome confirmed. Referral closed.' : null, 'reviewed_at' => $read ? $completed->addDay() : null], $completed);
        }
        if ($alert) {
            $alert->forceFill(['referral_id' => $referral->id])->save();
        }
        $this->referred[$seeker->id] = ['seeker' => $seeker, 'referral' => $referral, 'professional' => $professional, 'adviser_user' => $helper->adviser?->user_account_id,
            'consent' => $consent, 'approved' => $approved, 'accepted' => $accepted];
    }

    private function cancelledRequests($seekers, $concerns): void
    {
        for ($i = 0; $i < self::CANCELLED; $i++) {
            $seeker = $seekers[mt_rand(0, $seekers->count() - 1)];
            $concern = $concerns[mt_rand(0, $concerns->count() - 1)];
            $at = $this->now->subDays(mt_rand(2, self::DAYS))->setTime(mt_rand(1, 13), mt_rand(0, 59));
            $queue = $this->put(QueueRequest::class, ['seeker_id' => $seeker->id, 'request_date' => $at, 'request_status' => 'cancelled', 'priority_level' => 'low',
                'preferred_session_type' => 'chat', 'queued_at' => $at, 'cancelled_at' => $at->addMinutes(mt_rand(4, 25))], $at);
            $session = $this->put(Session::class, ['seeker_id' => $seeker->id, 'queue_request_id' => $queue->id, 'concern_id' => $concern->id,
                'concern_category' => $concern->concern_name, 'session_type' => 'chat', 'session_status' => 'cancelled', 'completion_status' => 'cancelled',
                'risk_level' => 'low', 'created_date' => $at, 'submitted_at' => $at, 'cancelled_at' => $at->addMinutes(mt_rand(4, 25)), 'workflow_state' => 'cancelled'], $at);
            $this->put(AuditLog::class, ['user_account_id' => $seeker->user_account_id, 'action' => 'request_cancelled', 'module' => 'seeker',
                'description' => 'Request cancelled by the Seeker', 'target_type' => $session->getTable(), 'target_id' => $session->id, 'outcome' => 'success', 'metadata' => []], $at->addMinutes(5));
        }
    }

    /** A duty day and passed readiness check for every day a Helper took sessions. */
    private function dutyDays($helpers): void
    {
        $days = Session::whereIn('id', $this->manifest['counseling_sessions'] ?? [])->whereNotNull('helper_id')->get(['helper_id', 'start_time'])
            ->groupBy(fn ($s) => $s->helper_id.'|'.$s->start_time->copy()->setTimezone('Asia/Manila')->toDateString());
        foreach ($days as $key => $rows) {
            [$helperId, $date] = explode('|', $key);
            $helper = $helpers->firstWhere('id', (int) $helperId);
            $hours = $rows->map(fn ($s) => (int) $s->start_time->copy()->setTimezone('Asia/Manila')->format('G'));
            $from = max(7, $hours->min() - 1);
            $to = min(22, $hours->max() + 3);
            $shiftStart = CarbonImmutable::parse($date.' '.sprintf('%02d:00', $from), 'Asia/Manila');
            $schedule = $this->put(HelperSchedule::class, ['helper_id' => (int) $helperId, 'date' => $date, 'shift_start' => sprintf('%02d:00:00', $from), 'shift_end' => sprintf('%02d:00:00', $to),
                'is_recurring' => false, 'is_active' => true, 'created_by' => $helper?->user_account_id, 'approved_by' => $helper?->adviser_id,
                'approved_at' => $shiftStart->subDays(3)->utc()], $shiftStart->subDays(4)->utc());
            $this->put(ReadinessCheck::class, ['helper_id' => (int) $helperId, 'helper_schedule_id' => $schedule->id, 'availability_status' => 'available', 'assessment_result' => 'ready',
                'emotionally_ready' => true, 'willing_to_listen' => true, 'stress_level' => mt_rand(0, 3) ? 'low' : 'moderate', 'breathing_exercise' => true,
                'skills_confirmed' => HelperReadinessService::SKILLS, 'form_version' => HelperReadinessService::VERSION, 'assessment_date' => $shiftStart->utc(),
                'valid_until' => CarbonImmutable::parse($date.' '.sprintf('%02d:00', $to), 'Asia/Manila')->utc(), 'is_active' => false,
                'expiry_notified_at' => CarbonImmutable::parse($date.' '.sprintf('%02d:00', $to), 'Asia/Manila')->utc()], $shiftStart->utc());
        }
    }

    private function cipher(): ?Encrypter
    {
        $key = config('identity_vault.key');
        $key = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        return is_string($key) && strlen($key) === 32 ? new Encrypter($key, 'AES-256-CBC') : null;
    }

    /** Fictional identities for referred Seekers, with the release and access trail a real referral leaves. */
    private function vault(string $action): array
    {
        $cipher = $this->cipher();
        if (! $cipher || ! $this->referred) {
            return [];
        }
        $db = DB::connection('identity_vault');
        $ids = ['idv_identities' => [], 'idv_release_records' => [], 'idv_access_logs' => []];
        $streets = ['Mabini St.', 'Rizal Ave.', 'Kalayaan St.', 'Sampaguita St.', 'Bonifacio St.', 'Del Pilar St.'];
        $cities = ['Quezon City', 'Manila', 'Caloocan City', 'Marikina City', 'Pasig City'];
        $departments = ['College of Arts and Sciences', 'College of Engineering', 'College of Business', 'College of Education', 'College of Nursing'];
        $log = function (string $pseudo, ?int $user, string $role, string $action, CarbonImmutable $at, ?string $reason = null) use ($db, $cipher, &$ids) {
            $ids['idv_access_logs'][] = $db->table('idv_access_logs')->insertGetId(['pseudo_id' => $pseudo, 'accessed_by_user_id' => $user, 'accessed_by_role' => $role,
                'action' => $action, 'access_status' => 'success', 'access_result' => 'success', 'access_reason' => $reason === null ? null : $cipher->encryptString($reason),
                'accessed_by_ip' => $cipher->encryptString('10.20.'.mt_rand(1, 254).'.'.mt_rand(1, 254)), 'accessed_by_user_agent' => $cipher->encryptString('Mozilla/5.0'),
                'accessed_at' => $at, 'created_at' => $at, 'updated_at' => $at], 'log_id');
        };
        foreach ($this->referred as $entry) {
            $seeker = $entry['seeker'];
            $pseudo = $seeker->pseudo_id ?: (string) Str::uuid();
            if (! $seeker->pseudo_id) {
                $seeker->forceFill(['pseudo_id' => $pseudo])->save();
            }
            if ($db->table('idv_identities')->where('pseudo_id', $pseudo)->exists()) {
                continue;
            }
            $name = $seeker->user?->name ?: 'Seeker '.$seeker->id;
            $last = Str::afterLast($name, ' ');
            $fields = ['real_name' => $name, 'phone_number' => '0917 555 '.sprintf('%04d', mt_rand(0, 9999)), 'email' => $seeker->user?->email,
                'address' => mt_rand(10, 999).' '.$streets[mt_rand(0, 5)].', '.$cities[mt_rand(0, 4)], 'emergency_contact_name' => ['Maria', 'Elena', 'Jose', 'Ramon'][mt_rand(0, 3)].' '.$last,
                'emergency_contact_phone' => '0918 555 '.sprintf('%04d', mt_rand(0, 9999)), 'emergency_contact_relationship' => ['Mother', 'Father', 'Guardian', 'Sibling'][mt_rand(0, 3)],
                'student_id' => '202'.mt_rand(2, 5).'-'.sprintf('%05d', mt_rand(10000, 99999)), 'department' => $departments[mt_rand(0, 4)],
                'year_level' => ['1st Year', '2nd Year', '3rd Year', '4th Year'][mt_rand(0, 3)], 'age' => (string) ($seeker->age ?: 20), 'gender' => (string) ($seeker->gender ?: 'prefer_not_to_say')];
            $values = [];
            foreach ($fields as $field => $value) {
                $values[$field] = $value === null ? null : $cipher->encryptString((string) $value);
            }
            $consent = $entry['consent'];
            $identity = $db->table('idv_identities')->insertGetId($values + ['pseudo_id' => $pseudo, 'seeker_alias' => $seeker->generated_alias, 'identity_version' => 1,
                'referral_id' => $entry['referral']->id, 'referral_consent_obtained' => true, 'consent_obtained_at' => $consent, 'is_active' => true,
                'identity_released' => true, 'identity_released_at' => $entry['accepted'], 'identity_released_by' => $entry['adviser_user'], 'identity_released_reason' => 'approved_referral',
                'data_expires_at' => $consent->addDays(DataRetention::days('identity_vault.retention_days')), 'created_by' => $seeker->user_account_id, 'updated_by' => $seeker->user_account_id,
                'created_at' => $consent, 'updated_at' => $entry['accepted']], 'identity_id');
            $ids['idv_identities'][] = $identity;
            $log($pseudo, $seeker->user_account_id, 'seeker', 'store', $consent);
            $ids['idv_release_records'][] = $db->table('idv_release_records')->insertGetId(['pseudo_id' => $pseudo, 'identity_id' => $identity, 'identity_version' => 1,
                'referral_id' => $entry['referral']->id, 'session_id' => $entry['referral']->session_id, 'released_to_user_id' => $entry['professional']->user_account_id,
                'released_to_role' => 'professional', 'authorized_by_user_id' => $entry['adviser_user'], 'authorized_by_role' => 'adviser', 'authorized_at' => $entry['accepted'],
                'release_reason' => 'approved_referral', 'release_notes' => $cipher->encryptString('Contact details necessary for approved referral coordination'),
                'information_released' => json_encode(['phone_number', 'real_name']), 'consent_obtained' => true, 'consent_obtained_at' => $consent, 'consent_method' => 'authenticated_seeker',
                'recipient_acknowledged' => true, 'recipient_acknowledged_at' => $entry['accepted']->addHours(2), 'released_at' => $entry['accepted'],
                'created_at' => $entry['accepted'], 'updated_at' => $entry['accepted']], 'release_id');
            $log($pseudo, $entry['adviser_user'], 'adviser', 'release', $entry['accepted'], 'Contact details necessary for approved referral coordination');
            $log($pseudo, $entry['professional']->user_account_id, 'professional', 'read', $entry['accepted']->addHours(2));
        }
        AuditLog::create(['action' => $action, 'module' => 'demo_data', 'description' => self::BATCH, 'outcome' => 'success',
            'metadata' => ['vault_ids' => $ids, 'counts' => array_map('count', $ids)]]);

        return array_map('count', $ids);
    }

    private function group(string $concern): string
    {
        $c = strtolower($concern);

        return match (true) {
            Str::contains($c, ['academic', 'time', 'career', 'leadership']) => 'academic',
            Str::contains($c, ['family', 'financial']) => 'family',
            Str::contains($c, ['relationship', 'bullying']) => 'relationships',
            Str::contains($c, ['grief']) => 'grief',
            Str::contains($c, ['physical']) => 'health',
            default => 'wellbeing',
        };
    }

    private function line(array $pool, string $concern): string
    {
        $lines = $pool[$this->group($concern)];

        return $lines[mt_rand(0, count($lines) - 1)];
    }

    private const DESCRIPTIONS = [
        'academic' => ['Hirap na ako mag-catch up sa requirements, sabay-sabay ang deadlines.', 'I failed a major exam and I feel like I am falling behind everyone.', 'I am not sure if I chose the right course and it is stressing me out.'],
        'family' => ['Lagi kaming nag-aaway sa bahay and I cannot focus.', 'My parents are having money problems and I feel guilty asking for school expenses.', 'I feel like nobody at home listens to me.'],
        'relationships' => ['We just broke up and I keep overthinking everything.', 'My friends have been leaving me out and I do not know why.', 'Someone in class keeps making fun of me.'],
        'grief' => ['My lola passed away last month and I still cannot accept it.', 'I lost someone close to me and it is hard to keep going like normal.'],
        'health' => ['I have been sick a lot and it is affecting my classes and my mood.', 'I cannot sleep properly and I am always tired.'],
        'wellbeing' => ['I feel anxious most days and I do not know why.', 'Parang wala akong gana sa lahat lately.', 'I keep comparing myself to others and feel like I am not enough.', 'I just need someone to talk to.'],
    ];

    private const CONVERSATIONS = [
        'academic' => [
            [['seeker', 'Hi, sorry if this is small, but I am really stressed with school.'], ['helper', 'Hi! It is not small at all. I am glad you reached out. What is weighing on you the most right now?'],
                ['seeker', 'Three deadlines next week and a long exam. Feeling ko hindi ko kakayanin lahat.'], ['helper', 'That sounds like a lot to carry at once. When you think about all of it, what feels the heaviest?'],
                ['seeker', 'The research paper. I have not even started.'], ['helper', 'It makes sense that the one you have not started feels the scariest. What would be one small first step for it?'],
                ['seeker', 'Maybe just make the outline tonight.'], ['helper', 'That is a very doable step. How do you feel about trying the outline first, then planning the rest tomorrow?'],
                ['seeker', 'Okay, mas gumaan nang konti. Thank you.'], ['helper', 'You did well sorting this out. You can reach out again anytime if it gets heavy.']],
            [['seeker', 'Hello po. I failed my midterms and I cannot tell my parents.'], ['helper', 'Hi, thank you for telling me. That must be really hard. How are you feeling right now?'],
                ['seeker', 'Ashamed. They expect a lot from me.'], ['helper', 'Feeling ashamed after working hard is very understandable. What worries you most about telling them?'],
                ['seeker', 'That they will be disappointed.'], ['helper', 'Their reaction matters a lot to you. Is there someone at home who usually understands you better?'],
                ['seeker', 'My ate. Maybe I can tell her first.'], ['helper', 'That sounds like a good start. Having someone on your side can make the next talk easier.'],
                ['seeker', 'Yes, I will message her later. Salamat po.'], ['helper', 'You are welcome. Take care of yourself, and remember one exam does not define you.']],
        ],
        'family' => [
            [['seeker', 'Hi. Things at home are really tense lately.'], ['helper', 'Hi, I am here to listen. What has been happening at home?'],
                ['seeker', 'My parents fight almost every night. Hindi ako makapag-aral.'], ['helper', 'That sounds exhausting, especially when you are trying to focus. How have you been coping?'],
                ['seeker', 'I just put on headphones and stay in my room.'], ['helper', 'Finding a quiet space is a good way to protect yourself. Is there anywhere else you feel calm?'],
                ['seeker', 'The library at school, actually.'], ['helper', 'That could be a good place to study for now. Would it help to plan a few study hours there?'],
                ['seeker', 'Yes, I think so. Thank you for listening.'], ['helper', 'Thank you for sharing this with me. You can come back anytime you need to talk.']],
        ],
        'relationships' => [
            [['seeker', 'Hi, I just went through a breakup and I keep crying.'], ['helper', 'Hi, I am sorry you are going through this. It is okay to feel this way. When did it happen?'],
                ['seeker', 'Last week. Three years kami.'], ['helper', 'Three years is a long time. It makes sense that it hurts this much. What do you miss most?'],
                ['seeker', 'Having someone to talk to every day.'], ['helper', 'That daily connection was important to you. Who else in your life could you talk to these days?'],
                ['seeker', 'My best friend, but I did not want to bother her.'], ['helper', 'Friends often want to be there for us. How would it feel to reach out to her?'],
                ['seeker', 'Okay, I will try. I feel a bit lighter now.'], ['helper', 'I am glad. Be gentle with yourself this week, okay?']],
            [['seeker', 'My classmates keep making fun of me in our group chat.'], ['helper', 'That sounds really hurtful. Thank you for telling me. How long has this been going on?'],
                ['seeker', 'About a month. I do not want to go to class anymore.'], ['helper', 'Wanting to avoid class makes sense when it feels unsafe. Have you told anyone at school?'],
                ['seeker', 'Not yet. I am afraid it will get worse.'], ['helper', 'That fear is understandable. Would you like to talk about who could help you safely, like a teacher or the guidance office?'],
                ['seeker', 'Maybe our adviser. She is kind.'], ['helper', 'That sounds like a good person to start with. You do not have to handle this alone.'],
                ['seeker', 'Thank you po.'], ['helper', 'You are welcome. You were brave to share this today.']],
        ],
        'grief' => [
            [['seeker', 'Hi. My lola passed away and I cannot focus on anything.'], ['helper', 'I am so sorry for your loss. Would you like to tell me about her?'],
                ['seeker', 'She raised me. She was always there.'], ['helper', 'She sounds like a very important person in your life. It is natural to feel lost without her.'],
                ['seeker', 'Everyone says I should be okay by now.'], ['helper', 'Grief does not follow a schedule. It is okay to still miss her deeply.'],
                ['seeker', 'Thank you for saying that.'], ['helper', 'Is there something that helps you feel close to her?'],
                ['seeker', 'Looking at our old photos.'], ['helper', 'That sounds like a gentle way to remember her. Take your time, and reach out anytime.']],
        ],
        'health' => [
            [['seeker', 'Hi, I have been sick on and off and I am behind in class.'], ['helper', 'Hi, that sounds tiring. How are you feeling today?'],
                ['seeker', 'Better, but I am worried about my grades.'], ['helper', 'It makes sense to worry after missing classes. Have you been able to talk to your professors?'],
                ['seeker', 'Not yet. I do not know what to say.'], ['helper', 'Would it help to plan a short message to them together?'],
                ['seeker', 'Yes please.'], ['helper', 'You could explain that you were sick and ask what you can do to catch up. Short and honest is enough.'],
                ['seeker', 'That sounds easy enough. Thank you.'], ['helper', 'You are welcome. Please rest well too.']],
        ],
        'wellbeing' => [
            [['seeker', 'Hi. I feel anxious all the time lately.'], ['helper', 'Hi, thank you for reaching out. What does the anxiety feel like for you?'],
                ['seeker', 'My chest feels tight and I overthink everything.'], ['helper', 'That sounds really uncomfortable. When does it usually get stronger?'],
                ['seeker', 'At night, before sleeping.'], ['helper', 'Nights can be hard when the mind is busy. What usually helps you even a little?'],
                ['seeker', 'Music, I guess.'], ['helper', 'Music can be calming. Would you like to try a slow breathing exercise together, then some music before bed?'],
                ['seeker', 'Okay, I will try that tonight.'], ['helper', 'That is a good plan. You can always come back and tell me how it went.']],
            [['seeker', 'Parang wala akong gana sa lahat lately.'], ['helper', 'Thank you for telling me. How long have you been feeling this way?'],
                ['seeker', 'Mga two weeks na.'], ['helper', 'Two weeks is a long time to feel like this. Has anything changed recently?'],
                ['seeker', 'Not really, everything just feels heavy.'], ['helper', 'It sounds very draining. Is there anyone you feel comfortable talking to about this?'],
                ['seeker', 'Not really, that is why I am here.'], ['helper', 'I am glad you are here. Would it be okay if we think about one small thing that could make tomorrow a bit easier?'],
                ['seeker', 'Maybe going outside for a walk.'], ['helper', 'That is a great idea. Fresh air can help. Please reach out again anytime.']],
        ],
    ];

    private const SUMMARIES = [
        'academic' => ['Seeker felt overwhelmed by several deadlines. We broke the workload into small steps and they planned to start the outline tonight.', 'Seeker was anxious after a failed exam and worried about telling their parents. They decided to talk to a sibling first.'],
        'family' => ['Seeker described ongoing conflict at home that affects their studies. We identified the school library as a calm study space.', 'Seeker felt unheard at home. We explored ways to express their feelings and people who support them.'],
        'relationships' => ['Seeker is grieving a recent breakup. They agreed to reach out to a close friend for support this week.', 'Seeker is being teased by classmates online. We discussed safe people to tell and they chose their class adviser.'],
        'grief' => ['Seeker is grieving their grandmother. We talked about grief having no timeline and ways to remember her.'],
        'health' => ['Seeker has been ill and fell behind in class. We planned a short message to their professors asking how to catch up.'],
        'wellbeing' => ['Seeker reported frequent anxiety, stronger at night. We practised slow breathing and planned a calming routine before bed.', 'Seeker has felt unmotivated for two weeks. We agreed on one small daily activity and discussed reaching out again.'],
    ];

    /** Personal reflections in full sentences, at least 100 characters (the documentation minimum). */
    private const REFLECTIONS = [
        'I focused on listening first and not rushing to solutions. Summarizing what I heard helped the Seeker feel understood, and they relaxed after the first ten minutes.',
        'I noticed I wanted to give advice quickly. Asking open questions worked better, and the Seeker found their own next step. Next time I will pause before suggesting anything.',
        'The Seeker was quiet at first. Being patient and reflecting their feelings helped them open up. I learned that silence is not a problem and that I do not have to fill it.',
        'I stayed calm when the Seeker became emotional, and I checked on their safety in a gentle way. Next time I want to ask about their support system earlier in the session.',
        'Using the Seeker\'s own words in my reflections built trust. I will keep practising clarifying questions, because twice I assumed what they meant and had to correct myself.',
        'This session reminded me to agree on a goal at the start. Once we named what the Seeker wanted from the chat, the rest of the conversation was clearer and more focused.',
    ];

    /** Observations in full sentences, at least 50 characters (the documentation minimum). */
    private const OBSERVATIONS = [
        'The Seeker engaged openly and responded well to reflection and summarizing. Their mood lifted toward the end of the session.',
        'The Seeker was hesitant at first and gave short answers, then shared more once they felt listened to. No safety concerns were raised.',
        'The Seeker sounded tired and overwhelmed but was clear about what was worrying them. They were able to name one person they trust.',
        'The Seeker described the problem in detail and asked practical questions. They were calm throughout and agreed on a next step.',
        'The Seeker became tearful when talking about home, then settled after some grounding. They said it helped to say it out loud.',
    ];

    /** Closing comments for a review, by result (at least 20 characters). */
    private const CLOSINGS = [
        'satisfactory' => [
            'Documentation is complete and matches the evaluation. Keep using open questions and summaries.',
            'Good session and clear notes. The follow-up plan is realistic. No further action needed.',
            'Well handled and well documented. Keep checking on safety early, as you did here.',
        ],
        'needs_improvement' => [
            'The notes need more detail on the Seeker\'s safety and the agreed next step. Review the documentation guide before your next duty.',
            'Offer fewer solutions and reflect feelings more. We will go over the listening module at your next check-in.',
        ],
    ];

    /** A Moderator's private guidance notes about a paired Helper. */
    private const GUIDANCE = [
        'Strong listener. Encourage them to check on safety a little earlier in the chat.',
        'Tends to give advice quickly. Remind them to reflect feelings before suggesting a next step.',
        'Reliable on duty and documents on time. Ready for more voice sessions.',
        'Was late twice this month. Talk about a realistic duty schedule at the next check-in.',
        'Handles emotional sessions calmly. Ask them to share what works with newer Helpers.',
    ];

    private const COMMENTS = [
        'Thank you po, I feel lighter now.', 'My Helper was very patient and kind.', 'It helped to have someone listen without judging.',
        'Salamat, I will try the plan we made.', 'I felt safe talking here.', 'Very helpful, I might come back again.', 'Medyo nahiya ako at first pero okay naman.',
    ];

    /** [strengths, areas to improve, note] */
    private const FEEDBACK = [
        ['Warm tone and strong reflection of feelings.', 'Allow more silence before responding.', 'Good session. Keep using open questions.'],
        ['Clear summarizing and respectful language.', 'Check for safety concerns a little earlier.', 'Well handled. Review the safety check-in steps.'],
        ['Patient listening and good pacing.', 'Avoid offering solutions too early.', 'Solid work. Let the Seeker lead the next step.'],
        ['Good rapport and empathy.', 'Clarify the Seeker\'s goal at the start.', 'Nice work. Try agreeing on a goal in the first minutes.'],
    ];
}
