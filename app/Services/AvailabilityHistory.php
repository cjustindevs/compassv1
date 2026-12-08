<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Availability on System Health. A check is saved every 5 minutes; each 5-minute slot is
 * "working", "partly working" or has no check at all. Slots without a check (the free Render
 * service asleep, a restart, or a database that could not be reached) count as no data, never
 * as time the site was working.
 */
class AvailabilityHistory
{
    public const SLOT_SECONDS = 300;

    public const KEEP_DAYS = 31;

    private const PROBLEMS = [
        'database_slow' => 'Database slow',
        'identity_vault' => 'Identity Vault unreachable',
        'cache' => 'Cache not storing values',
    ];

    public function __construct(private IdentityVaultService $vault)
    {
    }

    /** Run the checks and save one sample. Returns its status. */
    public function record(): string
    {
        $problems = [];
        $start = microtime(true);
        DB::connection()->select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);
        if ($ms > 500) {
            $problems[] = 'database_slow';
        }
        if (! $this->vault->isAvailable()) {
            $problems[] = 'identity_vault';
        }
        try {
            Cache::put('system-health:sample-probe', 'ok', 60);
            if (Cache::get('system-health:sample-probe') !== 'ok') {
                $problems[] = 'cache';
            }
        } catch (Throwable) {
            $problems[] = 'cache';
        }

        $status = $problems ? 'degraded' : 'up';
        DB::table('health_samples')->insert([
            'sampled_at' => now(),
            'status' => $status,
            'database_ms' => $ms,
            'problems' => $problems ? json_encode($problems) : null,
        ]);

        return $status;
    }

    /**
     * @return array{since: ?CarbonImmutable, windows: list<array<string, mixed>>, strip: list<array<string, mixed>>, problems: list<string>}
     */
    public function summary(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rows = DB::table('health_samples')
            ->where('sampled_at', '>=', $now->subDays(30))
            ->orderBy('sampled_at')
            ->get(['sampled_at', 'status', 'problems']);
        $first = DB::table('health_samples')->min('sampled_at');
        $since = $first ? CarbonImmutable::parse($first) : null;

        // Worst status in each 5-minute slot.
        $slots = [];
        foreach ($rows as $row) {
            $slot = intdiv(CarbonImmutable::parse($row->sampled_at)->getTimestamp(), self::SLOT_SECONDS);
            $slots[$slot] = ($slots[$slot] ?? 'up') === 'degraded' || $row->status !== 'up' ? 'degraded' : 'up';
        }

        $windows = [];
        foreach (['Last 24 hours' => 1, 'Last 7 days' => 7, 'Last 30 days' => 30] as $label => $days) {
            // Periods that reach back before the first check are measured from that check.
            $fromSlot = intdiv($now->subDays($days)->getTimestamp(), self::SLOT_SECONDS);
            $sinceSlot = $since ? intdiv($since->getTimestamp(), self::SLOT_SECONDS) : $fromSlot;
            $firstSlot = max($fromSlot, $sinceSlot);
            $lastSlot = intdiv($now->getTimestamp(), self::SLOT_SECONDS);
            $inWindow = array_filter($slots, fn ($slot) => $slot >= $firstSlot && $slot <= $lastSlot, ARRAY_FILTER_USE_KEY);
            $checked = count($inWindow);
            $possible = max(1, $lastSlot - $firstSlot + 1);
            $up = count(array_filter($inWindow, fn ($status) => $status === 'up'));
            $windows[] = [
                'label' => $label,
                'checked' => $checked,
                'working' => $checked ? $this->percent($up, $checked) : null,
                'partly' => $checked ? $this->percent($checked - $up, $checked) : null,
                'coverage' => $since ? $this->percent(min($checked, $possible), $possible) : null,
                'partial' => $sinceSlot > $fromSlot,
            ];
        }

        // Last 24 hours in 30-minute blocks for the strip.
        $strip = [];
        $blockSlots = 6;
        $endSlot = intdiv($now->getTimestamp(), self::SLOT_SECONDS);
        $startSlot = $endSlot - 48 * $blockSlots + 1;
        for ($block = 0; $block < 48; $block++) {
            $from = $startSlot + $block * $blockSlots;
            $found = array_filter($slots, fn ($slot) => $slot >= $from && $slot < $from + $blockSlots, ARRAY_FILTER_USE_KEY);
            $state = ! $found ? 'none' : (in_array('degraded', $found, true) ? 'degraded' : 'up');
            $begins = CarbonImmutable::createFromTimestamp($from * self::SLOT_SECONDS)->timezone('Asia/Manila');
            $strip[] = [
                'state' => $state,
                'label' => $begins->format('M j, g:i A').' to '.$begins->addMinutes(30)->format('g:i A').': '
                    .match ($state) {
                        'up' => 'working',
                        'degraded' => 'partly working',
                        default => 'no data',
                    }.($found ? ' ('.count($found).' of 6 checks)' : ''),
            ];
        }

        $problems = $rows->filter(fn ($row) => $row->problems && CarbonImmutable::parse($row->sampled_at)->greaterThan($now->subDay()))
            ->flatMap(fn ($row) => json_decode($row->problems, true) ?: [])
            ->unique()->map(fn ($key) => self::PROBLEMS[$key] ?? $key)->values()->all();

        return ['since' => $since, 'windows' => $windows, 'strip' => $strip, 'problems' => $problems];
    }

    /** One decimal place, never rounded up to 100 while anything was missing. */
    private function percent(int $part, int $whole): float
    {
        $value = floor(1000 * $part / $whole) / 10;

        return $part < $whole ? min($value, 99.9) : $value;
    }
}
