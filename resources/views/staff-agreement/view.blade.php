@extends(auth()->user()->role === 'helper' ? 'layouts.helper' : 'layouts.app')

@section('title', 'Confidentiality agreement')
@section('heading', 'Confidentiality agreement')
@section('subheading', 'The agreement you accepted, and your decisions.')

@section('content')
@include('staff-agreement.styles')
<div class="sa-page">
    <x-ui.page-header title="Confidentiality agreement" description="The agreement every COMPASS staff member follows, and your decisions." />
    @include('staff-agreement.history', ['history' => $history])
    @if($html)
        <section class="sa-doc" aria-label="Agreement text">{{ $html }}</section>
    @else
        <p class="sa-empty">No agreement is in use right now.</p>
    @endif
</div>
@endsection
