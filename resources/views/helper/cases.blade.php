@extends('layouts.helper')

@section('title', 'Assigned Cases')

@section('heading', 'Assigned Cases')
@section('subheading', 'Sessions assigned to you, newest first.')

@section('content')
<div class="hf-page">

    <!-- Summary stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="stat-card">
            <span class="stat-label">Awaiting Action</span>
            <div class="stat-number" id="pendingCount" style="{{ $stats['pending'] > 0 ? 'color:var(--yellow-500);' : '' }}">{{ $stats['pending'] }}</div>
            <span class="text-xs text-gray-400">Accept or decline</span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Active</span>
            <div class="stat-number">{{ $stats['active'] }}</div>
            <span class="text-xs text-gray-400">In progress</span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Completed</span>
            <div class="stat-number">{{ $stats['completed'] }}</div>
            <span class="text-xs text-gray-400">Finished sessions</span>
        </div>
    </div>

    @if($choosing ?? false)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 mb-4" role="status" data-two-requests>
            <h2 class="font-semibold">You have two requests</h2>
            <p>An emergency request and another request are both waiting for you. Accept the one you'll take; the other goes back to the queue.</p>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3>All Cases</h3>
            <span class="text-xs text-gray-400">{{ $cases->total() }} {{ \Illuminate\Support\Str::plural('session', $cases->total()) }}</span>
        </div>
        <form method="GET" action="{{ route('helper.cases') }}" class="ui-filter-bar cases-filters" role="search" aria-label="Filter cases">
            <div class="ui-field ui-field--search"><label for="casesQ">Search</label><input id="casesQ" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="80" placeholder="Reference or Seeker alias"></div>
            <div class="ui-field"><label for="casesStatus">Status</label><select id="casesStatus" name="status"><option value="">All statuses</option>@foreach(['awaiting' => 'Awaiting acceptance', 'active' => 'Active', 'completed' => 'Completed', 'closed' => 'Cancelled or no-show'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="ui-field"><label for="casesMode">Mode</label><select id="casesMode" name="mode"><option value="">All modes</option>@foreach(['chat' => 'Chat', 'voice' => 'Voice'] as $value => $label)<option value="{{ $value }}" @selected(($filters['mode'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="ui-filter-buttons"><button type="submit" class="btn btn-primary">Apply</button><a href="{{ route('helper.cases') }}" class="btn btn-secondary">Reset</a></div>
        </form>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Seeker</th>
                        <th>Concern</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Requested</th>
                        <th>Rating</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cases as $case)
                        <tr>
                            <td class="font-medium">{{ $case['reference'] }}</td>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="avatar-sm">{{ \Illuminate\Support\Str::substr($case['alias'], 0, 2) }}</div>
                                    <div>
                                        <div class="font-medium">{{ $case['alias'] }}</div>
                                        <div class="text-xs text-gray-400">{{ $case['gender'] ? ucfirst($case['gender']) . ($case['age'] ? ' · ' . $case['age'] . ' yrs' : '') : ($case['age'] ? $case['age'] . ' yrs' : '—') }}</div>
                                        @if($case['pending'])<div class="text-xs text-gray-500" data-case-history>{{ $case['earlier'] ? \App\Services\SeekerHistoryService::label($case['earlier'], $case['earlier_with_you']).'. Summaries in the brief' : 'First COMPASS session' }}</div>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="text-sm text-gray-500">{{ Illuminate\Support\Str::limit($case['concern'], 24) }}</td>
                            <td>{{ $case['mode'] }}</td>
                            <td><span class="status-badge {{ str_replace('_', '-', $case['status']) }}">{{ $case['status_label'] }}</span>@if($case['emergency'] ?? false) <span class="case-emergency-tag" data-emergency-tag>Emergency</span>@endif</td>
                            <td class="text-sm text-gray-500">
                                {{ $case['created'] }}
                                <div class="text-xs text-gray-400">{{ $case['waiting'] }}</div>
                                @if($case['scheduled_start'])
                                    <div class="text-xs font-medium text-emerald-600 mt-1"> {{ $case['scheduled_start']->setTimezone(config('app.schedule_timezone'))->format('M d, h:i A') }}</div>
                                @endif
                            </td>
                            <td>
                                @if($case['rating'])
                                    <span class="pill case-rating">{{ $case['rating'] }}</span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @if($case['pending'] && $case['accepted'])
                                    <form method="POST" action="{{ route('helper.session.begin', $case['id']) }}">@csrf<input type="hidden" name="from" value="cases-begin"><button type="submit" class="btn btn-primary btn-sm"><x-ui-icon name="play" /> Start session</button></form>
                                @elseif($case['pending'])
                                    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:8px;">
                                        <div style="display:flex;gap:6px;justify-content:flex-end;">
                                            <button type="button" class="btn btn-secondary btn-sm" data-toggle-decline="{{ $case['id'] }}" aria-expanded="false" aria-controls="decline-form-{{ $case['id'] }}"><x-ui-icon name="close"  /> Decline</button>
                                            {{-- Accepting happens on the brief, together with starting the session. --}}
                                            <a href="{{ route('helper.session.pre-assessment', $case['id']) }}" class="btn btn-primary btn-sm"><x-ui-icon name="file-lines" /> Review brief</a>
                                        </div>
                                        <form method="POST" action="{{ route('helper.cases.decline', ['id' => $case['id']]) }}"
                                              data-confirm="Decline case?"
                                              data-confirm-message="This case will be returned to the queue and reassigned."
                                              data-confirm-text="Decline"
                                              id="decline-form-{{ $case['id'] }}"
                                              class="decline-panel hidden" style="min-width:230px;text-align:left;">
                                            @csrf<input type="hidden" name="from" value="cases-decline">
                                            <select name="reason" class="form-control" required aria-label="Reason for declining">
                                                <option value="">Choose a reason...</option>
                                                @foreach(\App\Http\Controllers\Helper\HelperCaseController::DECLINE_REASONS as $value=>$label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" name="reason_other" class="form-control" maxlength="200" placeholder="Describe the reason" aria-label="Describe the reason for declining" data-reason-other hidden style="margin-top:6px;">
                                            <div style="display:flex;justify-content:flex-end;gap:6px;margin-top:6px;">
                                                <button type="button" class="btn btn-secondary btn-sm" data-cancel-decline="{{ $case['id'] }}">Cancel</button>
                                                <button type="submit" class="btn btn-outline-danger btn-sm"><x-ui-icon name="close"  /> Confirm decline</button>
                                            </div>
                                        </form>
                                    </div>
                                @elseif($case['expired'])
                                    <span class="text-gray-400 text-sm"> Expired</span>
                                @elseif($case['completed'])
                                    <a href="{{ route('helper.session.notes', ['id' => $case['id']]) }}" class="btn btn-secondary btn-sm"><x-ui-icon name="file-text"  /> Notes</a>
                                @else
                                    <a href="{{ route('helper.session.chat', ['id' => $case['id']]) }}" class="btn btn-secondary btn-sm"><x-ui-icon name="message"  /> Open</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">

                                    @if(array_filter($filters ?? []))
                                    <h3>No cases match these filters</h3>
                                    <p>Change or reset the filters to see more cases.</p>
                                    @else
                                    <h3>No cases assigned yet</h3>
                                    <p>No action is needed right now. New assignments will appear here when a case becomes available.</p>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $cases->links() }}
    </div>

</div>
@endsection

@section('styles')
<style>.case-emergency-tag{display:inline-block;margin-left:4px;padding:2px 8px;border-radius:999px;background:#fef2f2;color:#b91c1c;font-size:11px;font-weight:600}</style>
@endsection

@section('scripts')
@include('partials.reason-other-script')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-toggle-decline]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const panel = document.getElementById('decline-form-' + btn.dataset.toggleDecline);
                const opening = panel.classList.contains('hidden');
                panel.classList.toggle('hidden');
                btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });
        });

        document.querySelectorAll('[data-cancel-decline]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const panel = document.getElementById('decline-form-' + btn.dataset.cancelDecline);
                panel.classList.add('hidden');
                const toggle = document.querySelector('[data-toggle-decline="' + btn.dataset.cancelDecline + '"]');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
            });
        });
    });
</script>
@endsection
