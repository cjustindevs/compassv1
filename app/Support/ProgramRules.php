<?php

namespace App\Support;

use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\SystemSetting;
use App\Services\ReferralAging;
use App\Services\SessionDurationService;

/**
 * Program rules an Administrator can change under System configuration. Each rule keeps the
 * value from the COMPASS documentation as its default (the class constants) and stays inside
 * safe limits, so a bad saved value can never switch a rule off.
 */
final class ProgramRules
{
    /** @return array<string, array{setting: string, label: string, unit: string, min: int, max: int, default: int, help: string}> */
    public static function definitions(): array
    {
        return [
            'session_minutes' => ['setting' => 'program.session_minutes', 'label' => 'Session time limit', 'unit' => 'minutes',
                'min' => 30, 'max' => 180, 'default' => SessionDurationService::MAX_MINUTES,
                'help' => 'A support session closes on its own at this length. A change applies right away, also to sessions in progress.'],
            'sessions_per_duty' => ['setting' => 'program.sessions_per_duty', 'label' => 'Sessions per Helper duty', 'unit' => 'sessions',
                'min' => 1, 'max' => 5, 'default' => Helper::MAX_SESSIONS_PER_SHIFT,
                'help' => 'How many sessions one Helper can take in a single duty.'],
            'helpers_per_adviser' => ['setting' => 'program.helpers_per_adviser', 'label' => 'Helpers per Adviser', 'unit' => 'Helpers',
                'min' => 5, 'max' => 30, 'default' => Helper::MAX_HELPERS_PER_ADVISER,
                'help' => 'Lowering it keeps current assignments; new ones wait until the Adviser has room.'],
            'break_timeout_minutes' => ['setting' => 'program.break_timeout_minutes', 'label' => 'Break time limit', 'unit' => 'minutes',
                'min' => 10, 'max' => 60, 'default' => Helper::BREAK_TIMEOUT_MINUTES,
                'help' => 'A Helper on break longer than this is set to Unavailable.'],
            'last_call_minutes' => ['setting' => 'program.last_call_minutes', 'label' => 'Stop new sessions before duty ends', 'unit' => 'minutes',
                'min' => 0, 'max' => 60, 'default' => HelperSchedule::LAST_CALL_MINUTES,
                'help' => 'No new session is assigned this close to the end of a Helper\'s duty.'],
            'referral_turnaround_days' => ['setting' => ReferralAging::SETTING, 'label' => 'Referral turnaround period', 'unit' => 'days',
                'min' => ReferralAging::MIN_DAYS, 'max' => ReferralAging::MAX_DAYS, 'default' => ReferralAging::DEFAULT_DAYS,
                'help' => 'A referral waiting on staff longer than this is marked overdue and the right people are reminded.'],
        ];
    }

    public static function value(string $key): int
    {
        $rule = self::definitions()[$key] ?? throw new \InvalidArgumentException('Unknown program rule: '.$key);
        $saved = SystemSetting::get($rule['setting']);
        if ($saved === null || ! is_numeric($saved)) {
            return $rule['default'];
        }

        return max($rule['min'], min($rule['max'], (int) $saved));
    }

    public static function sessionMinutes(): int
    {
        return self::value('session_minutes');
    }

    public static function sessionsPerDuty(): int
    {
        return self::value('sessions_per_duty');
    }

    public static function helpersPerAdviser(): int
    {
        return self::value('helpers_per_adviser');
    }

    public static function breakTimeoutMinutes(): int
    {
        return self::value('break_timeout_minutes');
    }

    public static function lastCallMinutes(): int
    {
        return self::value('last_call_minutes');
    }
}
