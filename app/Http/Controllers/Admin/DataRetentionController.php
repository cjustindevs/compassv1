<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataRetention;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Data Retention: what COMPASS keeps, for how long, when each cleanup last ran, and a
 * "Run cleanup now" that previews what is due before removing it.
 */
class DataRetentionController extends Controller
{
    public function index(Request $request, DataRetention $retention): View
    {
        $status = $retention->status();
        $rules = collect($retention->definitions())->map(fn (array $rule, string $key) => $rule + [
            'key' => $key,
            'due' => $retention->due($key),
            'status' => $status[$key] ?? null,
        ])->values();

        return view('admin.data-retention.index', [
            'admin' => $request->user(),
            'rules' => $rules,
            'totalDue' => $rules->sum(fn ($rule) => $rule['due'] ?? 0),
            'retention' => $retention,
        ]);
    }

    public function run(Request $request, DataRetention $retention): RedirectResponse
    {
        $result = $retention->runAll($request->user());
        $done = collect($result['removed'])->filter()->map(fn (int $n, string $rule) => $retention->count($rule, $n));
        $labels = collect($result['failed'])->map(fn (string $rule) => $retention->definitions()[$rule]['label']);

        $redirect = redirect()->route('admin.data-retention')->with('retention_status', $done->isEmpty()
            ? 'Nothing was due. The run is recorded in the Audit Logs.'
            : 'Removed '.$done->join(', ', ' and ').'. The run is recorded in the Audit Logs.');

        return $labels->isEmpty() ? $redirect : $redirect->with('retention_error',
            'Could not run: '.$labels->join(', ', ' and ').'. Everything else ran. Check System Health, then try again.');
    }
}
