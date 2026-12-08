<?php

namespace App\Services;

use App\Models\HelperSchedule;
use Illuminate\Support\Carbon;

/**
 * Live support hours follow the duty schedule (client decision): Moderators and Advisers set each
 * Helper's shift times (the form starts at 6:00 PM to 11:00 PM), and new sessions are accepted
 * while at least one active shift is open and not in its last 30 minutes. With duty hours not
 * enforced (testing), service is always open.
 */
class OperatingHoursService
{
    public const USUAL_HOURS = '6:00 PM to 11:00 PM';

    public function acceptsAssignments(?Carbon $at = null): bool
    {
        if (! config('app.enforce_duty_hours', false)) {
            return true;
        }
        $moment = $this->moment($at);

        return HelperSchedule::where('is_active', true)->whereDate('date', $moment->toDateString())->get()
            ->contains(fn (HelperSchedule $shift) => $shift->acceptsNewSessionsAt($moment));
    }

    /** Start of the next scheduled duty within two weeks, if any. */
    public function nextOpening(?Carbon $at = null): ?Carbon
    {
        $moment = $this->moment($at);

        return HelperSchedule::where('is_active', true)
            ->whereDate('date', '>=', $moment->toDateString())
            ->whereDate('date', '<=', $moment->copy()->addDays(14)->toDateString())
            ->get()
            ->map(fn (HelperSchedule $shift) => $shift->window()[0])
            ->filter(fn (Carbon $start) => $start->gt($moment))
            ->sort()
            ->first();
    }

    public function message(): string
    {
        $text = 'Live support runs during scheduled Helper duty hours, usually '.self::USUAL_HOURS.' Philippine time. New sessions start until '.\App\Support\ProgramRules::lastCallMinutes().' minutes before a duty ends.';
        if (config('app.enforce_duty_hours', false) && ! $this->acceptsAssignments() && ($next = $this->nextOpening())) {
            $text .= ' No Helper is on duty right now; the next duty starts '.$this->when($next).'.';
        }

        return $text.' Self-help and emergency resources are always available.';
    }

    private function when(Carbon $start): string
    {
        $now = $this->moment(null);
        $day = $start->isSameDay($now) ? 'today' : ($start->isSameDay($now->copy()->addDay()) ? 'tomorrow' : 'on '.$start->format('D, M j'));

        return $day.' at '.$start->format('g:i A');
    }

    private function moment(?Carbon $at): Carbon
    {
        return ($at ?? now())->copy()->setTimezone(config('app.schedule_timezone', 'Asia/Manila'));
    }
}
