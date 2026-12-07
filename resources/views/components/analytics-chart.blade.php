@props(['id' => null, 'title', 'description' => null, 'chart', 'link' => null, 'linkLabel' => 'View records', 'caption' => null, 'definition' => null])
{{--
    Single chart entry point (Chart.js, themed in resources/js/compass-charts.js).
    $chart: type (line|area|bar|column|stacked|donut|gauge|radar), labels, datasets[{label,data}],
            optional unit (' min', '%', ''), scale [min,max], samples [n], max (gauge), caption,
            rolling (bool: dashed 3-month rolling average on monthly trends),
            headline {value, label, change (percent or null = Not Applicable), compare} for the
            period-versus-previous-period figure (COMPASS paper, Performance Analytics).
    Hierarchy: title, then the headline number, then the chart. The values table is always rendered
    for screen readers but hidden on screen (admin revisions: no "View exact values" toggle); it is
    shown if the chart cannot load. Keyboard users move through the tooltips with the arrow keys.
    No data shows an empty state instead of drawing zeros.
--}}
@php
    $id = $id ?: 'chart-'.\Illuminate\Support\Str::slug($title).'-'.substr(md5(json_encode($chart)), 0, 6);
    $type = $chart['type'] ?? 'line';
    $unit = $chart['unit'] ?? '';
    $measured = ! empty($chart['scale']) || $unit !== '' || $type === 'gauge';
    $values = collect($chart['datasets'])->flatMap(fn ($d) => $d['data'])->filter(fn ($v) => $v !== null);
    $hasData = $values->isNotEmpty() && ($measured || $values->sum() > 0);
    $fmt = function ($v) use ($unit) {
        if ($v === null) return '—';
        $n = (float) $v;
        $text = floor($n) == $n ? number_format($n) : number_format($n, ($unit === '%' || abs($n) < 10) ? 1 : 0);
        return $text.($unit === '%' ? '%' : $unit);
    };
    $firstColumn = in_array($type, ['line', 'area', 'stacked'], true) ? 'Period' : 'Category';
    // One standard plot height (240px) so charts side by side line up; only long bar lists grow (up to 420px).
    $height = match ($type) { 'gauge' => 200, 'radar' => 280, 'bar' => max(240, min(420, (count($chart['datasets']) > 1 ? 34 : 28) * count($chart['labels']) + 40)), default => 240 };
    $totals = collect($chart['datasets'])->map(fn ($d) => ['label' => strtolower($d['label']), 'value' => array_sum(array_map('floatval', array_filter($d['data'], fn ($v) => $v !== null)))]);
    $headline = $chart['headline'] ?? null;
    $showTotals = $hasData && ! $measured && ! in_array($type, ['donut', 'radar'], true);
    $change = $headline && array_key_exists('change', $headline) ? $headline['change'] : false;
@endphp
<section {{ $attributes->merge(['class' => 'analytics-chart-card']) }} data-analytics-chart data-chart-type="{{ $type }}" aria-labelledby="{{ $id }}-title">
    <header class="analytics-card-heading">
        <div><h3 id="{{ $id }}-title">{{ $title }}</h3>@if($description)<p>{{ $description }}</p>@endif</div>
        @if($link)<a href="{{ $link }}" class="analytics-button">{{ $linkLabel }}</a>@endif
    </header>
    @if($showTotals)
        <div class="analytics-chart-summary analytics-headline">
            <p class="analytics-headline-main"><strong>{{ number_format($headline['value'] ?? $totals[0]['value']) }}</strong> <span>{{ $headline['label'] ?? $totals[0]['label'] }}</span></p>
            @if($change !== false)
                <p class="analytics-headline-change"><span class="analytics-change analytics-change--{{ \App\Services\PeriodComparison::direction($change) }}">@if($change !== null && $change != 0)<span aria-hidden="true">{{ $change > 0 ? '▲' : '▼' }}</span> @endif{{ \App\Services\PeriodComparison::format($change) }}</span> <span class="analytics-change-note">{{ $headline['compare'] ?? 'vs previous period' }}</span></p>
            @endif
            @if($totals->count() > 1)
                <p class="analytics-headline-extra">@foreach($totals->slice(1) as $total)<span><b>{{ number_format($total['value']) }}</b> {{ $total['label'] }}</span>@endforeach</p>
            @endif
        </div>
    @elseif($caption)
        <p class="analytics-chart-summary analytics-chart-caption">{{ $caption }}</p>
    @endif
    @if($hasData)
        <div class="analytics-chart-frame" data-chart-frame style="height:{{ $height }}px"><canvas id="{{ $id }}" role="img" aria-label="{{ $title }}. The values are listed in the table that follows."></canvas></div>
        <p class="analytics-chart-state" data-chart-state role="status">Loading chart…</p>
        <script type="application/json" data-chart-data>@json(\Illuminate\Support\Arr::except($chart, ['headline']))</script>
    @else
        <div class="analytics-chart-empty"><span class="analytics-chart-empty-icon" aria-hidden="true"><x-ui-icon name="bar-chart" :size="20" /></span><strong>No data for this period</strong><p>{{ $definition ?: 'Nothing was recorded for the selected filters.' }}</p></div>
    @endif
    @if($hasData)
    @if($definition)<p class="analytics-chart-definition">{{ $definition }}</p>@endif
    <div class="analytics-chart-data" data-chart-table><div class="analytics-table-scroll" role="region" aria-label="{{ $title }} values"><table><thead><tr><th scope="col">{{ $firstColumn }}</th>@foreach($chart['datasets'] as $dataset)<th scope="col">{{ $dataset['label'] }}</th>@endforeach @if(! empty($chart['samples']))<th scope="col">Records measured</th>@endif</tr></thead><tbody>@foreach($chart['labels'] as $index => $label)<tr><th scope="row">{{ $label }}</th>@foreach($chart['datasets'] as $dataset)<td>{{ $fmt($dataset['data'][$index] ?? null) }}</td>@endforeach @if(! empty($chart['samples']))<td>{{ $chart['samples'][$index] ?? '—' }}</td>@endif</tr>@endforeach</tbody></table></div></div>
    @endif
</section>
@once
    @vite('resources/js/compass-charts.js')
@endonce
