@props(['incidents'])

{{-- Same dot + badge as the service list, so every status on the page reads the same way. --}}
<div class="health-incident-list">
    @forelse ($incidents as $incident)
        <article class="health-incident health-service-{{ $incident['severity'] === 'critical' ? 'critical' : 'warning' }}">
            <span class="health-service-dot" aria-hidden="true"></span>
            <div>
                <header>
                    <strong>{{ $incident['service'] }}</strong>
                    <span class="health-service-badge">{{ ucfirst($incident['severity']) }}</span>
                    <time>{{ $incident['time'] }}</time>
                </header>
                <p>{{ $incident['message'] }}</p>
            </div>
        </article>
    @empty
        <p class="health-incidents-empty">
            <span class="health-service-dot" aria-hidden="true"></span>
            No errors or warnings in the last 24 hours.
        </p>
    @endforelse
</div>
