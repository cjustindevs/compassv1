@props(['summary' => null])
{{-- Average of all evaluations and the latest one, on the 1-5 scale. --}}
@if($summary)
<span {{ $attributes->merge(['class' => 'competency-summary']) }}><strong>Average {{ number_format($summary['average'], 2) }}</strong> <small>({{ $summary['count'] }} {{ \Illuminate\Support\Str::plural('evaluation', $summary['count']) }})</small><br><span>Latest {{ number_format($summary['latest'], 2) }}</span></span>
@else
<span {{ $attributes->merge(['class' => 'competency-summary']) }}>Not evaluated yet</span>
@endif
