<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $report['title'] }} - COMPASS</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px; font-family: Inter, "Segoe UI", Arial, sans-serif; color: #1f2937; background: #fff; }
        .print-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding-bottom: 16px; border-bottom: 2px solid #087341; }
        .print-brand { display: flex; align-items: center; gap: 12px; }
        .print-brand img { height: 28px; width: auto; }
        .print-brand small { display: block; font-size: 11px; font-weight: 600; color: #087341; }
        .print-actions button, .print-actions a { min-height: 40px; padding: 8px 16px; border-radius: 10px; border: 1px solid #087341; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .print-actions button { background: #087341; color: #fff; }
        .print-actions a { color: #087341; background: #fff; margin-left: 8px; }
        h1 { margin: 24px 0 4px; font-size: 24px; }
        .print-meta { margin: 0 0 20px; font-size: 13px; color: #6b7280; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { background: #f0f8f2; font-weight: 700; color: #163b2d; }
        td:not(:first-child), th:not(:first-child) { text-align: right; }
        tr:last-child td { border-bottom: 0; }
        .print-note { margin: 16px 0 0; font-size: 12px; color: #6b7280; }
        .print-foot { margin-top: 28px; padding-top: 12px; border-top: 1px solid #e5e7eb; font-size: 11px; color: #6b7280; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .print-empty { padding: 24px; text-align: center; color: #6b7280; font-size: 14px; }
        @media (max-width: 640px) { body { padding: 16px; } .print-head { flex-wrap: wrap; } .table-wrap { overflow-x: auto; } }
        @media print { .print-actions { display: none; } body { padding: 0; } th { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <header class="print-head">
        <div class="print-brand">
            <img src="{{ asset('images/compass/logo-light.png') }}" alt="COMPASS">
            <small>Partnership with Project Dial-a-Friend</small>
        </div>
        <div class="print-actions">
            <button type="button" onclick="window.print()">Print</button>
            <a href="{{ route('admin.reports', ['section' => 'catalog']) }}">Back to reports</a>
        </div>
    </header>

    <h1>{{ $report['title'] }}</h1>
    <p class="print-meta">{{ $report['period'] }}</p>

    <div class="table-wrap">
        <table>
            <thead><tr>@foreach ($report['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td class="print-empty" colspan="{{ count($report['columns']) }}">No records in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="print-note">{{ $report['note'] }}</p>

    <footer class="print-foot">
        <span>Generated {{ $generatedAt->format('M j, Y g:i A') }} (Philippine time) by {{ $admin->name }}</span>
        <span>Confidential: for authorized COMPASS staff only.</span>
    </footer>
</body>
</html>
