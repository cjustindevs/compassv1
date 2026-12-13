{{-- Performance Analytics (COMPASS paper 4.4, Table 16). Data: App\Services\PerformanceAnalytics. --}}
@php
    $self = route('performance.analytics');
    $customDates = request('period') === 'custom' || request()->filled('from');
    $hasSemester = config('analytics.semester_start') && config('analytics.semester_end');
    $chips = \App\Support\FilterChips::from(request(), ['helper_id' => 'Helper', 'risk' => 'Risk', 'concern_id' => 'Concern']);
    $chips = array_map(function ($chip) use ($helperOptions, $concernOptions) {
        if (str_starts_with($chip['label'], 'Helper: ')) $chip['label'] = 'Helper: '.($helperOptions->firstWhere('id', (int) substr($chip['label'], 8))?->full_name ?: 'Name not recorded');
        if (str_starts_with($chip['label'], 'Concern: ')) $chip['label'] = 'Concern: '.$concernOptions->firstWhere('id', (int) substr($chip['label'], 9))?->concern_name;
        return $chip;
    }, $chips);
    // The admin area has its own button styles.
    [$primary, $secondary] = auth()->user()->role === 'admin' ? ['analytics-button analytics-button-primary', 'analytics-button'] : ['btn-primary', 'btn-secondary'];
    $sections = [
        ['id' => 'service', 'title' => 'Service delivery', 'text' => 'How quickly requests are answered, and how many sessions are completed.',
            'indicators' => ['total', 'completed', 'cancelled', 'completion_rate', 'waiting_minutes', 'response_minutes', 'duration_minutes'],
            'charts' => [['speed', 'Waiting and response time', 'Monthly average in minutes. Lower is better.'], ['concerns', 'Requests by concern', 'Requests submitted in the selected period.']]],
        ['id' => 'helpers', 'title' => 'Helper workload and duty', 'text' => 'How sessions and duty hours are shared among Helpers.',
            'indicators' => ['workload', 'average_duty_hours', 'documentation_rate'],
            'charts' => [['workload', 'Helper workload distribution', 'Sessions each Helper completed in the selected period.'], ['duty', 'Duty hours', 'Scheduled hours compared with hours attended, per Helper.']]],
        ['id' => 'competency', 'title' => 'Competency and satisfaction', 'text' => 'How Advisers and Help Seekers rate the support given.',
            'indicators' => ['competency', 'satisfaction'],
            'charts' => [['quality', 'Competency and satisfaction trend', 'Monthly average on a 1 to 5 scale.'], ['skills', 'Competency by skill', 'Average score in the selected period, lowest first.']]],
        ['id' => 'safety', 'title' => 'Referrals and safety', 'text' => 'How often cases need a referral or emergency attention.',
            'indicators' => ['referral_rate', 'referral_approval_rate', 'emergency_rate'],
            'charts' => [['risks', 'Sessions by risk level', 'Recorded risk level of sessions in the selected period.'], ['referrals', 'Referrals by status', 'Current status of referrals made in the selected period.']]],
    ];
