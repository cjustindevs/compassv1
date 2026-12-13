<?php

namespace App\Services;

use App\Models\{AuditLog, User};

class TechnicalDashboardSummary
{
    public function data(AnalyticsPeriod $period): array
    {
        $events = $period->constrain(AuditLog::query(), 'created_at');
        $security = (clone $events)->where(fn ($q) => $q->where('module', 'security')->orWhere('action', AuditLogger::ADMIN_LOGIN_FAILED))->count();
        $failedLogins = (clone $events)->where('action', AuditLogger::ADMIN_LOGIN_FAILED)->count();
        $health = 'Not monitored';
        $issues = [];
        try {
            $snapshot = app(SystemHealthMonitor::class)->snapshot();
            if (! in_array($snapshot['source'] ?? 'unavailable', ['preview', 'unavailable'], true)) {
                // Same rule as the System Health page: an optional service that is turned off does not make the system unknown.
                $services = collect($snapshot['services'] ?? []);
                $core = fn (string $status) => $services->contains(fn ($s) => ($s['core'] ?? false) && ($s['status'] ?? null) === $status);
                $health = $services->isEmpty() ? 'Unknown' : ($core('critical') ? 'Critical'
                    : ($services->contains(fn ($s) => in_array($s['status'] ?? null, ['warning', 'critical'], true)) ? 'Degraded'
                    : ($core('unknown') ? 'Unknown' : 'Operational')));
                $issues = $services->filter(fn ($s) => in_array($s['status'] ?? null, ['warning', 'critical'], true))->pluck('name')->values()->all();
            }
        } catch (\Throwable $error) { report($error); }

        return ['security_events' => $security, 'failed_admin_logins' => $failedLogins, 'health' => $health, 'health_issues' => $issues,
            'backup' => app(BackupCatalog::class)->summary(),
            'inactive' => User::where('is_active', false)->count(), 'total' => User::count(),
            'audit' => $period->series(AuditLog::whereIn('module', ['auth', 'authentication', 'users', 'security', 'system', 'backups']), 'created_at')];
    }
}
