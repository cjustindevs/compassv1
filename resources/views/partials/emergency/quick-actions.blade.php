{{-- Things anyone on the case can do right now, not just read. Needs $case, $role, $canGuide, $recipients, $watchUrl. --}}
    <nav class="ec-actions" aria-label="Emergency actions">
        <button type="button" class="ec-action is-primary" data-dialog-open="ecRecord"><x-ui-icon name="clipboard" /><span><strong>Record an action</strong><small>Called a hotline, checked on the Helper…</small></span></button>
        @if($canGuide)<button type="button" class="ec-action" data-dialog-open="ecGuide"><x-ui-icon name="send" /><span><strong>Guide the Helper</strong><small>Send {{ $case->helper_first_name ?: 'the Helper' }} an instruction</small></span></button>@endif
        @if($recipients->isNotEmpty())<button type="button" class="ec-action" data-dialog-open="ecMessage"><x-ui-icon name="message" /><span><strong>Message the coordinator</strong><small>Offer backup or ask for an update</small></span></button>@endif
        @if($watchUrl)<a class="ec-action" href="{{ $watchUrl }}"><x-ui-icon name="eye" /><span><strong>Watch live peer support</strong><small>Read-only, recorded in the audit log</small></span></a>@endif
        <a class="ec-action is-danger" href="tel:1553"><x-ui-icon name="phone" /><span><strong>Call NCMH 1553</strong><small>Crisis line, free, 24/7</small></span></a>
    </nav>
