<x-admin.layout
    title="System Configuration"
    page-title="System Configuration"
    page-subtitle="Program rules and deployment"
    active-nav="configuration"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    <section class="config-page">
        <nav class="admin-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('admin.dashboard') }}">COMPASS</a>
            <span aria-hidden="true">/</span>
            <span>Admin</span>
            <span aria-hidden="true">/</span>
            <strong aria-current="page">System configuration</strong>
        </nav>

        <header class="page-heading">
            <h1>System configuration</h1>
            <p>Rules every Helper, Adviser and Moderator works under, and how this copy of COMPASS is set up.</p>
        </header>

        @if (session('configuration_status'))
            <div class="admin-flash admin-flash-success" role="status">{{ session('configuration_status') }}</div>
        @endif
        @if ($errors->any())
            <div class="admin-flash admin-flash-error" role="alert">Nothing was saved. Fix the highlighted {{ $errors->count() === 1 ? 'rule' : 'rules' }} and try again.</div>
        @endif

        <div class="config-layout">
            <section class="settings-card config-card" aria-labelledby="config-rules-title">
                <header>
                    <h2 id="config-rules-title">Program rules</h2>
                    <p>Changes apply right away. Each change is recorded in the Audit Logs with the old and new value.</p>
                </header>

                <form method="POST" action="{{ route('admin.configuration.update') }}" novalidate>
                    @csrf
                    @method('PATCH')
                    @foreach ($rules as $rule)
                        @php($fieldId = 'rule-'.$rule['key'])
                        <div class="settings-row config-rule @error($rule['key']) has-error @enderror">
                            <div class="settings-row-copy">
                                <label for="{{ $fieldId }}"><strong>{{ $rule['label'] }}</strong></label>
                                <span id="{{ $fieldId }}-help">{{ $rule['help'] }} Allowed: {{ $rule['min'] }} to {{ $rule['max'] }}. Documented default: {{ $rule['default'] }}.</span>
                                @error($rule['key'])<span class="settings-field-error" id="{{ $fieldId }}-error" role="alert">{{ $message }}</span>@enderror
                            </div>
                            <div class="settings-row-action">
                                <input id="{{ $fieldId }}" class="settings-number" type="number" inputmode="numeric" name="{{ $rule['key'] }}"
                                    min="{{ $rule['min'] }}" max="{{ $rule['max'] }}" step="1" required
                                    value="{{ old($rule['key'], $rule['value']) }}" data-default="{{ $rule['default'] }}"
                                    aria-describedby="{{ $fieldId }}-help {{ $fieldId }}-unit @error($rule['key']) {{ $fieldId }}-error @enderror"
                                    @error($rule['key']) aria-invalid="true" @enderror>
                                <span id="{{ $fieldId }}-unit" class="settings-unit">{{ $rule['unit'] }}</span>
                            </div>
                        </div>
                    @endforeach
                    <div class="config-actions">
                        <button class="admin-button admin-button-secondary" type="button" data-config-defaults>
                            <x-admin.icon name="undo" :size="17" /> Fill in documented defaults
                        </button>
                        <button class="admin-button admin-button-primary" type="submit">
                            <x-admin.icon name="save" :size="17" /> Save changes
                        </button>
                    </div>
                </form>
            </section>

            <section class="settings-card config-card" aria-labelledby="config-deployment-title">
                <header>
                    <h2 id="config-deployment-title">Deployment</h2>
                    <p>Set on the hosting service (Render), not here. Passwords and keys are never shown.</p>
                </header>
                <dl class="config-facts">
                    @foreach ($deployment as $fact)
                        <div>
                            <dt>{{ $fact['label'] }}</dt>
                            <dd>{{ $fact['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="config-footnote">
                    <a href="{{ route('admin.system-health') }}">See the security checks on System Health</a>
                </p>
            </section>

            <section class="settings-card config-card config-agreement" aria-labelledby="config-agreement-title">
                <header>
                    <h2 id="config-agreement-title">Staff confidentiality agreement</h2>
                    <p>Helpers, Moderators, Advisers and Professionals accept this once before they continue. If you change the text, they accept the new version. Leave it empty to stop asking.</p>
                </header>
                <form method="POST" action="{{ route('admin.configuration.agreement') }}" novalidate>
                    @csrf
                    @method('PATCH')
                    <div class="config-agreement-body">
                        <p class="config-agreement-status" id="config-agreement-status">
                            @if ($agreement)
                                In use. {{ $agreementProgress['accepted'] }} of {{ $agreementProgress['staff'] }} staff accounts have accepted this version.
                            @else
                                Not in use. Staff are not asked to accept anything until you add the text.
                            @endif
                        </p>
                        <label for="config-agreement-text"><strong>Agreement text</strong></label>
                        <textarea id="config-agreement-text" name="agreement_text" rows="10" maxlength="20000"
                            aria-describedby="config-agreement-status @error('agreement_text', 'agreement') config-agreement-error @enderror"
                            @error('agreement_text', 'agreement') aria-invalid="true" @enderror>{{ old('agreement_text', $agreement) }}</textarea>
                        @error('agreement_text', 'agreement')<span class="settings-field-error" id="config-agreement-error" role="alert">{{ $message }}</span>@enderror
                        <small class="config-agreement-hint">Start a line with # for a heading (## and ### for smaller ones) and wrap words in **two asterisks** for bold.</small>
                    </div>
                    <div class="config-actions">
                        <button class="admin-button admin-button-primary" type="submit">
                            <x-admin.icon name="save" :size="17" /> Save agreement
                        </button>
                    </div>
                </form>
                @if ($agreement && $agreementStatus->isNotEmpty())
                    @php($statusCounts = $agreementStatus->countBy('status'))
                    <div class="config-agreement-people">
                        <h3>Who has decided</h3>
                        <p>{{ $statusCounts['accepted'] ?? 0 }} accepted, {{ $statusCounts['declined'] ?? 0 }} did not accept, {{ $statusCounts['waiting'] ?? 0 }} not yet decided.</p>
                        <div class="config-agreement-table-wrap">
                            <table class="config-agreement-table">
                                <caption class="sr-only">Staff decisions on the current agreement</caption>
                                <thead><tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Decision</th><th scope="col">Date</th></tr></thead>
                                <tbody>
                                    @foreach ($agreementStatus as $row)
                                        <tr>
                                            <td>{{ $row['name'] }}</td>
                                            <td>{{ $row['role'] }}</td>
                                            <td><span class="config-agreement-badge is-{{ $row['status'] }}">{{ ['accepted' => 'Accepted', 'declined' => 'Did not accept', 'waiting' => 'Not yet decided'][$row['status']] }}</span></td>
                                            <td>{{ $row['date'] ? $row['date']->timezone('Asia/Manila')->format('M j, Y, g:i A') : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </section>
        </div>
    </section>

    <script>
        document.querySelector('[data-config-defaults]')?.addEventListener('click', () => {
            document.querySelectorAll('.config-rule input[data-default]').forEach((input) => { input.value = input.dataset.default; });
            document.querySelector('.config-rule input')?.focus();
        });
    </script>
</x-admin.layout>
