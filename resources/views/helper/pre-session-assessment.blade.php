@extends('layouts.helper')

@section('title', 'Pre-Session Brief')

@section('heading', 'Pre-Session Brief')
@section('subheading', 'Read this first, then accept and start in one step.')

@section('styles')
<style>
    .brief { display:grid; gap:16px; }
    .brief-top { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; }
    .brief-top h2 { font-size:20px; font-weight:700; color:var(--gray-800); margin:0 0 8px; }
    .brief-tags { display:flex; flex-wrap:wrap; gap:6px; }
    .brief-tag { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; background:var(--gray-100,#f3f4f6); color:var(--gray-700,#374151); font-size:12px; font-weight:600; }
    .brief-tag .compass-icon { width:14px; height:14px; }
    .brief-tag--risk-high, .brief-tag--risk-emergency { background:#fef2f2; color:#b91c1c; }
    .brief-tag--risk-moderate { background:#fffbeb; color:#92400e; }
    .brief-timer { display:inline-flex; align-items:center; gap:6px; padding:6px 12px; border-radius:999px; background:var(--green-50,#ecfdf5); color:var(--green-700,#047857); font-size:13px; font-weight:700; font-variant-numeric:tabular-nums; }
    .brief-timer[data-low] { background:#fffbeb; color:#92400e; }
    .brief-timer[data-expired] { background:#fef2f2; color:#b91c1c; }
    .brief-note { display:flex; gap:12px; align-items:flex-start; padding:14px 16px; border-radius:12px; border:1px solid #bfdbfe; background:#eff6ff; color:#1e3a8a; font-size:14px; line-height:1.55; }
    .brief-note .compass-icon { flex:none; margin-top:2px; }
    .brief-note strong { display:block; margin-bottom:2px; }
    .brief-note--alert { border-color:#fecaca; background:#fef2f2; color:#7f1d1d; }
    .brief-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr)); gap:16px; }
    .brief-panel { border:1px solid var(--gray-200,#e5e7eb); border-radius:12px; padding:18px; min-width:0; }
    .brief-panel h3 { display:flex; align-items:center; gap:8px; font-size:15px; font-weight:700; color:var(--gray-800); margin:0 0 12px; }
    .brief-panel h3 .compass-icon { color:var(--green-600,#059669); }
    .brief-label { font-size:12px; font-weight:600; color:var(--gray-500,#6b7280); margin:14px 0 4px; }
    .brief-label:first-of-type { margin-top:0; }
    .brief-text { font-size:14px; line-height:1.6; color:var(--gray-800); white-space:pre-wrap; overflow-wrap:anywhere; margin:0; }
    .brief-muted { font-size:13px; color:var(--gray-500,#6b7280); margin:12px 0 0; }
    .brief-history { list-style:none; margin:0; padding:0; display:grid; gap:10px; }
    .brief-history li { padding:12px 14px; border-radius:10px; background:var(--gray-50,#f9fafb); border:1px solid var(--gray-100,#f3f4f6); }
    .brief-history-head { display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; font-size:13px; font-weight:600; color:var(--gray-800); }
    .brief-history-meta { font-size:12px; color:var(--gray-500,#6b7280); margin-top:2px; }
    .brief-result { font-size:12px; font-weight:700; padding:2px 8px; border-radius:999px; background:#ecfdf5; color:#047857; white-space:nowrap; }
    .brief-result[data-result="Needs follow-up"] { background:#fffbeb; color:#92400e; }
    .brief-result[data-result="Needs referral"] { background:#fef2f2; color:#b91c1c; }
    .brief-history .brief-text { font-size:13px; margin-top:8px; }
    .brief-history-more { margin-top:10px; }
    .brief-history-more summary { cursor:pointer; font-size:13px; font-weight:600; color:var(--green-700,#047857); }
    .brief-history-tags { display:flex; flex-wrap:wrap; gap:6px; margin-top:6px; }
    .brief-tag { display:inline-flex; padding:2px 8px; border-radius:999px; font-size:12px; font-weight:600; background:#eef2ff; color:#3730a3; }
    .brief-tag--alert { background:#fef2f2; color:#b91c1c; }
    .brief-actions { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; padding-top:16px; border-top:1px solid var(--gray-200,#e5e7eb); }
    .brief-decline { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .brief-decline select { min-width:200px; }
    .brief-begin { display:grid; justify-items:end; gap:6px; margin-left:auto; }
    .brief-begin .btn { min-width:220px; justify-content:center; }
    .brief-begin small { font-size:12px; color:var(--gray-500,#6b7280); }
    @media (max-width:640px) { .brief-begin, .brief-begin .btn, .brief-decline, .brief-decline select { width:100%; justify-items:stretch; } }
</style>
@endsection

@section('content')
@include('partials.sensitive-guard', ['page' => 'Pre-session assessment', 'target' => $session])
@php
    $voice = $session->session_type === 'voice';
    $risk = $session->risk_level ?: 'low';
    $accepted = (bool) $session->helper_accepted_at;
@endphp

    <a href="{{ route('helper.cases.show', ['id' => $session->id]) }}" class="btn btn-secondary btn-sm mb-4">
        <x-ui-icon name="arrow-left" /> Back to case
    </a>

    <div class="card brief" style="padding:20px;">
        <div class="brief-top">
            <div>
                <h2>{{ $session->seeker?->generated_alias ?? 'Anonymous Seeker' }}</h2>
                <div class="brief-tags">
                    <span class="brief-tag"><x-ui-icon :name="$voice ? 'phone' : 'message'" /> {{ $voice ? 'Voice call (recorded)' : 'Text chat' }}</span>
                    @if($session->preferred_language)<span class="brief-tag"><x-ui-icon name="globe" /> {{ $session->preferred_language }}</span>@endif
                    <span class="brief-tag brief-tag--risk-{{ $risk }}"><x-ui-icon name="shield" /> {{ ucfirst($risk) }} risk</span>
                    @if($session->submitted_at)<span class="brief-tag"><x-ui-icon name="clock" /> Requested {{ $session->submitted_at->diffForHumans() }}</span>@endif
                </div>
            </div>
            @if($timeRemaining !== null)
                <div class="brief-timer" data-brief-timer data-seconds="{{ $timeRemaining }}" role="timer" aria-live="off">
                    <x-ui-icon name="hourglass-half" /> <span data-brief-timer-text>{{ intdiv($timeRemaining, 60) }}m {{ str_pad((string) ($timeRemaining % 60), 2, '0', STR_PAD_LEFT) }}s left to accept</span>
                </div>
            @endif
        </div>

        @if($screeningSummary['is_emergency'])
            <div class="brief-note brief-note--alert" role="alert">
                <x-ui-icon name="triangle-exclamation" />
                <div><strong>Safety-flagged request</strong>Follow the emergency protocol. Your supervising Adviser is notified when the session starts.</div>
            </div>
        @endif

        @if($otherWaiting ?? null)
            <div class="brief-note brief-note--alert" role="status" data-other-request>
                <x-ui-icon name="circle-info" />
                <div><strong>You have two requests</strong>{{ \App\Services\PairedOffers::isEmergency($otherWaiting) ? 'An emergency request is also waiting for you.' : 'Another request is also waiting for you.' }} If you accept this one, the other goes back to the queue. <a href="{{ route('helper.session.pre-assessment', $otherWaiting->id) }}">Review the other request</a></div>
            </div>
        @endif

        @if($history['same_helper'] === 'you')
            <div class="brief-note">
                <x-ui-icon name="user-check" />
                <div><strong>This Seeker asked to talk with you again.</strong>Pick up from your last session together, and check what has changed since then.</div>
            </div>
        @elseif($history['same_helper'] === 'other')
            <div class="brief-note">
                <x-ui-icon name="users" />
                <div><strong>This Seeker asked for their previous Helper, who isn't available right now.</strong>Early on, let them know you've read how their earlier sessions went, and ask what they'd like to continue from.</div>
            </div>
        @endif

        <div class="brief-grid">
            <section class="brief-panel" aria-labelledby="brief-shared">
                <h3 id="brief-shared"><x-ui-icon name="comment-dots" /> What they shared</h3>
                <p class="brief-label">Concern</p>
                <p class="brief-text"><strong>{{ $screeningSummary['concern_category'] }}</strong></p>
                <p class="brief-label">Screening</p>
                <p class="brief-text">{{ $screeningSummary['summary'] }}</p>
                <p class="brief-label">In their words</p>
                <p class="brief-text">{{ $screeningSummary['description'] ?: 'No description provided for this request.' }}</p>
                @if($screeningSummary['custom_concern'])
                    <p class="brief-label">Other concern</p>
                    <p class="brief-text">{{ $screeningSummary['custom_concern'] }}</p>
                @endif
                @if($voice)
                    <p class="brief-muted">The Seeker agreed to a recorded voice call. You'll agree once before your first call in this session.</p>
                @endif
            </section>

            <section class="brief-panel" aria-labelledby="brief-history">
                <h3 id="brief-history"><x-ui-icon name="clock" /> History with COMPASS</h3>
                @if($history['total'] === 0)
                    <p class="brief-text">This is their first COMPASS session.</p>
                @else
                    <p class="brief-text">{{ $history['total'] }} earlier {{ \Illuminate\Support\Str::plural('session', $history['total']) }}{{ $history['with_you'] ? ', '.$history['with_you'].' with you' : '' }}.</p>
                    @if($history['emergencies'] || $history['referrals'])
                        <p class="brief-text brief-history-flags">{{ collect([$history['emergencies'] ? $history['emergencies'].' with an emergency report' : null, $history['referrals'] ? $history['referrals'].' with a referral to a Professional' : null])->filter()->implode('; ') }}.</p>
                    @endif
                    @php $shownCount = \App\Services\SeekerHistoryService::SHOWN; @endphp
                    <ul class="brief-history" style="margin-top:12px;">
                        @foreach($history['sessions'] as $past)
                            @if($loop->index === $shownCount)
                                </ul>
                                <details class="brief-history-more"><summary>Show all {{ count($history['sessions']) }} sessions</summary>
                                <ul class="brief-history" style="margin-top:10px;">
                            @endif
                            <li>
                                <div class="brief-history-head">
                                    <span>{{ $past['concern'] }}</span>
                                    @if($past['result'])<span class="brief-result" data-result="{{ $past['result'] }}">{{ $past['result'] }}</span>@endif
                                </div>
                                @if($past['emergency'] || $past['referral'])
                                    <div class="brief-history-tags">
                                        @if($past['emergency'])<span class="brief-tag brief-tag--alert">Emergency reported</span>@endif
                                        @if($past['referral'])<span class="brief-tag">Referred to a Professional</span>@endif
                                    </div>
                                @endif
                                <div class="brief-history-meta">
                                    {{ collect([$past['date']?->format('M j, Y') ?? 'Date not recorded', $past['mode'], $past['minutes'] ? $past['minutes'].' min' : null, $past['with_you'] ? 'With you' : 'Another Helper'])->filter()->implode(' · ') }}
                                </div>
                                @if($past['follow_up'])
                                    <p class="brief-text"><strong>Follow-up plan:</strong> {{ $past['follow_up'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if(count($history['sessions']) > $shownCount)</details>@endif
                    @if($history['total'] > count($history['sessions']))
                        <p class="brief-muted">Showing the {{ count($history['sessions']) }} most recent.</p>
                    @endif
                @endif
                <p class="brief-muted">Shows how earlier sessions ended and the follow-up plan. Chat content and private reflections stay private.</p>
            </section>
        </div>

        <div class="brief-actions">
            @unless($accepted)
                <form method="POST" action="{{ route('helper.cases.decline', ['id' => $session->id]) }}" class="brief-decline"
                      data-confirm="Decline this request?"
                      data-confirm-message="It goes back to the queue and another Helper is matched."
                      data-confirm-text="Decline"
                      data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
                    @csrf<input type="hidden" name="from" value="brief-decline">
                    <label class="sr-only" for="brief-decline-reason">Reason for declining</label>
                    <select id="brief-decline-reason" name="reason" class="form-control" required>
                        <option value="">Reason for declining</option>
                        @foreach(\App\Http\Controllers\Helper\HelperCaseController::DECLINE_REASONS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="reason_other" class="form-control" maxlength="200" placeholder="Describe the reason" aria-label="Describe the reason for declining" data-reason-other hidden>
                    <button type="submit" class="btn btn-outline-danger"><x-ui-icon name="close" /> Decline</button>
                </form>
            @endunless
            <form method="POST" action="{{ route('helper.session.begin', $session->id) }}" class="brief-begin" data-brief-begin>
                @csrf<input type="hidden" name="from" value="brief-begin">
                <button type="submit" class="btn btn-primary" data-brief-begin-button>
                    <x-ui-icon name="play" /> {{ $accepted ? 'Start session' : 'Accept and start session' }}
                </button>
                <small data-brief-begin-hint>{{ $voice ? 'Opens the chat. Call from there when you are ready.' : 'Opens the chat with the Seeker.' }}</small>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
@include('partials.reason-other-script')
<script>
(() => {
    // One click: stop a double submit while the session starts.
    document.querySelector('[data-brief-begin]')?.addEventListener('submit', event => {
        const button = event.currentTarget.querySelector('[data-brief-begin-button]');
        if (button.disabled) { event.preventDefault(); return; }
        button.disabled = true;
        button.lastChild.textContent = ' Starting…';
    });
    // Live countdown for an unaccepted recommendation.
    const timer = document.querySelector('[data-brief-timer]');
    if (!timer) return;
    const text = timer.querySelector('[data-brief-timer-text]');
    const ends = Date.now() + Number(timer.dataset.seconds) * 1000;
    const tick = () => {
        const left = Math.max(0, Math.round((ends - Date.now()) / 1000));
        if (left === 0) {
            timer.setAttribute('data-expired', '');
            text.textContent = 'Time ran out: this request returns to the queue';
            const button = document.querySelector('[data-brief-begin-button]');
            if (button) button.disabled = true;
            document.querySelector('[data-brief-begin-hint]').textContent = 'Another Helper will be matched.';
            return;
        }
        if (left <= 60) timer.setAttribute('data-low', '');
        text.textContent = Math.floor(left / 60) + 'm ' + String(left % 60).padStart(2, '0') + 's left to accept';
        setTimeout(tick, 1000);
    };
    tick();
})();
</script>
@endsection
