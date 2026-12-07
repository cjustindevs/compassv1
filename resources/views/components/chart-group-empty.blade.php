{{--
    One short message for a chart group where no chart has data (UI plan: empty data took a lot of space).
    Place it inside the group (.analytics-chart-grid or .co-charts). It stays hidden while any chart in the
    group has data; when none do, CSS in compass-system.css hides the empty chart cards and shows this instead.
--}}
<div class="chart-group-empty">
    <span class="chart-group-empty-icon" aria-hidden="true"><x-ui-icon name="bar-chart" :size="20" /></span>
    <div><strong>No data for these dates yet</strong><p>{{ $slot->isEmpty() ? 'These charts appear once records exist in the selected period. Try a longer date range.' : $slot }}</p></div>
</div>
