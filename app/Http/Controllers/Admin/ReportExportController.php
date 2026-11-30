<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminReportBuilder;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export (CSV) and print the Administrator report catalog. Every export and print is audited. */
class ReportExportController extends Controller
{
    public function __construct(private AdminReportBuilder $builder) {}

    public function export(Request $request, string $report): StreamedResponse
    {
        $data = $this->builder->build($report);
        app(AuditLogger::class)->record($request->user(), 'report_exported', 'reports', 'Report exported (CSV): '.$data['title'], $request);
        $filename = 'compass-'.$report.'-'.now('Asia/Manila')->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the file as UTF-8
            fputcsv($out, [$data['title']]);
            fputcsv($out, ['Period', $data['period']]);
            fputcsv($out, []);
            fputcsv($out, $data['columns']);
            foreach ($data['rows'] as $row) {
                // Cells never start with a formula character, so a spreadsheet cannot run them.
                fputcsv($out, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell, $row));
            }
            fputcsv($out, []);
            fputcsv($out, ['Note', $data['note']]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function print(Request $request, string $report): View
    {
        $data = $this->builder->build($report);
        app(AuditLogger::class)->record($request->user(), 'report_printed', 'reports', 'Report opened for printing: '.$data['title'], $request);

        return view('admin.reports.print', ['report' => $data, 'generatedAt' => now('Asia/Manila'), 'admin' => $request->user()]);
    }
}
