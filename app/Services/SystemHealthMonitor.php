<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\StaffMail;
use App\Models\VoiceCall;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Real checks run when the System Health page opens (no outside monitoring service):
 * services, problems from the last 24 hours, and settings that weaken security.
 */
class SystemHealthMonitor
{
    public const SCHEDULER_KEY = 'system-health:scheduler-last-run';

    public function snapshot(): array
    {
        return [
            'source' => 'live',
            'updatedAt' => CarbonImmutable::now('Asia/Manila'),
            'services' => [
                $this->web(),
                $this->database('Database', config('database.default')),
                $this->database('Identity Vault database', 'identity_vault'),
                $this->scheduler(),
                $this->mail(),
                $this->voice(),
                $this->recordings(),
                $this->cache(),
                $this->disk(),
            ],
            'incidents' => $this->incidents(),
            'checks' => $this->configurationChecks(),
            'environment' => [
                ['label' => 'Environment', 'value' => app()->environment()],
                ['label' => 'PHP', 'value' => PHP_VERSION],
                ['label' => 'Laravel', 'value' => app()->version()],
                ['label' => 'Database driver', 'value' => (string) config('database.connections.'.config('database.default').'.driver')],
                ['label' => 'Time zone', 'value' => (string) config('app.timezone')],
                ['label' => 'Checked at', 'value' => CarbonImmutable::now('Asia/Manila')->format('M j, Y g:i:s A').' PHT'],
            ],
        ];
    }

    private function service(string $id, string $name, string $status, string $metric, bool $core = true): array
    {
        return compact('id', 'name', 'status', 'metric', 'core');
    }

    private function web(): array
    {
        return $this->service('server', 'Web application', 'healthy', 'Responding · PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION);
    }

    private function database(string $name, ?string $connection): array
    {
        $id = 'db-'.($connection ?: 'default');
        try {
            // Connect first: opening the connection (and waking a free cloud database that went to sleep
            // after a few idle minutes) is a one-off, not slowness. Only the query round trip is timed.
            $db = DB::connection($connection);
            $db->getPdo();
            $start = microtime(true);
            $db->select('select 1');
            $ms = (int) round((microtime(true) - $start) * 1000);

            return $this->service($id, $name, $ms > 500 ? 'warning' : 'healthy', 'Connected · '.$ms.' ms'.($ms > 500 ? ' (slow)' : ''));
        } catch (Throwable $e) {
            return $this->service($id, $name, 'critical', 'Cannot connect');
        }
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::SCHEDULER_KEY);
        if (! $last) {
            return $this->service('scheduler', 'Background tasks', 'critical', 'Not running (matching, reminders and clean-up are paused)');
        }
        $minutes = (int) floor((now()->timestamp - (int) $last) / 60);
        $status = $minutes <= 3 ? 'healthy' : ($minutes <= 15 ? 'warning' : 'critical');

        return $this->service('scheduler', 'Background tasks', $status, $minutes < 1 ? 'Ran less than a minute ago' : 'Last ran '.$minutes.' min ago');
    }

    private function mail(): array
    {
        if (! Schema::hasTable('staff_mail_outbox')) {
            return $this->service('mail', 'Email delivery', 'unknown', 'Outbox not set up');
        }
        $since = now()->subDay();
        $sent = StaffMail::whereNotNull('sent_at')->where('sent_at', '>=', $since)->count();
        $failures = StaffMail::whereNull('sent_at')->whereNotNull('failure_code')->where('failure_code', '!=', 'non_deliverable_address')->where('updated_at', '>=', $since);
        $failed = (clone $failures)->count();
        // A failure is old news once a later email went out: the provider works again (for example after the settings were fixed).
        $lastSent = StaffMail::whereNotNull('sent_at')->max('sent_at');
        $unresolved = $lastSent ? (clone $failures)->where('updated_at', '>', $lastSent)->count() : $failed;
        $stuck = StaffMail::whereNull('sent_at')->whereNull('failure_code')->where('available_at', '<=', now()->subMinutes(15))->count();
        $schedulerStopped = $stuck && now()->timestamp - (int) Cache::get(self::SCHEDULER_KEY, 0) > 900;
        $status = $unresolved > 0 || $stuck > 0 ? 'warning' : 'healthy';
        $detail = $sent.' sent · '.$failed.' failed (24h)';
        if ($failed && ! $unresolved) {
            $detail .= ' · delivering again since '.\Illuminate\Support\Carbon::parse($lastSent)->timezone('Asia/Manila')->format('M j, g:i A');
        }
        if ($stuck) {
            $detail .= ' · '.$stuck.' waiting over 15 min'.($schedulerStopped ? ' because background tasks are not running' : '');
        }

        return $this->service('mail', 'Email delivery', $status, $detail);
    }

