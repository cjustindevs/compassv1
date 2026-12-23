{{-- Panel, Dec 23: field-by-field correction log. Needs: $report (SessionReport or null). --}}
@php($corrections = app(\App\Services\CorrectionLog::class)->forReport($report ?? null))
<section class="card mt-6 correction-log" aria-labelledby="correction-log-title" id="correction-log">
    <div class="card-header"><h3 id="correction-log-title">Correction log</h3></div>
    @forelse($corrections as $correction)
        <div class="cl-entry">
            <p class="cl-meta"><strong>{{ $correction['editor'] }}</strong> corrected this on {{ $correction['at']->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT</p>
            <p class="cl-reason"><span>Reason:</span> {{ $correction['reason'] }}</p>
            @if($correction['changes'])
                <div class="cl-table-wrap"><table class="cl-table">
                    <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                    <tbody>@foreach($correction['changes'] as $change)<tr><th scope="row">{{ $change['field'] }}</th><td>{{ $change['before'] !== '' ? $change['before'] : 'Empty' }}</td><td>{{ $change['after'] !== '' ? $change['after'] : 'Empty' }}</td></tr>@endforeach</tbody>
                </table></div>
            @else
                <p class="cl-none">No field changed in this correction.</p>
            @endif
        </div>
    @empty
        <p class="cl-none">No corrections. Once documentation is submitted, every correction is listed here with the field, what it said before and after, who edited it, when and why.</p>
    @endforelse
</section>
@once<style>.correction-log .cl-entry{border-top:1px solid #e5ece7;padding:12px 0}.correction-log .cl-entry:first-of-type{border-top:0}.correction-log .cl-meta,.correction-log .cl-reason{margin:0 0 6px;font-size:15px}.correction-log .cl-reason span{font-weight:600}.correction-log .cl-table-wrap{overflow-x:auto}.correction-log .cl-table{width:100%;border-collapse:collapse;font-size:15px}.correction-log .cl-table th,.correction-log .cl-table td{border:1px solid #dfe8e2;padding:8px 10px;text-align:left;vertical-align:top;white-space:pre-wrap;overflow-wrap:anywhere}.correction-log .cl-table thead th{background:#f3f8f5}.correction-log .cl-table tbody th{width:22%;font-weight:600}.correction-log .cl-none{color:#52675b;font-size:15px;margin:0}</style>@endonce
