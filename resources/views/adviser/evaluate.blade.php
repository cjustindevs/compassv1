@extends('layouts.app')

@section('title', 'COMPASS – Evaluate Helper')

@push('styles')
<style>
        .adviser-page-content { font-family: 'Inter', sans-serif; box-sizing: border-box; }
        body { background: #F8FBF9; }


        .form-label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-700);
            margin-bottom: 6px;
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border-radius: 14px;
            border: 1.5px solid #e5e7eb;
            outline: none;
            transition: all 0.2s ease;
            background: white;
            font-size: 14px;
        }
        .form-input:focus { border-color: #04A052; box-shadow: 0 0 0 3px rgba(4,160,82,0.08); }

        .rating-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .rating-btn {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            border: 1.5px solid #e5e7eb;
            background: white;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 600;
            font-size: 16px;
            color: #6b7280;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .rating-btn:hover { border-color: #04A052; background: #EAF8F0; }
        .rating-btn.active { border-color: #04A052; background: #EAF8F0; color: #04A052; }


        .score-display {
            background: #f8fbf9;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e5e7eb;
        }

        .competency-level {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
        }
        .competency-level.outstanding { background: #dcfce7; color: #166534; }
        .competency-level.very-good { background: #dbeafe; color: #1e40af; }
        .competency-level.satisfactory { background: #fef3c7; color: #92400e; }
        .competency-level.needs-improvement { background: #fee2e2; color: #991b1b; }
        .competency-level.unsatisfactory { background: #fee2e2; color: #991b1b; }


        @media (max-width: 768px) {
            .rating-btn { width: 38px; height: 38px; font-size: 14px; }
        }
        .flash-success { background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; border-radius: 12px; padding: 12px 16px; font-size: 13px; font-weight: 500; margin-bottom: 16px; }
        .flash-error { background: #FEF2F2; color: #DC2626; border: 1px solid #FECACA; border-radius: 12px; padding: 12px 16px; font-size: 13px; font-weight: 500; margin-bottom: 16px; }
        @media (max-width: 480px) {
            .rating-btn { width: 34px; height: 34px; font-size: 13px; }
        }
    </style>
@endpush

@push('scripts')
@include('partials.reason-other-script')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.documentElement.classList.add('js-save-bar');
        var form = document.querySelector('form.form-maximized');
        var bar = form && form.querySelector('[data-save-bar]');
        if (!bar) return;
        var reveal = function () { bar.classList.add('is-visible'); };
        form.addEventListener('input', reveal);
        form.addEventListener('change', reveal);
        // Rating buttons set hidden inputs, which fire no input event.
        form.querySelectorAll('.rating-btn').forEach(function (b) { b.addEventListener('click', reveal); });
    });
</script>
@endpush

@section('content')
@include('partials.sensitive-guard', ['page' => 'Helper evaluation', 'target' => $report])
<div class="adviser-page-content">
    <x-ui.page-header title="Evaluate Helper" description="Competency evaluation form" back-href="{{ route('adviser.evaluations') }}" back-label="Back to Pending Evaluations">
        <x-slot:actions>
            {{-- Review the session before rating: one logged reason opens the chat and the call for ten minutes. --}}
            @if($review['chat_eligible'])
                @if($review['chat_open'])
                    <button type="button" onclick="openConversation()" class="btn-outline" data-review-chat><x-ui-icon name="message" class="text-green-600" /> Review chat</button>
                @else
                    <button type="button" class="btn-outline" data-dialog-open="review-access-dialog" data-review-open="chat" data-review-chat><x-ui-icon name="message" class="text-green-600" /> Review chat</button>
                @endif
            @endif
            @if($review['call_eligible'])
                @if($review['call_open'])
                    <button type="button" class="btn-outline" data-dialog-open="review-call-dialog" data-review-call><x-ui-icon name="play-circle" class="text-green-600" /> Review call</button>
                @else
                    <button type="button" class="btn-outline" data-dialog-open="review-access-dialog" data-review-open="call" data-review-call><x-ui-icon name="play-circle" class="text-green-600" /> Review call</button>
                @endif
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="flash-success"> {{ session('success') }}</div>
    @endif
    @if(session('info'))
        <div class="flash-success" role="status">{{ session('info') }}</div>
    @endif
    @if(session('error'))
        <div class="flash-error"> {{ session('error') }}</div>
    @endif

    @php($risk = $report->session->risk_level ?? 'low')
    @php($riskTone = ['low' => 'green', 'moderate' => 'amber'][$risk] ?? 'red')
    <x-ui.card class="mb-4">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 text-sm">
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Seeker</span>
                <p class="font-medium text-gray-800">{{ $report->session->seeker->generated_alias ?? 'Anonymous' }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Helper</span>
                <p class="font-medium text-gray-800">{{ $report->session->helper->first_name ?? 'Unknown' }} {{ $report->session->helper->last_name ?? '' }}</p>
                @if($report->session->helper)
                    @php($trainingHours = \App\Models\TrainingRecord::verifiedHours($report->session->helper->id))
                    <p class="text-xs text-gray-500" data-training-evidence>Verified training: {{ rtrim(rtrim(number_format($trainingHours, 1), '0'), '.') }} h · <a class="text-green-700 underline" href="{{ route('adviser.training', ['helper_id' => $report->session->helper->id]) }}#training-records">Training records</a></p>
                @endif
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Date</span>
                <p class="font-medium text-gray-800">{{ $report->created_at->timezone('Asia/Manila')->format('M d, Y') }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Concern</span>
                <p class="font-medium text-gray-800">{{ $report->session->concern_label ?? 'General' }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Risk</span>
                <p><x-ui.badge :tone="$riskTone">{{ ucfirst($risk) }} Risk</x-ui.badge></p>
            </div>
        </div>
        <div class="mt-4">
            <x-evaluation-steps variant="stepper" :current="$existingFeedback ? 4 : 3" />
        </div>
    </x-ui.card>

    <x-ui.card title="Session record" class="mb-4">
        <div class="mb-4 p-4 bg-gray-50 rounded-xl">
            <h4 class="font-semibold text-gray-700 text-sm mb-2">Session Summary</h4>
            <p class="text-gray-600 text-sm">{{ $report->session_summary ?? 'No summary available' }}</p>
        </div>
        <div class="p-4 bg-gray-50 rounded-xl space-y-3 text-sm">
            <p><strong>Session result:</strong> {{ ucwords(str_replace('_',' ',$report->session_result ?? 'Not recorded')) }}</p>
            <p><strong>Follow-up plan:</strong> {{ $report->follow_up_plan ?: 'Not recorded' }}</p>
            <p><strong>Personal reflection:</strong> {{ $report->personal_reflection ?: 'Not submitted' }}</p>
            <p><strong>Skills applied:</strong> {{ collect($report->skills)->map(fn($skill)=>ucwords(str_replace('_',' ',$skill)))->join(', ') ?: 'Not recorded' }}</p>
            @if($report->reassessment_requested_at)<p><strong>Risk reassessment requested:</strong> {{ ucfirst($report->risk_level_assessed) }}. Review through the screening review workflow; this is a helper observation, not an official classification.</p>@endif
            <p><strong>Documentation:</strong> {{ $report->documentation_late ? 'Submitted after 24 hours' : 'No overdue submission recorded' }}</p>
        </div>
    </x-ui.card>

    {{-- Notes this Adviser took while watching or listening live: private ones stay with the Adviser. --}}
    @php($liveNotes = \App\Models\SessionCoachNote::where('session_id', $report->session_id)->where('adviser_id', auth()->user()?->adviser?->id)->orderBy('id')->get())
    @if($liveNotes->isNotEmpty())
    <x-ui.card title="Your notes from the live peer support" class="mb-4">
        <ul class="ev-live-notes">
            @foreach($liveNotes as $note)
                <li @class(['is-private' => $note->is_private])>
                    <small>{{ $note->created_at?->copy()->timezone('Asia/Manila')->format('M d, g:i A') }} · {{ $note->is_private ? 'Private note' : 'Sent to the Helper' }}</small>
                    <p>{{ $note->note }}</p>
                </li>
            @endforeach
        </ul>
        <style>.ev-live-notes{list-style:none;margin:0;padding:0;display:grid;gap:8px}.ev-live-notes li{padding:10px 12px;border-radius:10px;background:#f8fbf9;border:1px solid #e3ebe6}.ev-live-notes li.is-private{background:#fffbeb;border-style:dashed;border-color:#fcd34d}.ev-live-notes small{display:block;font-size:12px;color:#566170}.ev-live-notes p{margin:2px 0 0;font-size:14px;color:#1f2937;overflow-wrap:anywhere}</style>
    </x-ui.card>
    @endif

    <x-ui.card title="Referral and risk review" class="mb-4">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Referral recommended</span>
                <p class="font-medium">{{ $report->referral_recommended ? 'Yes' : 'No' }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Recorded risk</span>
                <p class="font-medium capitalize">{{ $report->session->risk_level ?? 'Not recorded' }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Reassessment on file</span>
                <p class="font-medium capitalize">{{ $report->reassessment_requested_at ? ($report->risk_level_assessed ?? 'Requested') : 'None' }}</p>
            </div>
            <div>
                <span class="text-gray-400 text-xs uppercase tracking-wider">Current referral</span>
                <p class="font-medium">{{ $report->session->referrals()->latest('id')->value('status') ?? 'None' }}</p>
            </div>
        </div>
        @php($sessionReferrals = $report->session->referrals()->latest('id')->take(3)->get())
        @if($sessionReferrals->count())
            <div class="mt-3 space-y-2">
                @foreach($sessionReferrals as $r)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white border border-gray-200 px-3 py-2">
                        <span class="capitalize">{{ str_replace('_', ' ', $r->status) }}</span>
                        <span class="text-xs text-gray-400">{{ $r->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} · {{ $r->priority ? ucfirst($r->priority) : 'Standard' }}</span>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-sm text-gray-400 mt-3">No referrals were recorded for this session. Note whether a referral should have been initiated when asking the helper about scope and judgment.</p>
        @endif
    </x-ui.card>

    @include('partials.correction-log', ['report' => $report])
    <div class="mt-4"></div>
    @include('adviser.partials.close-review')
    @unless($report->reviewClosed())
    <form class="form-maximized" method="POST" action="{{ route('adviser.evaluate.store', $report->id) }}">
        @csrf
        {{-- QA Nov 24: a short checklist; the 1–5 descriptors are one click away. --}}
        <x-ui.card title="Before you rate" class="mb-4">
            <ul class="eval-checklist">
                <li>Read report #{{ $report->id }}: summary, observations, actions taken, result and follow-up plan.</li>
                @if($report->personal_reflection)
                    <li>Read the Helper's reflection{{ $report->reflection_submitted_at ? ' ('.$report->reflection_submitted_at->timezone('Asia/Manila')->format('M d, Y').')' : '' }}.</li>
                @endif
                @if(count($report->skills))
                    <li>Skills the Helper applied: {{ collect($report->skills)->map(fn($skill)=>ucwords(str_replace('_',' ',$skill)))->join(', ') }}.</li>
                @endif
                <li>{{ $messages->count() ? 'Review the '.$messages->count().' chat messages with Review chat.' : 'Use Review chat'.($review['call_eligible'] ? ' and Review call' : '').' to check the session before rating. Opening it is logged.' }}</li>
                @if($existingFeedback)
                    <li>This report already has feedback: give a correction reason below.</li>
                @endif
            </ul>
            <p class="eval-note">Rate each skill on its own from 1 to 5. The weighted total is calculated for you.</p>
            <x-ui.explainer title="How to rate (1–5)">
                <table class="eval-scale">
                    <thead><tr><th>Rating</th><th>Meaning</th><th>What the Helper does at this level</th></tr></thead>
                    <tbody>
                        @foreach([
                            '5' => ['Excellent', 'Consistently and skillfully applies the behavior, even under difficult circumstances; serves as a model.'],
                            '4' => ['Good', 'Applies the behavior consistently; rare, minor lapses that do not affect the session.'],
                            '3' => ['Satisfactory', 'Applies the behavior adequately; present but with clear room to deepen skills.'],
                            '2' => ['Needs attention', 'Applies the behavior inconsistently or superficially; noticeable gaps in quality.'],
                            '1' => ['Unsatisfactory', 'Does not apply the behavior, or applies it in ways that undermine the session.'],
                        ] as $score => [$tag, $meaning])
                            <tr><td><strong>{{ $score }}</strong></td><td>{{ $tag }}</td><td>{{ $meaning }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.explainer>
            <style>
                .eval-checklist { list-style: none; margin: 0 0 10px; padding: 0; display: grid; gap: 8px; }
                .eval-checklist li { position: relative; padding-left: 26px; font-size: 14px; line-height: 1.5; color: #334155; }
                .eval-checklist li::before { content: ''; position: absolute; left: 4px; top: 5px; width: 6px; height: 11px; border: solid #087341; border-width: 0 2px 2px 0; transform: rotate(45deg); }
                .eval-note { margin: 0 0 12px; font-size: 13px; color: #64748b; }
                .eval-scale { width: 100%; border-collapse: collapse; font-size: 13px; }
                .eval-scale :is(th, td) { padding: 8px 10px; text-align: left; border-bottom: 1px solid #edf2ef; vertical-align: top; }
                .eval-scale th { font-weight: 600; color: #475569; }
            </style>
        </x-ui.card>

        <x-ui.card title="Your evaluation" class="mb-4">
            @if($existingFeedback)
                <label class="block text-sm font-semibold my-3">Correction reason<input name="correction_reason" required minlength="10" maxlength="1000" class="form-input mt-1" placeholder="Explain why this evaluation or feedback needs correction." value="{{ old('correction_reason') }}"></label>
                @error('correction_reason')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                <x-supervision-history :record="$existingFeedback" />
            @endif
            <label class="block text-sm my-3">Feedback follow-up date<input type="date" name="follow_up_date" class="form-input mt-1" min="{{ \App\Rules\NotPastDate::min($existingFeedback?->follow_up_date) }}" value="{{ old('follow_up_date', $existingFeedback?->follow_up_date?->format('Y-m-d')) }}"></label>
            @error('follow_up_date')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror

            <div class="space-y-6">
                @foreach([
                    ['active_listening', 'Active Listening', '25%', "Uses minimal encouragers; avoids interrupting; accurately reflects the help seeker's statements"],
                    ['empathy', 'Empathy', '25%', "Uses emotional validation phrases; matches the help seeker's tone appropriately; avoids dismissive language"],
                    ['respect_professionalism', 'Respect & Professionalism', '20%', 'Maintains professional boundaries; uses polite and culturally appropriate language'],
                    ['ethical_practices', 'Ethical Practices', '20%', 'Protects confidentiality, respects autonomy, remains within scope, and applies ethical judgment'],
                    ['referral_accuracy', 'Referral Judgment', '10%', 'Identifies concerns requiring adviser review, referral, or emergency escalation and follows the proper procedure'],
                ] as [$field, $label, $weight, $hint])
                    <div>
                        <label class="form-label">{{ $label }} <span class="text-gray-400 font-normal">({{ $weight }})</span></label>
                        <p class="text-sm text-gray-400 mb-2">{{ $hint }}</p>
                        <div class="rating-group" data-target="{{ $field }}">
                            @for($i = 1; $i <= 5; $i++)
                                <button type="button" class="rating-btn" data-value="{{ $i }}" onclick="selectRating(this, '{{ $field }}')">{{ $i }}</button>
                            @endfor
                        </div>
                        <input type="hidden" name="{{ $field }}" id="{{ $field }}" required>
                        @error($field)<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach

                <div class="score-display">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <span class="text-sm text-gray-500">Overall Competency Score</span>
                            <div class="text-[28px] font-bold text-gray-800" id="overallScore">—</div>
                        </div>
                        <div>
                            <span class="text-sm text-gray-500">Competency Level</span>
                            <div id="competencyLevelDisplay">—</div>
                        </div>
                    </div>
                    <div class="mt-2 text-xs text-gray-400">
                        <span class="font-medium">Formula:</span> (AL × 0.25) + (Emp × 0.25) + (RP × 0.20) + (EP × 0.20) + (RA × 0.10)
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-6 mt-6">
                    <h4 class="font-semibold text-gray-700 mb-4">Adviser Feedback</h4>

                    <div class="mb-4">
                        <label class="form-label">Strengths Demonstrated</label>
                        <textarea name="strengths" class="form-input" rows="3" placeholder="What did the helper do well?">{{ old('strengths') }}</textarea>
                        @error('strengths')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Areas for Improvement</label>
                        <textarea name="improvement_areas" class="form-input" rows="3" placeholder="What could be improved?">{{ old('improvement_areas') }}</textarea>
                        @error('improvement_areas')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Developmental Recommendations</label>
                        <textarea name="recommendations" class="form-input" rows="3" placeholder="Training or development suggestions">{{ old('recommendations') }}</textarea>
                        @error('recommendations')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="form-label">Recommended Action <span class="text-red-500">*</span></label>
                        <select name="recommended_action" class="form-input" required>
                            <option value="">Select action...</option>
                            @foreach([
                                'continue' => 'Continue regular peer-support duties',
                                'mentoring' => 'Provide support or mentoring',
                                'supervised' => 'Require additional supervised sessions',
                                'training_listening' => 'Recommend active-listening training',
                                'training_empathy' => 'Recommend empathy and communication training',
                                'training_ethics' => 'Recommend ethics and confidentiality training',
                                'training_referral' => 'Recommend referral and emergency-response training',
                                'restrict_high_risk' => 'Temporarily restrict assignment to high-risk cases',
                                'suspend' => 'Temporarily suspend new session assignments pending improvement',
                                'other' => 'Other',
                            ] as $value => $optionLabel)
                                <option value="{{ $value }}" @selected(old('recommended_action') === $value)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="recommended_action_other" class="form-input mt-2" maxlength="200" placeholder="Describe the recommended action" aria-label="Describe the recommended action" value="{{ old('recommended_action_other') }}" data-reason-other hidden>
                        @error('recommended_action')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                        @error('recommended_action_other')<p class="ui-field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="flex items-start gap-3 text-xs text-gray-500 pt-4 border-t border-gray-200">
                    <input type="checkbox" id="evaluationDeclaration" required class="mt-0.5 accent-[#04A052]" aria-required="true">
                    <label for="evaluationDeclaration" class="leading-relaxed">
                        I declare that I rated each criterion independently against the 5-point descriptors and the evidence listed above, without duplicating any prior score. This declaration is attestation only and is not stored as a separate record.
                    </label>
                </div>
            </div>
        </x-ui.card>

        <div class="ui-save-bar{{ $errors->any() ? ' is-visible' : '' }}" data-save-bar>
            <a href="{{ route('adviser.evaluations') }}" class="btn-outline"><x-ui-icon name="close" class="mr-2" /> Cancel</a>
            <button type="submit" class="btn-primary">
                <x-ui-icon name="check" class="mr-2" /> Submit Evaluation
            </button>
        </div>
    </form>
    @endunless
    @include('partials.char-counter')

    {{-- One reason opens the chat and the call recording; the access is logged as competency assessment. --}}
    @php($reviewFailed = $errors->has('reason') && old('open'))
    <dialog id="review-access-dialog" class="workflow-dialog" aria-labelledby="review-access-title" @if($reviewFailed) data-open-on-load @endif>
        <header class="workflow-dialog__header"><div><h2 id="review-access-title">Review this session</h2><p>{{ $report->session->reference_number }}. Opens the {{ $review['call_eligible'] ? 'chat and the call recording' : 'chat' }} for ten minutes. Opening it is logged.</p></div><button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button></header>
        <form method="POST" action="{{ route('adviser.evaluate.review-access', $report->id) }}">
            @csrf
            <input type="hidden" name="open" value="{{ old('open', 'chat') }}" data-review-open-input>
            <div class="workflow-dialog__body at-access-form">
                <p class="av-muted" style="margin:0 0 12px;">Review purpose: <strong>Competency assessment</strong></p>
                <label for="review-reason">Reason for access <span aria-hidden="true">*</span></label>
                <textarea id="review-reason" name="reason" required minlength="10" maxlength="500" rows="3" class="av-field" placeholder="For example: rating active listening and how the Helper handled the main concern." aria-describedby="review-reason-hint" @if($reviewFailed) aria-invalid="true" @endif>{{ $reviewFailed ? old('reason') : '' }}</textarea>
                <p id="review-reason-hint" class="av-muted">10-500 characters. Keep it about the evaluation and avoid identity details.</p>
                @if($reviewFailed)@error('reason')<p class="at-field-error" role="alert">{{ $message }}</p>@enderror @endif
            </div>
            <footer class="workflow-dialog__footer"><button type="button" class="btn-secondary" data-dialog-close>Cancel</button><button type="submit" class="btn-primary">Open for review</button></footer>
        </form>
    </dialog>

    @if($review['call_open'])
        <dialog id="review-call-dialog" class="workflow-dialog" aria-labelledby="review-call-title" @if(session('review_open') === 'call') data-open-on-load @endif>
            <header class="workflow-dialog__header"><div><h2 id="review-call-title">Call recording · {{ $report->session->reference_number }}</h2><p>Plays in this page only. Access ends ten minutes after you opened it.</p></div><button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button></header>
            <div class="workflow-dialog__body">
                @forelse($recordings as $recording)
                    @php($seconds = $recording->durationSeconds())
                    <div style="padding:10px 0;{{ $loop->first ? '' : 'border-top:1px solid #e5e7eb;' }}">
                        <p style="margin:0 0 6px;font-size:14px;font-weight:600;color:#1f2937;">Call {{ $loop->iteration }}
                            <span style="font-weight:400;color:#6b7280;">· {{ $recording->started_at?->timezone('Asia/Manila')->format('M d, g:i A') }}{{ $seconds ? ' · '.intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s' : '' }}</span></p>
                        <audio controls preload="none" controlsList="nodownload" style="width:100%;" src="{{ route('adviser.recording.audio', [$report->session->id, $recording->id]) }}"></audio>
                    </div>
                @empty
                    <p class="av-muted">No call recording is available for this session.</p>
                @endforelse
            </div>
            <footer class="workflow-dialog__footer"><button type="button" class="btn-secondary" data-dialog-close>Close</button></footer>
        </dialog>
    @endif

    <!-- Session conversation window -->
    <div id="conversationModal" role="dialog" aria-modal="true" aria-labelledby="conversationTitle"
         class="fixed inset-0 z-50 hidden items-center justify-center p-4"
         style="background: rgba(15, 23, 42, 0.55);">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl flex flex-col" style="max-height: 85vh;">
            <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-200">
                <div>
                    <h3 id="conversationTitle" class="font-bold text-gray-800">Session conversation · {{ $report->session->reference_number }}</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Read-only record from the session for this evaluation. Access is audited and uses aliases only — it does not use voice transcription.</p>
                </div>
                <button type="button" onclick="closeConversation()" class="rounded-lg p-2 hover:bg-gray-100 text-gray-500" aria-label="Close conversation window">
                    <x-ui-icon name="close"  />
                </button>
            </div>
            <div class="overflow-y-auto p-4 space-y-3 divide-y divide-gray-100" style="max-height: 70vh;">
                @forelse($messages as $message)
                    @php($isSeeker = $message->sender === 'seeker')
                    <div class="flex gap-3 pt-3 {{ $isSeeker ? '' : 'bg-green-50/30 -mx-3 px-3 rounded-xl' }}">
                        <span class="shrink-0 mt-0.5 h-8 w-8 rounded-full {{ $isSeeker ? 'bg-gray-100 text-gray-600' : 'bg-green-100 text-green-700' }} flex items-center justify-center text-xs font-semibold">
                            {{ $isSeeker ? mb_substr($report->session->seeker->generated_alias ?? 'S', 0, 1) : mb_substr($report->session->helper->full_name ?? 'H', 0, 1) }}
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-baseline gap-2">
                                <span class="text-xs font-semibold {{ $isSeeker ? 'text-gray-700' : 'text-green-700' }}">
                                    {{ $isSeeker ? ($report->session->seeker->generated_alias ?? 'Seeker') : ($report->session->helper->full_name ?? 'Peer Helper') }}
                                </span>
                                <span class="text-xs text-gray-400">{{ ($message->sent_datetime ?? $message->created_at)?->timezone('Asia/Manila')->format('M d, Y \a\t g:i A') }}</span>
                            </div>
                            <p class="text-sm text-gray-700 whitespace-pre-wrap break-words mt-1">{{ $message->message_text }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">{{ $review['chat_open'] ? 'No chat messages were sent in this session.' : 'Open the chat with Review chat at the top of this page. Opening it is logged.' }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
    <script>
        let ratings = {};

        document.querySelectorAll('[data-review-open]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.querySelector('[data-review-open-input]');
                if (input) input.value = button.dataset.reviewOpen;
            });
        });
        @if(session('review_open') === 'chat' && $review['chat_open'])
        document.addEventListener('DOMContentLoaded', function () { openConversation(); });
        @endif
        function openConversation() {
            const modal = document.getElementById('conversationModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.style.overflow = 'hidden';
        }

        function closeConversation() {
            const modal = document.getElementById('conversationModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.style.overflow = '';
        }

        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('conversationModal');
            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) closeConversation();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') closeConversation();
                });
            }
        });

        function selectRating(btn, field) {
            const group = btn.closest('.rating-group');
            const value = btn.dataset.value;

            // Update UI
            group.querySelectorAll('.rating-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            // Store value
            ratings[field] = parseInt(value);
            document.getElementById(field).value = value;

            // Update score
            updateScore();
        }

        function updateScore() {
            const al = ratings.active_listening || 0;
            const emp = ratings.empathy || 0;
            const rp = ratings.respect_professionalism || 0;
            const ep = ratings.ethical_practices || 0;
            const ra = ratings.referral_accuracy || 0;

            const total = (al * 0.25) + (emp * 0.25) + (rp * 0.20) + (ep * 0.20) + (ra * 0.10);

            if (al > 0 && emp > 0 && rp > 0 && ep > 0 && ra > 0) {
                document.getElementById('overallScore').textContent = total.toFixed(2);
                document.getElementById('competencyLevelDisplay').innerHTML = getLevelDisplay(total);
            } else {
                document.getElementById('overallScore').textContent = '—';
                document.getElementById('competencyLevelDisplay').textContent = '—';
            }
        }

        function getLevelDisplay(score) {
            let level, className;
            if (score >= 4.5) { level = 'Outstanding'; className = 'competency-level outstanding'; }
            else if (score >= 3.5) { level = 'Very Good'; className = 'competency-level very-good'; }
            else if (score >= 2.5) { level = 'Satisfactory'; className = 'competency-level satisfactory'; }
            else if (score >= 1.5) { level = 'Needs Improvement'; className = 'competency-level needs-improvement'; }
            else { level = 'Unsatisfactory'; className = 'competency-level unsatisfactory'; }
            return `<span class="${className}">${level}</span>`;
        }
</script>

@endsection