@endphp
<div class="pa-page">
    <x-ui.page-header title="Performance Analytics" :description="$scope.'. '.$period.', compared with '.$previousPeriod.'.'">
        <x-slot:actions><button type="button" class="{{ $secondary }} pa-measures-open" data-dialog-open="paMeasures"><x-ui-icon name="info" :size="16" /> Measures and formulas</button><a class="{{ $secondary }}" href="{{ route(auth()->user()->role.'.reports', $dates) }}">Open reports</a></x-slot:actions>
    </x-ui.page-header>
    @if($errors->any())<p class="pa-notice" role="alert">{{ $errors->first() }}</p>@endif

    <form method="GET" action="{{ $self }}" class="pa-filters" aria-label="Analytics filters" data-pa-filters>
        <label>Period<select name="period">@foreach(['today' => 'Today', 'weekly' => 'Last 7 days', 'monthly' => 'Last 30 days', 'quarterly' => 'Last 90 days', 'semester' => 'Semester', 'yearly' => 'Last year', 'all' => 'All time', 'custom' => 'Custom dates'] as $value => $label)@continue($value === 'semester' && ! $hasSemester)<option value="{{ $value }}" @selected(($customDates ? 'custom' : request('period', 'monthly')) === $value)>{{ $label }}</option>@endforeach</select></label>
        <label data-pa-custom @unless($customDates) hidden @endunless>From<input type="date" name="from" value="{{ $dates['from'] }}" required @disabled(! $customDates)></label>
        <label data-pa-custom @unless($customDates) hidden @endunless>To<input type="date" name="to" value="{{ $dates['to'] }}" max="{{ now('Asia/Manila')->toDateString() }}" required @disabled(! $customDates)></label>
        <label>Helper<select name="helper_id"><option value="">All Helpers</option>@foreach($helperOptions as $helper)<option value="{{ $helper->id }}" @selected((int) request('helper_id') === $helper->id)>{{ $helper->full_name ?: 'Name not recorded' }}</option>@endforeach</select></label>
        <label>Risk level<select name="risk"><option value="">All levels</option>@foreach(['low', 'moderate', 'high', 'emergency'] as $risk)<option value="{{ $risk }}" @selected(request('risk') === $risk)>{{ ucfirst($risk) }}</option>@endforeach</select></label>
        <label>Concern<select name="concern_id"><option value="">All concerns</option>@foreach($concernOptions as $concern)<option value="{{ $concern->id }}" @selected((int) request('concern_id') === $concern->id)>{{ $concern->concern_name }}</option>@endforeach</select></label>
        <div class="pa-filter-buttons"><button type="submit" class="{{ $primary }}">Apply</button><a class="{{ $secondary }}" href="{{ $self }}">Reset</a></div>
    </form>
    <x-ui.filter-chips :chips="$chips" :reset-href="$self" />

    @if($fallback)
        <p class="pa-notice" role="status"><x-ui-icon name="info" :size="18" /><span>Nothing was recorded in the last 30 days, so this shows the latest available records: <strong>{{ $period }}</strong>.</span></p>
    @elseif($empty)
        <p class="pa-notice" role="status"><x-ui-icon name="info" :size="18" /><span>No sessions were recorded for these filters.@if($hasRecords) <a href="{{ $self }}">Show the latest available records</a>@endif</span></p>
    @endif

    <nav class="pa-jump" aria-label="Sections on this page" data-pa-jump><a href="#overview" aria-current="true">Overview</a>@foreach($sections as $section)<a href="#{{ $section['id'] }}">{{ $section['title'] }}</a>@endforeach</nav>

    <section class="pa-section" id="overview" aria-labelledby="overview-title">
        <header><h2 id="overview-title">Overview</h2><p>The six months ending with the selected period, and what changed most.</p></header>
        <div class="pa-overview">
            <x-analytics-chart title="Monthly performance trend" description="Requests submitted, sessions completed and sessions cancelled each month." :chart="$charts['monthly']" />
            <div class="pa-changes">
                <h3>What changed most</h3>
                @if($highlights)
                    <p>Compared with {{ $previousPeriod }}</p>
                    <ul>@foreach($highlights as $item)<li class="pa-change pa-change--{{ $item['tone'] }}"><strong>{{ $item['label'] }} {{ $item['direction'] }} {{ $item['percent'] }}</strong><span>From {{ $item['from'] }} to {{ $item['to'] }}</span></li>@endforeach</ul>
                @else
                    <p>There are not enough records in both periods to compare fairly. Choose a longer period to see changes.</p>
                @endif
            </div>
        </div>
    </section>

    @foreach($sections as $section)
        <section class="pa-section" id="{{ $section['id'] }}" aria-labelledby="{{ $section['id'] }}-title">
            <header><h2 id="{{ $section['id'] }}-title">{{ $section['title'] }}</h2><p>{{ $section['text'] }}</p></header>
            <dl class="pa-tiles">
                @foreach($section['indicators'] as $key)
                    @php $item = $indicators[$key]; @endphp
                    <div class="pa-tile" title="{{ $item['formula'] }}">
                        <dt>{{ $item['label'] }}</dt>
                        <dd><strong>{{ $item['value'] }}</strong>
                            {{-- One plain line under the value: the change and the earlier value, or why there is no change to show.
                                 An empty period already has one message at the top, so its tiles stay quiet. --}}
                            @unless($empty)<span class="pa-delta">@if($item['compare'])<span class="pa-delta-note">{{ $item['compare'] }}</span>@else<span class="analytics-change analytics-change--{{ $item['tone'] }}">{{ \App\Services\PeriodComparison::format($item['change']) }}</span> <span>was {{ $item['previous'] }}</span>@endif</span>@endunless
                        </dd>
                    </div>
                @endforeach
            </dl>
            @unless($empty)
            <div class="analytics-chart-grid">
                @foreach($section['charts'] as [$key, $title, $description])
                    <x-analytics-chart :title="$title" :description="$description" :chart="$charts[$key]" />
                @endforeach
            </div>
            @endunless
        </section>
    @endforeach

    <p class="pa-policy">Test and duplicate records are excluded. Use these results for supervision, workload planning and program evaluation. They are not a diagnosis or an automatic basis for disciplinary action.</p>

    {{-- QA: the full list of measures and how each is computed opens in a panel instead of ending the page. --}}
    <dialog id="paMeasures" class="workflow-dialog pa-measures-dialog" aria-labelledby="paMeasuresTitle">
        <header class="workflow-dialog__header"><div><h2 id="paMeasuresTitle">Measures and formulas</h2><p>Change compares the selected period with the one before it. Cumulative uses every record up to the end of the selected period.</p></div><button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button></header>
        <div class="workflow-dialog__body">
        <div data-table-pager>
            <div class="pa-pager-search"><label class="ui-field"><span class="ui-field-label">Search measures</span><input type="search" data-pager-search placeholder="Indicator or formula"></label></div>
            <div class="pa-table" tabindex="0" role="region" aria-labelledby="paMeasuresTitle">
                <table>
                    <thead><tr><th scope="col">Indicator</th><th scope="col">How it is computed</th><th scope="col">This period</th><th scope="col">Previous</th><th scope="col">Change</th><th scope="col">Cumulative</th><th scope="col">Records</th></tr></thead>
                    <tbody>@foreach($indicators as $item)<tr data-pager-row data-search="{{ strtolower($item['label'].' '.$item['formula']) }}"><th scope="row">{{ $item['label'] }}</th><td>{{ $item['formula'] }}</td><td><strong>{{ $item['value'] }}</strong></td><td>{{ $item['previous'] }}</td><td>{{ $item['compare'] ?? \App\Services\PeriodComparison::format($item['change']) }}</td><td>{{ $item['cumulative'] }}</td><td>{{ $item['records'] ?? '—' }}</td></tr>@endforeach<tr data-pager-empty hidden><td colspan="7">No measures match this search.</td></tr></tbody>
                </table>
            </div>
            <footer class="pa-pager">
                <label class="pa-pager-size">Rows per page <select data-pager-size><option value="10" selected>10</option><option value="15">15</option><option value="25">25</option><option value="50">50</option></select></label>
                <span data-pager-status aria-live="polite"></span>
                <span class="pa-pager-nav"><button type="button" class="btn-secondary" data-pager-prev>Previous</button><button type="button" class="btn-secondary" data-pager-next>Next</button></span>
            </footer>
            </div>
        </div>
    </dialog>
