{{-- Settings card: the staff member's agreement decisions and a link to read it again. --}}
@php($staffAgreement = app(\App\Services\StaffAgreement::class))
@if($staffAgreement->text() !== null && in_array(auth()->user()->role, \App\Services\StaffAgreement::ROLES, true))
@include('staff-agreement.styles')
<section class="sa-card" aria-labelledby="saCardTitle" style="margin-top:16px;padding:18px 20px;border:1px solid #E5E7EB;border-radius:14px;background:#fff">
    <h2 id="saCardTitle" style="margin:0 0 4px;font-size:16px;font-weight:700;color:#163B2D">Confidentiality agreement</h2>
    <p class="sa-muted" style="margin:0 0 12px">The agreement every COMPASS staff member follows.</p>
    @include('staff-agreement.history', ['history' => $staffAgreement->history(auth()->user(), 3)])
    <p style="margin:12px 0 0"><a href="{{ route('staff-agreement.view') }}" style="color:#027039;font-weight:600;text-decoration:underline">Read the agreement</a></p>
</section>
@endif
