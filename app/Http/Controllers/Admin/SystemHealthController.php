<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AvailabilityHistory;
use App\Services\SystemHealthMonitor;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class SystemHealthController extends Controller
{
    /**
     * Display the read-only infrastructure monitoring overview.
     */
    public function __invoke(Request $request, SystemHealthMonitor $monitor, AvailabilityHistory $history): View
    {
        $loadFailed = false;
        try {
            $availability = $history->summary();
        } catch (Throwable $exception) {
            report($exception);
            $availability = null;
        }

        try {
            $health = $this->prepareSnapshot($monitor->snapshot());
        } catch (Throwable $exception) {
            report($exception);
            $loadFailed = true;
            $health = $this->emptySnapshot();
        }

        return view('admin.system-health.index', [
            'admin' => $request->user(),
            'health' => $health,
            'loadFailed' => $loadFailed,
            'availability' => $availability,
        ]);
    }

    /**
     * @param  array<string, mixed>  $health
     * @return array<string, mixed>
     */
    private function prepareSnapshot(array $health): array
    {
        $services = collect($health['services'])->map(function (array $service): array {
            $status = in_array($service['status'] ?? null, ['healthy', 'warning', 'critical', 'unknown'], true)
                ? $service['status']
                : 'unknown';

            return [
                ...$service,
                'status' => $status,
                'statusLabel' => ucfirst($status),
            ];
        })->values();

        $health['services'] = $services;
        $health['overallStatus'] = $this->overallStatus($services->all());
        $health['activeIncidentCount'] = count($health['incidents'] ?? []);
        $health['checks'] = $health['checks'] ?? [];
        $health['failedChecks'] = collect($health['checks'])->where('ok', false)->count();
        $health['environment'] = $health['environment'] ?? [];

        return $health;
    }

    /**
     * @param  array<int, array<string, mixed>>  $services
     * @return array{key: string, label: string}
     */
    private function overallStatus(array $services): array
    {
        $statuses = collect($services);

        if ($statuses->contains(fn (array $service): bool => ($service['core'] ?? false) && $service['status'] === 'critical')) {
            return ['key' => 'critical', 'label' => 'Critical'];
        }

        if ($statuses->contains(fn (array $service): bool => in_array($service['status'], ['warning', 'critical'], true))) {
            return ['key' => 'warning', 'label' => 'Degraded'];
        }

        // An optional service that is simply turned off (for example voice calls) does not make the system unknown.
        if ($statuses->contains(fn (array $service): bool => ($service['core'] ?? false) && $service['status'] === 'unknown')) {
            return ['key' => 'unknown', 'label' => 'Unknown'];
        }

        return ['key' => 'healthy', 'label' => 'Operational'];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySnapshot(): array
    {
        return [
            'source' => 'unavailable',
            'services' => collect(),
            'incidents' => [],
            'checks' => [],
            'failedChecks' => 0,
            'environment' => [],
            'activeIncidentCount' => 0,
            'overallStatus' => ['key' => 'unknown', 'label' => 'Unknown'],
        ];
    }
}
