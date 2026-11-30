<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Repeated failed sign-ins to an Administrator account (wrong password or wrong authenticator code)
 * alert the other active Administrators once per 15 minutes, so a guessing attempt is noticed.
 */
class AdminSignInAlerts
{
    public function failed(User $admin, string $stage): void
    {
        $key = 'admin-signin-failures:'.$admin->id;
        Cache::add($key, 0, now()->addMinutes(15));
        $count = (int) Cache::increment($key);
        $threshold = max(2, (int) config('compass.admin_failed_login_alert', 5));
        if ($count !== $threshold) {
            return;
        }

        $what = $stage === 'code' ? 'wrong authenticator codes' : 'wrong passwords';
        app(AuditLogger::class)->record($admin, 'admin_signin_alert', 'authentication',
            $count.' failed Administrator sign-ins in 15 minutes ('.$what.').', request());
        foreach (User::where('role', 'admin')->where('is_active', true)->whereKeyNot($admin->id)->pluck('id') as $id) {
            Notification::create(['user_account_id' => $id, 'notification_type' => 'system', 'title' => 'Failed Administrator sign-ins',
                'message' => $count.' failed sign-ins ('.$what.') to the Administrator account of '.$admin->name.' in the last 15 minutes. If this was not them, deactivate the account in Users.',
                'link' => '/admin/audit-logs']);
        }
    }

    public function clear(User $admin): void
    {
        Cache::forget('admin-signin-failures:'.$admin->id);
    }
}
