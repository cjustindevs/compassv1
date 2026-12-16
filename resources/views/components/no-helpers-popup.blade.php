{{--
 Shown when a Seeker tried to start a request while no Helper could take a session
 (RequestSupportController::noHelperAvailable). Lists the crisis hotlines, since the request was not sent.
--}}
@if(session('no_helpers_available'))
    @php
        $noHelperHotlines = \App\Models\EmergencyResource::published()->orderBy('agency_name')->get();
    @endphp
    <dialog id="noHelpersPopup" class="cm-dialog" data-tone="primary" aria-labelledby="noHelpersTitle">
        <div class="cm-head">
            <span class="cm-icon" aria-hidden="true"><x-ui-icon name="clock" /></span>
            <div>
                <h2 id="noHelpersTitle" class="cm-title">No Helpers are available right now</h2>
                <p class="cm-text">{{ session('no_helpers_available') }}</p>
            </div>
        </div>
        <div class="cm-body">
            <p class="nh-lead">If you are in danger or need help now, call:</p>
            <ul class="nh-hotlines">
                @forelse($noHelperHotlines as $hotline)
                    <li><span>{{ $hotline->agency_name }}</span><strong>{{ $hotline->hotline }}</strong></li>
                @empty
                    <li><span>Emergency services</span><strong>911</strong></li>
                @endforelse
            </ul>
        </div>
        <div class="cm-actions">
            <a href="{{ route('selfhelp') }}" class="cm-btn cm-btn--secondary">Self-help resources</a>
            <button type="button" class="cm-btn cm-btn--primary" data-close-no-helpers autofocus>OK</button>
        </div>
    </dialog>
    <style>
        #noHelpersPopup .nh-lead { margin: 0 0 8px; font-weight: 600; color: #7f1d1d; }
        #noHelpersPopup .nh-hotlines { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
        #noHelpersPopup .nh-hotlines li { display: flex; justify-content: space-between; gap: 12px; padding: 8px 12px; border-radius: 10px; background: #fef2f2; color: #7f1d1d; }
        #noHelpersPopup .nh-hotlines strong { white-space: nowrap; font-variant-numeric: tabular-nums; }
    </style>
    <script>
        (() => {
            const popup = document.getElementById('noHelpersPopup');
            if (!popup || typeof popup.showModal !== 'function') return;
            popup.querySelector('[data-close-no-helpers]').addEventListener('click', () => popup.close());
            popup.showModal();
        })();
    </script>
@endif
