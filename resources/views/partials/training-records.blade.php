{{-- Training Record Management. Needs $trainingRecords, $isAdviser and, for Helpers, $verifiedHours. --}}
<style>
    .tr-section { display: grid; gap: 16px; scroll-margin-top: 16px; }
    .tr-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; }
    .compass-ui .tr-head h2, .tr-head h2 { margin: 0; font-size: 18px; font-weight: 700; color: #111827; }
    .tr-head p { margin: 2px 0 0; font-size: 13px; color: #6b7280; }
    .tr-total { display: inline-flex; align-items: baseline; gap: 6px; padding: 8px 14px; border-radius: 12px; background: #eef8f1; border: 1px solid #d5eedc; }
    .tr-total strong { font-size: 24px; font-weight: 700; color: #0f3a24; font-variant-numeric: tabular-nums; }
    .tr-total span { font-size: 13px; color: #3d5246; }
    .tr-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; padding: 18px; border-radius: 14px; border: 1px solid #e4e8ee; background: #fbfcfb; }
    .tr-form .tr-wide { grid-column: 1 / -1; }
    .tr-field { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .tr-field input, .tr-field select, .tr-field textarea { width: 100%; min-height: 42px; padding: 8px 12px; border: 1px solid #dfe4ea; border-radius: 10px; font: inherit; font-size: 15px; font-weight: 400; background: #fff; }
    .tr-field textarea { min-height: 80px; resize: vertical; }
    .tr-error { font-size: 13px; font-weight: 500; color: #b42318; }
    .tr-list { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
    .tr-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px; padding: 14px 16px; border-radius: 12px; border: 1px solid #edf0f2; background: #fff; }
    .tr-item h3 { margin: 0; font-size: 15px; font-weight: 600; color: #111827; overflow-wrap: anywhere; }
    .tr-meta { margin: 3px 0 0; font-size: 13px; color: #6b7280; }
    .tr-proof { margin: 8px 0 0; font-size: 14px; line-height: 1.55; color: #374151; overflow-wrap: anywhere; }
    .tr-note { margin: 6px 0 0; font-size: 13px; color: #6b7280; }
    .tr-status { align-self: start; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .tr-status--pending { background: #fff7e6; color: #a15c07; } .tr-status--verified { background: #e7f6ec; color: #087341; } .tr-status--rejected { background: #fdeceb; color: #b42318; }
    .tr-review { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding-top: 10px; border-top: 1px dashed #e4e8ee; }
    .tr-review input { flex: 1 1 220px; min-height: 38px; padding: 6px 10px; border: 1px solid #dfe4ea; border-radius: 10px; font: inherit; font-size: 14px; }
    .tr-review button { min-height: 38px; padding: 6px 14px; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; }
    .tr-verify { border: 1px solid #087341; background: #087341; color: #fff; }
    .tr-reject { border: 1px solid #f1c9c5; background: #fff; color: #b42318; }
    .tr-empty { padding: 16px; border-radius: 12px; background: #f7f9f8; font-size: 14px; color: #6b7280; }
    @media (max-width: 640px) { .tr-form { grid-template-columns: minmax(0, 1fr); } .tr-item { grid-template-columns: minmax(0, 1fr); } }
</style>

<section class="ui-card tr-section" id="training-records" aria-labelledby="trHeading">
    <div class="tr-head">
        <div>
            <h2 id="trHeading">Training records</h2>
            <p>{{ $isAdviser ? 'Seminars, workshops, assessments and programs your Helpers attended. Verify each one against its proof.' : 'Log the seminars, workshops, assessments and programs you attended. Your Adviser verifies each one.' }}</p>
        </div>
        @unless($isAdviser)
            <p class="tr-total"><strong>{{ number_format($verifiedHours, 1) }}</strong><span>verified hours</span></p>
        @endunless
    </div>

    @unless($isAdviser)
        <form method="POST" action="{{ route('helper.training-records.store') }}" class="tr-form">
            @csrf
            <label class="tr-field" for="trType">Type
                <select id="trType" name="type" required>
                    @foreach(\App\Models\TrainingRecord::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <label class="tr-field" for="trTitle">Title<input id="trTitle" name="title" maxlength="160" value="{{ old('title') }}" required></label>
            <label class="tr-field" for="trProvider">Provider or organizer<input id="trProvider" name="provider" maxlength="160" value="{{ old('provider') }}"></label>
            <label class="tr-field" for="trDate">Date completed<input id="trDate" type="date" name="completed_on" max="{{ now('Asia/Manila')->toDateString() }}" value="{{ old('completed_on') }}" required></label>
            <label class="tr-field" for="trHours">Hours<input id="trHours" type="number" name="hours" min="0.5" max="200" step="0.5" value="{{ old('hours') }}" required></label>
            <label class="tr-field tr-wide" for="trProof">Proof<textarea id="trProof" name="proof_note" maxlength="1000" placeholder="For example: certificate of attendance from the Psychology Society, signed by the speaker" required>{{ old('proof_note') }}</textarea></label>
            @if($errors->hasAny(['type', 'title', 'provider', 'completed_on', 'hours', 'proof_note']))
                <p class="tr-error tr-wide" role="alert">{{ $errors->first('type') ?: $errors->first('title') ?: $errors->first('provider') ?: $errors->first('completed_on') ?: $errors->first('hours') ?: $errors->first('proof_note') }}</p>
            @endif
            <div class="tr-wide"><button type="submit" class="btn-primary"><x-ui-icon name="plus" /> Add training record</button></div>
        </form>
    @endunless

    @if($trainingRecords->isEmpty())
        <p class="tr-empty">{{ $isAdviser ? 'Your Helpers have not logged any training yet.' : 'No training logged yet.' }}</p>
    @else
        <ul class="tr-list">
            @foreach($trainingRecords as $record)
                <li class="tr-item">
                    <div>
                        <h3>{{ $record->title }}</h3>
                        <p class="tr-meta">
                            @if($isAdviser){{ $record->helper?->full_name ?? 'Helper' }} · @endif{{ $record->typeLabel() }}@if($record->provider) · {{ $record->provider }}@endif · {{ $record->completed_on->format('M j, Y') }} · {{ rtrim(rtrim(number_format($record->hours, 1), '0'), '.') }} h
                        </p>
                        <p class="tr-proof">{{ $record->proof_note }}</p>
                        @if($record->review_note)<p class="tr-note">Adviser note: {{ $record->review_note }}</p>@endif
                    </div>
                    <span class="tr-status tr-status--{{ $record->status }}">{{ $record->statusLabel() }}</span>
                    @if($isAdviser && $record->status === 'pending')
                        <form method="POST" action="{{ route('adviser.training-records.review', $record) }}" class="tr-review">
                            @csrf
                            @method('PATCH')
                            <input name="review_note" maxlength="1000" placeholder="Note (required when not verifying)" aria-label="Review note for {{ $record->title }}">
                            <button type="submit" name="decision" value="verified" class="tr-verify">Verify</button>
                            <button type="submit" name="decision" value="rejected" class="tr-reject">Not verified</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
