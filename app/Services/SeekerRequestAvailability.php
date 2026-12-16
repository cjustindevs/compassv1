<?php

namespace App\Services;

/**
 * Whether a Seeker may start a new request right now: at least one Helper must be able to take a
 * session (on duty, readiness passed, set Available, free capacity), and matching must be open.
 */
class SeekerRequestAvailability
{
    public const DEFAULT_MESSAGE = 'A peer Helper has to be on duty to start a request. Please try again later.';

    /** Null when a request can be started; otherwise the message the pop-up shows. */
    public function blockedReason(): ?string
    {
        if (! config('app.require_available_helper', true)) {
            return null;
        }
        if (! config('app.relax_duty_hours', false) && ! app(OperatingHoursService::class)->acceptsAssignments()) {
            return self::DEFAULT_MESSAGE.' '.app(OperatingHoursService::class)->message();
        }

        return app(HelperMatchingService::class)->countEligibleHelpers('low') > 0 ? null : self::DEFAULT_MESSAGE;
    }
}
