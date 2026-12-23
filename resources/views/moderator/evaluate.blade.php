@extends('layouts.app')

@section('title', 'COMPASS – Evaluate session')

@section('content')
<x-ui.page-header title="Evaluate session" description="P-DAF competency evaluation of {{ $report->session?->helper?->full_name }}. Due by {{ $due?->copy()->timezone('Asia/Manila')->format('M d, g:i A') }} PHT, the end of your duty; after that the Adviser evaluates it." :back-href="route('moderator.my-helpers')" back-label="Back to My Helpers" />

@if($errors->any())<div class="ui-flash ui-flash-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

<x-ui.card title="Session documentation" :subtitle="'Report #'.$report->id.' · Seeker '.($report->session?->seeker?->generated_alias ?? '')">
    <dl class="me-doc">
        <div><dt>Summary</dt><dd>{{ $report->session_summary ?: 'Not written.' }}</dd></div>
        @if($report->personal_reflection)<div><dt>Helper's reflection</dt><dd>{{ $report->personal_reflection }}</dd></div>@endif
    </dl>
</x-ui.card>

@include('partials.correction-log', ['report' => $report])
<form method="POST" action="{{ route('moderator.evaluate.store', $report->id) }}">
    @csrf
    <x-ui.card title="Rate each skill from 1 to 5" subtitle="5 Excellent · 4 Good · 3 Satisfactory · 2 Needs attention · 1 Unsatisfactory. The weighted total is calculated for you.">
        @foreach(\App\Services\CompetencyRubric::CRITERIA as $field => [$label, $weight])
            <fieldset class="me-rating">
                <legend>{{ $label }} <span>({{ $weight }}%)</span></legend>
                @for($i = 1; $i <= 5; $i++)
                    <label><input type="radio" name="{{ $field }}" value="{{ $i }}" required @checked((string) old($field) === (string) $i)> {{ $i }}</label>
                @endfor
            </fieldset>
        @endforeach
    </x-ui.card>
    <x-ui.card title="Feedback for the Helper">
        <label class="me-field" for="meStrengths">Strengths<textarea id="meStrengths" name="strengths" rows="3" maxlength="1000">{{ old('strengths') }}</textarea></label>
        <label class="me-field" for="meImprove">Areas to improve<textarea id="meImprove" name="improvement_areas" rows="3" maxlength="1000">{{ old('improvement_areas') }}</textarea></label>
        <label class="me-field" for="meRecommend">Recommendations<textarea id="meRecommend" name="recommendations" rows="3" maxlength="1000">{{ old('recommendations') }}</textarea></label>
        <label class="me-field" for="meAction">Recommended action
            <select id="meAction" name="recommended_action" required>
                <option value="">Choose</option>
                @foreach(['Continue current practice', 'Additional training', 'Supervised sessions', 'Review with the Adviser'] as $action)
                    <option value="{{ $action }}" @selected(old('recommended_action') === $action)>{{ $action }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn-primary">Save evaluation</button>
    </x-ui.card>
</form>

<style>
.me-doc{display:grid;gap:12px;margin:0}.me-doc dt{font-weight:700;font-size:15px}.me-doc dd{margin:4px 0 0;white-space:pre-line;font-size:15px;line-height:1.6}
.me-rating{border:0;padding:0;margin:0 0 14px;display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center}
.me-rating legend{font-weight:700;font-size:16px;margin-bottom:6px;width:100%}.me-rating legend span{font-weight:400;color:#64748b}
.me-rating label{display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;cursor:pointer;font-size:16px}
.me-field{display:grid;gap:4px;font-size:15px;font-weight:600;margin:0 0 12px}.me-field :is(textarea,select){font:inherit;font-weight:400;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;min-height:44px}
</style>
@endsection
