<?php

namespace App\Http\Controllers;

use App\Services\PerformanceAnalytics;
use Illuminate\Http\Request;

class PerformanceAnalyticsController extends Controller
{
    public function __invoke(Request $request, PerformanceAnalytics $analytics)
    {
        $view = $request->user()->role === 'admin' ? 'analytics.admin' : 'analytics.index';

        return response()->view($view, $analytics->report($request) + ['admin' => $request->user()])
            ->header('Cache-Control', 'private, no-store');
    }
}