</div>
@once
<link rel="stylesheet" href="{{ asset('css/performance-analytics.css') }}?v={{ filemtime(public_path('css/performance-analytics.css')) }}">
<script src="{{ asset('js/table-pager.js') }}?v={{ filemtime(public_path('js/table-pager.js')) }}" defer></script>
<script>
(() => {
    const form = document.querySelector('[data-pa-filters]');
    form?.elements.period.addEventListener('change', (event) => {
        const custom = event.target.value === 'custom';
        form.querySelectorAll('[data-pa-custom]').forEach((field) => { field.hidden = !custom; field.querySelector('input').disabled = !custom; });
    });
    // Section links: mark the section being read.
    const jump = document.querySelector('[data-pa-jump]');
    const links = jump ? [...jump.querySelectorAll('a')] : [];
    const mark = (id) => links.forEach((link) => link.getAttribute('href') === '#' + id ? link.setAttribute('aria-current', 'true') : link.removeAttribute('aria-current'));
    if (links.length && 'IntersectionObserver' in window) {
        const seen = new Map();
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => seen.set(entry.target.id, entry.isIntersecting ? entry.boundingClientRect.top : null));
            const visible = [...seen].filter(([, top]) => top !== null).sort((a, b) => a[1] - b[1]);
            if (visible.length) mark(visible[0][0]);
        }, {rootMargin: '-80px 0px -55% 0px'});
        links.forEach((link) => { const section = document.querySelector(link.getAttribute('href')); if (section) observer.observe(section); });
        links.forEach((link) => link.addEventListener('click', () => mark(link.getAttribute('href').slice(1))));
    }
})();
</script>
@endonce
