<?php

namespace App\Support;

/**
 * The words on a pop-up's main button. Each one names where the button goes, so a
 * notice never says "continue" and then opens a different page.
 */
final class NotificationActionLabel
{
    public static function for(?string $link, ?string $role = null): string
    {
        $path = (string) parse_url((string) $link, PHP_URL_PATH);
        $query = (string) parse_url((string) $link, PHP_URL_QUERY);
        $is = fn (string $pattern) => preg_match('#^'.$pattern.'$#', rtrim($path, '/') ?: '/') === 1;

        return match (true) {
            $is('/helper/chat/\d+') && str_contains($query, 'referral=1') => 'Open the referral form',
            $is('/helper/chat(/\d+)?') || $is('/helper/session/\d+/chat') || $is('/helper/session/chat') => 'Open chat',
            $is('/session/chat') => $role === 'seeker' ? 'Back to chat' : 'Open chat',
            $is('/seeker/referrals') && str_contains($query, 'appointment=') => 'View my appointment',
            $is('/seeker/referrals') => 'View my referrals',
            $is('/seeker/referrals/\d+/support') => 'View my referral',
            $is('/seeker/requests(/\d+)?') => 'View my requests',
            $is('/request/matching') => 'Back to the waiting page',
            $is('/session/evaluation') => 'Rate my session',
            $is('/emergency') => 'Open emergency help',
            $is('/adviser/emergencies/\d+') => 'Open this emergency',
            $is('/adviser/emergencies') => 'Open emergencies',
            $is('/(adviser|moderator)/emergency/cases/[a-z_]+/\d+') => 'Open emergency coordination',
            $is('/moderator/emergency') => 'Open emergencies',
            $is('/adviser/referral/\d+') || $is('/professional/referral/\d+') => 'Open the referral',
            $is('/adviser/referrals') => 'Open referrals',
            $is('/professional/referrals') => 'Open My Seekers',
            $is('/moderator/referrals/unassigned') => 'Assign an Adviser',
            $is('/helper/referral/status/\d+') => 'View referral status',
            $is('/helper/cases(/\d+)?') || $is('/helper/session/\d+') => 'Review the request',
            $is('/moderator/queue') => 'Open the queue',
            $is('/notifications') => 'Open notifications',
            $is('/adviser/schedule') => 'View the schedule',
            $is('(/[a-z]+)?/dashboard') => 'Go to my dashboard',
            default => 'Open',
        };
    }
}
