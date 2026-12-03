@props(['chart', 'smooth' => false])
{{-- Legacy dashboard chart shape ({title, values, definition, unit?}) mapped onto x-analytics-chart. --}}
@php
    $title = $chart['title'];
    $lower = strtolower($title);
    $values = $chart['values'];
    $isTrend = str_contains($lower, 'trend');
    $isScore = in_array($chart['unit'] ?? '', ['Rating / 5', 'Scale 1–5'], true) || str_contains($lower, 'competency');
    $isDistribution = str_contains($lower, 'status') || str_contains($lower, 'role') || str_contains($lower, 'severity') || str_contains($lower, 'risk');
    $type = match (true) { $isTrend => 'area', $isDistribution => 'donut', default => 'bar' };
    $isWorkload = str_contains($lower, 'workload');
    $series = match (true) { $isScore => 'Average score (1–5)', $isWorkload => 'Completed sessions', default => 'Records' };
    $caption = match (true) {
        $isTrend && $isScore => 'Monthly average · Scale 1–5',
        $isTrend => 'Selected period · Philippine Time',
        $isScore => 'Average score · Scale 1–5',
        $isWorkload => 'Sessions completed in the selected period',
        str_contains($lower, 'categor') => 'Selected period',
        default => 'Current recorded status',
    };
    $spec = [
        'type' => $type,
        'labels' => array_map('strval', array_keys($values)),
        'datasets' => [['label' => $series, 'data' => array_values($values)]],
        'unit' => '',
    ];
    if ($isScore) $spec['scale'] = $type === 'bar' ? [0, 5] : [1, 5];
    // Monthly count trends ("Jan 2026") also show the paper's three-month rolling average.
    $monthly = count($values) >= 3 && collect(array_keys($values))->every(fn ($label) => (bool) preg_match('/^[A-Z][a-z]{2} \d{4}$/', (string) $label));
    if ($isTrend && ! $isScore && $monthly) $spec['rolling'] = true;
    // Categories are not statuses: one brand green for every bar (QA), never the status colours.
    if (str_contains($lower, 'categor') && $type === 'bar') $spec['datasets'][0]['colors'] = array_fill(0, count($values), '#087341');
@endphp
<x-analytics-chart class="co-chart {{ $isTrend ? 'co-trend' : '' }}" :title="$title" :description="$caption" :chart="$spec" :definition="$chart['definition'] ?? null" />
