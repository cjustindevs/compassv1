@props(['referral'])
{{-- Referral Aging: shows "Overdue" when the referral has waited on staff past the turnaround period. --}}
@php($overdueLabel = app(\App\Services\ReferralAging::class)->label($referral))
@if($overdueLabel)
    <x-ui.badge tone="red" {{ $attributes->merge(['class' => 'referral-overdue']) }} title="Waiting longer than the {{ app(\App\Services\ReferralAging::class)->turnaroundDays() }}-day turnaround period">
        <x-ui-icon name="clock" :size="14" /> {{ $overdueLabel }}
    </x-ui.badge>
@endif
