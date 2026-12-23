@extends('layouts.helper')

@section('title', 'Session Notes')

@section('heading', 'Session Notes')
@section('subheading', 'Case ' . $session->reference_number . ' · ' . ($session->seeker->generated_alias ?? 'Seeker'))

@section('content')
@include('partials.sensitive-guard', ['page' => 'Session notes', 'target' => $session])

        <a href="{{ route('helper.cases.show', ['id' => $session->id]) }}" class="btn btn-secondary btn-sm mb-4"><x-ui-icon name="arrow-left"  /> Back to case</a>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="lg:col-span-2">
            <div class="card">
                <div class="card-header">
                    <h3>Session Documentation</h3>
                    @if($report)
                        <span class="pill">{{ $report->reviewClosed() ? 'Review closed' : ($report->adviser_reviewed ? 'Evaluated' : 'Waiting for evaluation') }}</span>
                    @endif
                </div>

                @if($report?->reviewClosed())
                    <div class="alert alert-success" role="status" style="font-size:16px"><strong>Review closed: {{ $report->reviewResultLabel() }}</strong> &middot; {{ $report->reviewCloser?->name ?? 'Your Adviser' }}, {{ $report->review_closed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT
                        <p style="margin:6px 0 0;white-space:pre-wrap">{{ $report->review_closing_comment }}</p><p style="margin:6px 0 0;font-size:14px">This documentation can no longer be corrected.</p></div>
                @endif
                <form class="form-container form-maximized" method="POST" action="{{ route('helper.session.notes.store', ['id' => $session->id]) }}">
                    @csrf

                    <fieldset class="form-section-compact">
                    <legend>Session documentation</legend>
                    <div class="form-row">

                    @if($report?->help_seeker_condition)
                    <div class="form-group form-span-all">
                        <label class="form-label">Seeker condition</label>
                        <input type="text" class="form-control" value="{{ $report->help_seeker_condition }}" readonly>
                        <small style="font-size:12px;color:var(--gray-400)">Recorded from the seeker's check-in at session start.</small>
                    </div>
                    @else
                    <div class="form-group form-span-all">
                        <label class="form-label">Seeker condition</label>
                        <input type="text" id="help_seeker_condition" name="help_seeker_condition" class="form-control" placeholder="Briefly describe the seeker's condition" value="{{ old('help_seeker_condition', $report->help_seeker_condition ?? '') }}" maxlength="500">
                        <small style="font-size:12px;color:var(--gray-500)">The Seeker did not answer the check-in. Describe their condition from the session.</small>
                    </div>
                    @endif

                    <div class="form-group">
                        <label class="form-label" for="session_summary">Session summary <span style="color:var(--red-600);">*</span></label>
                        <textarea id="session_summary" name="session_summary" class="form-control" placeholder="Summarize what was discussed during the session" required maxlength="2000">{{ old('session_summary', $report->session_summary ?? '') }}</textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="observations">Observations <span style="color:var(--red-600);">*</span></label>
                        <textarea id="observations" name="observations" required class="form-control" placeholder="Describe what you noticed, in full sentences" minlength="{{ \App\Support\DocumentationGuide::min('observations') }}" maxlength="{{ \App\Support\DocumentationGuide::max('observations') }}" data-char-counter>{{ old('observations', $report->observations ?? '') }}</textarea>
                        @include('partials.documentation-guide', ['field' => 'observations'])
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="actions_taken">Actions taken <span style="color:var(--red-600);">*</span></label>
                        <textarea id="actions_taken" name="actions_taken" required class="form-control" placeholder="Document support actions, grounding exercises, resources shared, or escalation steps" maxlength="2000">{{ old('actions_taken', $report->actions_taken ?? '') }}</textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="risk_level_assessed">Request adviser risk reassessment (optional)</label>
                        <select id="risk_level_assessed" name="risk_level_assessed" class="form-control"><option value="">No reassessment requested</option>
                            @foreach(['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High', 'emergency' => 'Emergency'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('risk_level_assessed', $report?->risk_level_assessed) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    </div>
                    </fieldset>
                    <div class="form-group">
                        <label class="form-label" for="session_result">Session result <span style="color:var(--red-600);">*</span></label>
                        <select id="session_result" name="session_result" class="form-control" required>
                            <option value="">Choose a result</option>
                            @foreach(['stable'=>'Stable','needs_follow_up'=>'Needs follow-up','needs_referral'=>'Needs referral'] as $value=>$label)
                                <option value="{{ $value }}" @selected(old('session_result',$report?->session_result)===$value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label" for="follow_up_plan">Follow-up or referral plan <span style="color:var(--red-600);" data-follow-up-star @unless(in_array(old('session_result',$report?->session_result), ['needs_follow_up','needs_referral'], true)) hidden @endunless>*</span></label><textarea id="follow_up_plan" name="follow_up_plan" class="form-control" maxlength="2000">{{ old('follow_up_plan',$report?->follow_up_plan) }}</textarea><small>Required when follow-up or a referral is needed. Submit a referral from the case actions for adviser approval.</small></div>

                    <fieldset class="form-section-compact">
                    <legend>Personal reflection</legend>
                    <div class="form-row">
                    <div class="form-group form-span-all">
                        <label class="form-label" for="personal_reflection">Personal reflection</label>
                        <textarea id="personal_reflection" name="personal_reflection" class="form-control" placeholder="Your reflection on the session, in full sentences (not shared with the Seeker)" minlength="{{ \App\Support\DocumentationGuide::min('personal_reflection') }}" maxlength="{{ \App\Support\DocumentationGuide::max('personal_reflection') }}" data-char-counter>{{ old('personal_reflection', $report->personal_reflection ?? '') }}</textarea>
                        @include('partials.documentation-guide', ['field' => 'personal_reflection'])
                        <small style="font-size:12px;color:var(--gray-400)">Private between you and your adviser; not shared with the seeker.</small>
                    </div>

                    <div class="form-group form-span-all">
                        <label class="form-label" id="skillsAppliedLabel">Skills applied</label>
                        <div class="skill-chips" role="group" aria-labelledby="skillsAppliedLabel">
                            @foreach($skills as $key => $label)
                                <label class="skill-chip">
                                    <input type="checkbox" name="skills_applied[]" value="{{ $key }}"
                                        @if(in_array($key, old('skills_applied', $report?->skills ?? []))) checked @endif>
                                    <x-ui-icon name="check" class="skill-chip-check" />
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    </div>
                    </fieldset>

                    @if(($report?->session_summary || $report?->personal_reflection) && ! $report?->reviewClosed())
                        <div class="form-group"><label class="form-label">Reason for correction <span style="color:var(--red-600);">*</span></label><input name="correction_reason" class="form-control" maxlength="1000" required></div>
                    @endif
                    <script>
                        (() => { const result = document.getElementById('session_result'), star = document.querySelector('[data-follow-up-star]'), plan = document.getElementById('follow_up_plan');
                            const sync = () => { const needed = ['needs_follow_up', 'needs_referral'].includes(result.value); star.hidden = !needed; plan.required = needed; };
                            result?.addEventListener('change', sync); if (result && star && plan) sync(); })();
                    </script>
                    <p style="margin:0 0 10px;font-size:13px;color:var(--gray-500)"><span style="color:var(--red-600);">*</span> Required</p>
                    <button type="submit" class="btn btn-primary" @disabled($report?->reviewClosed())><x-ui-icon name="save"  /> Submit session documentation</button>
                </form>
            </div>
        </div>

        <div class="lg:col-span-1">
            <div class="card mb-6">
                <div class="card-header">
                    <h3>Session Info</h3>
                </div>
                <div class="grid grid-cols-2 gap-4 text-sm mb-4">
                    <div>
                        <div class="text-xs text-gray-400 mb-1">Status</div>
                        <span class="status-badge {{ str_replace('_', '-', $session->session_status) }}">{{ $session->status_label }}</span>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400 mb-1">Mode</div>
                        <div class="font-semibold text-gray-800">{{ $session->mode_label }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400 mb-1">Risk</div>
                        <span class="pill">Assigned peer support</span>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400 mb-1">Duration</div>
                        <div class="font-semibold text-gray-800">{{ $session->duration ? $session->duration . 'm' : '—' }}</div>
                    </div>
                </div>
                <hr class="divider">
                <div class="text-sm text-gray-500 mb-3">
                    <div class="mb-2">{{ $session->created_at?->timezone('Asia/Manila')->format('M d, Y') }}</div>
                    <div class="mb-2">Started {{ $session->start_time?->timezone('Asia/Manila')->format('h:i A') ?? '—' }}</div>
                    <div>Ended {{ $session->end_time?->timezone('Asia/Manila')->format('h:i A') ?? '—' }}</div>
                </div>
                <hr class="divider">
                @if($session->session_status === 'active')
                    <form method="POST" action="{{ route('helper.session.end', ['id' => $session->id]) }}"
                          data-confirm="End session?"
                          data-confirm-message="This will end the session and notify the seeker for evaluation."
                          data-confirm-text="End session"
                          data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-block"><x-ui-icon name="stop-circle"  /> End Session</button>
                    </form>
                @else
                    <div class="alert alert-success" style="margin-bottom:0;"> This session is not active.</div>
                @endif
            </div>

            <div class="card">
                <div class="card-header">
                    <h3>Guidelines</h3>
                </div>
                <ul style="font-size:13px;color:var(--gray-500);line-height:1.7;padding-left:18px;">
                    <li>Write objectively. Avoid guessing the seeker's identity.</li>
                    <li>Reflections stay private between you and your adviser.</li>
                    <li>Report safety concerns promptly using the case actions. Your adviser determines referrals and risk updates.</li>
                    <li>Complete documentation within 24 hours after the session ends.</li>
                </ul>
            </div>
        </div>

    </div>
    @include('partials.correction-log', ['report' => $report])
    @include('partials.char-counter')
@endsection
