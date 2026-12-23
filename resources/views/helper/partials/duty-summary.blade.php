<section class="card mb-4 p-4" data-duty-summary data-duty-url="{{ route('helper.readiness.status') }}">
    <div class="helper-duty-sections">
        <div><h2 class="font-semibold">Today’s duty</h2><div data-duty-today>
            @forelse($dutySummary['today'] as $duty)<article class="helper-duty-item"><strong>{{ $duty['status'] }}</strong><p>{{ $duty['date'] }} · {{ $duty['time'] }}</p>@if($duty['notes'])<small>{{ $duty['notes'] }}</small>@endif</article>
            @empty<p>No duty scheduled today. Contact your Moderator.</p>@endforelse
        </div>
        @include('helper.partials.attendance-card')
        </div>
        {{-- QA Dec 6: Readiness sits next to Today's duty; Upcoming duties has its own card on the dashboard. --}}
        <div><h2 class="font-semibold helper-duty-heading">Readiness <strong data-dashboard-readiness class="hf-status {{ $helper->isReady() ? '' : 'hf-status-warning' }}">{{ $helper->getReadinessStatus()==='ready' ? 'Ready' : ($helper->getReadinessStatus()==='not_ready' ? 'Not ready' : 'Readiness required') }}</strong></h2>
            <p class="hf-muted" data-dashboard-readiness-until>@if($currentReadiness?->assessment_result==='ready')Valid until {{ $currentReadiness->valid_until?->copy()->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT.@else Complete a current readiness check before accepting cases.@endif</p>
            <div class="hf-actions" style="margin-top:12px">
                <a class="btn btn-secondary btn-sm" href="{{ route('helper.readiness') }}">Review readiness</a>
                <a class="btn btn-secondary btn-sm" href="{{ route('helper.readiness.history') }}">Readiness history</a>
            </div>
        </div>
    </div>
    <p class="helper-duty-note" data-duty-note>Complete readiness before your shift. Availability depends on your duty, readiness, and current assignment.</p>
</section>
<style>.helper-duty-sections{display:grid;grid-template-columns:1fr 1fr;gap:18px}.helper-duty-sections h2{font-size:16px;margin-bottom:10px}.helper-duty-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.helper-upcoming-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px}.helper-upcoming-list .helper-duty-item{margin:0}.helper-upcoming-list>p{grid-column:1/-1;margin:0}.helper-duty-item{border:1px solid #dfe8e2;border-radius:10px;padding:10px 12px;margin-bottom:8px;font-size:13px}.helper-duty-item p{margin:4px 0;color:#64748b}.helper-duty-item small{display:block;overflow-wrap:anywhere}.helper-duty-note{font-size:12px;color:#64748b;margin-top:10px}@media(max-width:700px){.helper-duty-sections{grid-template-columns:1fr}}</style>
<script src="{{ asset('js/helper-duty.js') }}?v={{ filemtime(public_path('js/helper-duty.js')) }}" defer></script>