    private function voice(): array
    {
        try {
            $state = app(VoiceConfiguration::class)->availability();
        } catch (Throwable $e) {
            $state = 'error';
        }
        [$status, $label] = match ($state) {
            'ready' => ['healthy', 'Relay ready'],
            'preparing' => ['warning', 'Relay preparing'],
            'disabled' => ['unknown', 'Voice calls turned off'],
            'configuration_missing' => ['warning', 'Relay settings missing'],
            'relay_unavailable' => ['critical', 'Relay unavailable (calls cannot connect)'],
            default => ['critical', 'Relay check failed'],
        };

        return $this->service('voice', 'Voice calls', $status, $label, false);
    }

    /** Where voice call recordings are stored (Render's own disk is wiped on every deploy). */
    private function recordings(): array
    {
        if (! config('voice.enabled')) {
            return $this->service('recordings', 'Call recordings', 'unknown', 'Voice calls turned off', false);
        }
        try {
            $state = app(VoiceRecordingService::class)->storageStatus();
        } catch (Throwable $e) {
            $state = ['ok' => false, 'text' => 'Storage check failed'];
        }

        return $this->service('recordings', 'Call recordings', $state['ok'] ? 'healthy' : 'warning', $state['text'], false);
    }

    private function cache(): array
    {
        try {
            $key = 'system-health:probe';
            Cache::put($key, 'ok', 30);
            $ok = Cache::get($key) === 'ok';

            return $this->service('cache', 'Cache and sessions', $ok ? 'healthy' : 'critical', $ok ? 'Working · '.config('cache.default').' store' : 'Not storing values');
        } catch (Throwable $e) {
            return $this->service('cache', 'Cache and sessions', 'critical', 'Not available');
        }
    }

    private function disk(): array
    {
        $total = @disk_total_space(storage_path());
        $free = @disk_free_space(storage_path());
        if (! $total || $free === false) {
            return $this->service('disk', 'Server disk', 'unknown', 'Size not available', false);
        }
        $used = (int) round(100 * ($total - $free) / $total);
        $status = $used >= 95 ? 'critical' : ($used >= 85 ? 'warning' : 'healthy');

        return $this->service('disk', 'Server disk', $status, $used.'% used · '.number_format($free / 1073741824, 1).' GB free', false);
    }

    /** Problems recorded in the last 24 hours, newest first. */
    private function incidents(): array
    {
        $since = now()->subDay();
        $items = collect();
        if (Schema::hasTable('staff_mail_outbox')) {
            $failed = StaffMail::whereNull('sent_at')->whereNotNull('failure_code')->where('failure_code', '!=', 'non_deliverable_address')->where('updated_at', '>=', $since)->latest('updated_at')->limit(5)->get();
            foreach ($failed as $mail) {
                $items->push(['id' => 'mail-'.$mail->id, 'service' => 'Email', 'severity' => 'warning', 'at' => $mail->updated_at,
                    'message' => 'An email could not be delivered ('.str_replace('_', ' ', $mail->failure_code).').']);
            }
        }
        if (Schema::hasTable('voice_calls')) {
            $calls = VoiceCall::where('status', 'failed')->where('updated_at', '>=', $since)->count();
            if ($calls) {
                $items->push(['id' => 'voice-failed', 'service' => 'Voice calls', 'severity' => $calls >= 5 ? 'critical' : 'warning',
                    'at' => VoiceCall::where('status', 'failed')->latest('updated_at')->value('updated_at'),
                    'message' => $calls.' '.($calls === 1 ? 'call' : 'calls').' could not connect.']);
            }
        }
        foreach (AuditLog::where('action', 'admin_signin_alert')->where('created_at', '>=', $since)->latest()->limit(5)->get() as $alert) {
            $items->push(['id' => 'signin-'.$alert->id, 'service' => 'Administrator sign-in', 'severity' => 'critical', 'at' => $alert->created_at,
                'message' => $alert->description ?: 'Repeated failed Administrator sign-ins.']);
        }
        $scheduler = Cache::get(self::SCHEDULER_KEY);
        if (! $scheduler || now()->timestamp - (int) $scheduler > 900) {
            $items->push(['id' => 'scheduler', 'service' => 'Background tasks', 'severity' => 'critical', 'at' => now(),
                'message' => 'Background tasks are not running, so automatic matching, reminders and clean-up are paused. On Render, set RUN_SCHEDULER=true.']);
        }

        return $items->sortByDesc(fn ($i) => $i['at']?->getTimestamp() ?? 0)->values()
            ->map(fn ($i) => ['id' => $i['id'], 'service' => $i['service'], 'severity' => $i['severity'], 'message' => $i['message'],
                'time' => $i['at'] ? $i['at']->copy()->timezone('Asia/Manila')->format('M j, g:i A') : ''])
            ->all();
    }

