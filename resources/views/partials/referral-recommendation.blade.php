@if($referral->recommendation_form)
<section class="border rounded-xl p-4 my-4" aria-label="Referral recommendation">
    <h3 class="font-semibold mb-3">Referral recommendation</h3>
    <p class="text-sm mb-3">Session #{{ $referral->session_id }} · Submitted {{ $referral->referral_date?->timezone('Asia/Manila')->format('M d, Y h:i A') }}</p>
    <dl class="space-y-3 text-sm">
    @foreach(\App\Services\ReferralForm::FIELDS as $field=>$label)
        @if(!empty($referral->recommendation_form[$field]))
            <div><dt class="font-semibold">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $field === 'recommended_urgency' ? $referral->priority_label : (is_array($referral->recommendation_form[$field]) ? implode('; ', $referral->recommendation_form[$field]) : $referral->recommendation_form[$field]) }}</dd></div>
        @endif
    @endforeach
    </dl>
</section>
@endif
