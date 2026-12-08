<x-admin.layout
    title="System Health"
    page-title="System Health"
    page-subtitle="Live checks of COMPASS services"
    active-nav="system-health"
    search-placeholder="Search referrals, cases, users, reports..."
    :admin="$admin"
>
    <section class="system-health-page">
        <header class="health-page-heading">
            <div>
                <h1>System Health</h1>
                <p>Live checks of COMPASS services, run when this page opens.</p>
            </div>

            <div class="health-page-actions">
                <span class="health-overall health-overall-{{ $health['overallStatus']['key'] }}">

                    Overall status: {{ $health['overallStatus']['label'] }}
                </span>
                <a class="admin-button admin-button-secondary" href="#health-incidents">
                    Problems ({{ $health['activeIncidentCount'] }})
                </a>
                <a class="admin-button admin-button-secondary" href="{{ route('admin.system-health') }}">Check again</a>
            </div>
        </header>

        @if ($loadFailed)
            <section class="health-load-error" role="alert">
                <span></span>
                <h2>Unable to retrieve system health</h2>
                <p>Some monitoring information may be unavailable. Please try again.</p>
                <a class="admin-button admin-button-secondary" href="{{ route('admin.system-health') }}">
                    <x-admin.icon name="undo" :size="17" /> Retry
                </a>
            </section>
        @else
            @if ($health['failedChecks'] > 0)
                <div class="health-preview-notice" role="note">
                    {{ $health['failedChecks'] }} {{ $health['failedChecks'] === 1 ? 'setting needs' : 'settings need' }} attention. See Security and configuration below.
                </div>
            @endif

            <section class="health-service-list" aria-label="Service health statuses" role="list">
                @foreach ($health['services'] as $service)
                    <x-admin.service-health-card :service="$service" />
                @endforeach
            </section>

            @if ($availability !== null)
                <article class="health-detail-card health-availability" aria-labelledby="health-availability-title">
                    <header class="card-heading-row">
                        <div class="card-heading">
                            <h2 id="health-availability-title">Availability</h2>
                            <p>{{ $availability['since'] ? 'Checked every 5 minutes since '.$availability['since']->timezone('Asia/Manila')->format('M j, Y g:i A').' PHT' : 'Checked every 5 minutes while background tasks run' }}</p>
                        </div>
                    </header>

                    @if (! $availability['since'])
                        <p class="availability-empty">No checks recorded yet. The first one is saved within 5 minutes of background tasks starting (RUN_SCHEDULER=true on Render).</p>
                    @else
                        <dl class="availability-windows">
                            @foreach ($availability['windows'] as $window)
                                <div>
                                    <dt>{{ $window['label'] }}</dt>
                                    <dd>
                                        @if ($window['working'] === null)
                                            <strong>No data</strong>
                                            <small>No checks in this period.</small>
                                        @else
                                            <strong>{{ rtrim(rtrim(number_format($window['working'], 1), '0'), '.') }}%</strong>
                                            <span>fully working when checked</span>
                                            <small>
                                                Checked {{ rtrim(rtrim(number_format($window['coverage'], 1), '0'), '.') }}% of {{ $window['partial'] ? 'the time since checks began' : 'this period' }}.
                                                @if ($window['partly'] > 0) Partly working {{ rtrim(rtrim(number_format($window['partly'], 1), '0'), '.') }}% of checks. @endif
                                            </small>
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>

                        <div class="availability-timeline">
                            <p id="availability-strip-title">Last 24 hours, in 30-minute blocks</p>
                            <ol class="availability-strip" aria-labelledby="availability-strip-title">
                                @foreach ($availability['strip'] as $block)
                                    <li class="is-{{ $block['state'] }}" title="{{ $block['label'] }}"><span class="sr-only">{{ $block['label'] }}</span></li>
                                @endforeach
                            </ol>
                            <div class="availability-axis" aria-hidden="true"><span>24 hours ago</span><span>Now</span></div>
                            <ul class="availability-legend">
                                <li class="is-up">Fully working</li>
                                <li class="is-degraded">Partly working</li>
                                <li class="is-none">No data: asleep, restarting or the database could not be reached</li>
                            </ul>
                        </div>

                        @if ($availability['problems'])
                            <p class="availability-problems">Partly working in the last 24 hours: {{ implode(', ', $availability['problems']) }}.</p>
                        @endif
                    @endif
                </article>
            @endif

            <article class="health-detail-card health-incidents-card" id="health-incidents" tabindex="-1">
                <header class="card-heading-row">
                    <div class="card-heading">
                        <h2>Recent errors &amp; warnings</h2>
                        <p>Last 24 hours</p>
                    </div>
                    <a href="{{ route('admin.audit-logs') }}">Audit log</a>
                </header>

                <x-admin.health-incident-list :incidents="$health['incidents']" />
            </article>

            {{-- Settings checks and server details: one click away (QA Nov 24: simpler page). --}}
            <details class="health-details" @if ($health['failedChecks'] > 0) open @endif>
                <summary>Security and configuration ({{ count($health['checks']) - $health['failedChecks'] }} of {{ count($health['checks']) }} okay)</summary>
                <section class="health-service-list" aria-label="Security and configuration checks" role="list">
                    @foreach ($health['checks'] as $check)
                        <div class="health-service-row health-service-{{ $check['status'] }}" role="listitem">
                            <span class="health-service-dot" aria-hidden="true"></span>
                            <strong class="health-service-name">{{ $check['label'] }}</strong>
                            <span class="health-service-badge">{{ $check['ok'] ? 'Okay' : 'Check' }}</span>
                            <span class="health-service-metric">{{ $check['detail'] }}</span>
                        </div>
                    @endforeach
                </section>
                <dl class="health-environment">
                    @foreach ($health['environment'] as $row)
                        <div><dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></div>
                    @endforeach
                </dl>
            </details>
        @endif
    </section>
</x-admin.layout>