    /** Email links use APP_URL; on Render it must match the address the site runs at. */
    private function emailLinkCheck(): array
    {
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $live = strtolower((string) (config('voice.render_hostname') ?: request()->getHost()));
        $ok = $appHost !== '' && ($appHost === $live || ! str_ends_with($live, '.onrender.com'));

        return ['label' => 'Email links', 'ok' => $ok, 'detail' => $ok
            ? 'Links in emails open '.config('app.url')
            : 'Links in emails open '.config('app.url').' but the site runs at https://'.$live.'. Set APP_URL on Render to https://'.$live.'.'];
    }

    /** Settings that weaken security or leave testing behaviour on. */
    /** Helper certificates must live in the R2 bucket in production: Render's own disk is wiped on every deploy. */
    private function certificateStorageCheck(bool $production): array
    {
        $disk = \App\Services\HelperVerificationDocuments::diskName();
        $remote = config('filesystems.disks.'.$disk.'.driver') === 's3';

        return ['label' => 'Helper certificates', 'ok' => $remote || ! $production, 'detail' => $remote
            ? 'Stored in the private Cloudflare R2 bucket'
            : ($production ? "Stored on the server's own disk, which is wiped on every deploy. Fill in the AWS_* settings for the R2 bucket." : 'Stored on this computer (local copy)')];
    }

    private function configurationChecks(): array
    {
        $production = app()->environment('production');
        $checks = [
            ['label' => 'Debug mode', 'ok' => ! config('app.debug'), 'detail' => config('app.debug') ? 'On: error pages show internal details. Set APP_DEBUG=false.' : 'Off'],
            ['label' => 'HTTPS address', 'ok' => str_starts_with((string) config('app.url'), 'https://') || ! $production, 'detail' => str_starts_with((string) config('app.url'), 'https://') ? 'Site address uses HTTPS' : ($production ? 'APP_URL does not start with https://' : 'Not required on this local copy')],
            $this->emailLinkCheck(),
            ['label' => 'Secure cookies', 'ok' => (bool) config('session.secure') || ! $production, 'detail' => config('session.secure') ? 'Sign-in cookies only travel over HTTPS' : ($production ? 'Set SESSION_SECURE_COOKIE=true' : 'Not required on this local copy')],
            ['label' => 'Administrator two-factor', 'ok' => (bool) config('compass.admin_two_factor_required'), 'detail' => config('compass.admin_two_factor_required') ? 'Required for Administrators' : 'Not required. Set ADMIN_TWO_FACTOR_REQUIRED=true'],
            ['label' => 'Helper duty rules', 'ok' => ! config('app.relax_duty_hours'), 'detail' => config('app.relax_duty_hours') ? 'Testing mode: verification, duty and readiness checks are skipped (RELAX_DUTY_HOURS=true)' : 'Enforced'],
            ['label' => 'Demo accounts', 'ok' => ! config('compass.run_seed_demo'), 'detail' => config('compass.run_seed_demo') ? 'Demo accounts with known passwords are created on start (RUN_SEED_DEMO=true)' : 'Not created on start'],
            $this->certificateStorageCheck($production),
        ];

        return array_map(fn ($c) => $c + ['status' => $c['ok'] ? 'healthy' : 'warning'], $checks);
    }
}
