@props(['report'])

@php
    $searchText = Str::lower(implode(' ', [
        $report['title'],
        $report['categoryLabel'],
        $report['description'],
        $report['sourceLabel'],
    ]));
    $outputs = collect([
        $report['viewable'] ? 'viewable' : null,
        $report['exportable'] ? 'exportable' : null,
        $report['printable'] ? 'printable' : null,
    ])->filter()->implode(' ');
@endphp

<article
    class="report-card"
    data-report-card
    data-report-id="{{ $report['id'] }}"
    data-report-category="{{ $report['category'] }}"
    data-report-updated="{{ $report['updatedAtTimestamp'] ?? '' }}"
    data-report-outputs="{{ $outputs }}"
    data-report-search="{{ $searchText }}"
    data-report-records="{{ $report['sourceRecordCount'] }}"
>
    <header class="report-card-header">

        <span class="report-category-badge">{{ $report['categoryLabel'] }}</span>
    </header>

    <div class="report-card-copy">
        <h2>{{ $report['title'] }}</h2>
        <p>{{ $report['description'] }}</p>
    </div>

    <footer class="report-card-footer">
        @if ($report['updatedAt'])
            <time datetime="{{ $report['updatedAtIso'] }}" title="Latest source activity: {{ $report['updatedAtTitle'] }}">
                {{ $report['updatedLabel'] }}
            </time>
        @else
            <span>{{ $report['updatedLabel'] }}</span>
        @endif

        <div class="report-card-actions" aria-label="Actions for {{ $report['title'] }}">
            <button
                type="button"
                data-report-view
                data-report-title="{{ $report['title'] }}"
                data-report-description="{{ $report['description'] }}"
                data-report-category-label="{{ Str::headline($report['category']) }}"
                data-report-source="{{ $report['sourceLabel'] }}"
                data-report-record-count="{{ $report['sourceRecordCount'] }}"
                data-report-updated-label="{{ $report['updatedLabel'] }}"
                data-report-sensitive="{{ $report['sensitive'] ? 'true' : 'false' }}"
                aria-label="View {{ $report['title'] }} catalog preview"
                title="View report preview"
            >
                <x-admin.icon name="file-text" :size="17" />
            </button>
            @if ($report['exportable'] && filled($report['exportUrl'] ?? null))
                <a href="{{ $report['exportUrl'] }}" aria-label="Export {{ $report['title'] }} as CSV" title="Export (CSV)" data-report-export>
                    <x-admin.icon name="file-spreadsheet" :size="17" />
                </a>
            @endif
            @if ($report['printable'] && filled($report['printUrl'] ?? null))
                <a href="{{ $report['printUrl'] }}" target="_self" aria-label="Print {{ $report['title'] }}" title="Print" data-report-print>
                    <x-admin.icon name="printer" :size="17" />
                </a>
            @endif
        </div>
    </footer>
</article>
