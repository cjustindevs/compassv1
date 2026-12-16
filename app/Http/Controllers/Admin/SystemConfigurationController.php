<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Services\OtpMailConfiguration;
use App\Services\StaffAgreement;
use App\Support\ProgramRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * System configuration (Administrator only): the program rules everyone works under, and a
 * read-only summary of how this copy of COMPASS is deployed. Secrets are never shown.
 */
class SystemConfigurationController extends Controller
{
    public function index(Request $request, OtpMailConfiguration $mail): View
    {
        $rules = collect(ProgramRules::definitions())
            ->map(fn (array $rule, string $key) => $rule + ['key' => $key, 'value' => ProgramRules::value($key)]);

        return view('admin.configuration.index', [
            'admin' => $request->user(),
            'rules' => $rules,
            'deployment' => $this->deployment($mail),
            'agreement' => app(StaffAgreement::class)->text(),
            'agreementProgress' => app(StaffAgreement::class)->progress(),
            'agreementStatus' => app(StaffAgreement::class)->statusList(),
        ]);
    }

    /** The staff confidentiality agreement; an empty text turns it off. */
    public function agreement(Request $request, StaffAgreement $agreement): RedirectResponse
    {
        $data = $request->validateWithBag('agreement', ['agreement_text' => ['nullable', 'string', 'max:20000']],
            ['agreement_text.max' => 'Keep the agreement under 20,000 characters.']);
        $before = $agreement->version();
        $agreement->save((string) ($data['agreement_text'] ?? ''), $request->user(), $request);
        $status = match (true) {
            $before === $agreement->version() => 'The staff confidentiality agreement did not change.',
            $agreement->version() === null => 'Removed the staff confidentiality agreement. Staff are no longer asked to accept it.',
            default => 'Saved the staff confidentiality agreement. Staff accept it the next time they open a page.',
        };

        return redirect()->route('admin.configuration')->with('configuration_status', $status);
    }

    public function update(Request $request): RedirectResponse
    {
        $definitions = ProgramRules::definitions();
        $rules = $messages = [];
        foreach ($definitions as $key => $rule) {
            $rules[$key] = ['required', 'integer', 'min:'.$rule['min'], 'max:'.$rule['max']];
            $messages[$key.'.*'] = 'Enter a whole number from '.$rule['min'].' to '.$rule['max'].'.';
        }
        $data = $request->validate($rules, $messages);

        $changed = [];
        foreach ($definitions as $key => $rule) {
            $before = ProgramRules::value($key);
            $after = (int) $data[$key];
            if ($before === $after) {
                continue;
            }
            SystemSetting::put($rule['setting'], $after);
            AuditLog::create([
                'user_account_id' => $request->user()->id,
                'action' => 'program_setting_changed',
                'module' => 'system_configuration',
                'description' => $rule['label'].' changed from '.$before.' to '.$after.' '.$rule['unit'].'.',
                'target_type' => 'system_settings',
                'outcome' => 'success',
                'metadata' => ['setting' => $rule['setting'], 'from' => $before, 'to' => $after],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);
            $changed[] = $rule['label'];
        }

        $status = $changed === []
            ? 'No rules changed.'
            : 'Saved: '.implode(', ', $changed).'. The change is recorded in the Audit Logs.';

        return redirect()->route('admin.configuration')->with('configuration_status', $status);
    }

    /** @return list<array{label: string, value: string, note?: string}> */
    private function deployment(OtpMailConfiguration $mail): array
    {
        $production = app()->environment('production');
        $email = match (true) {
            app()->environment('local') && $mail->demoEnabled() => 'Demo mode: codes and links are shown on screen',
            $mail->usesResendApi() => filled(config('services.resend.key')) ? 'Resend email service' : 'Not set up: RESEND_API_KEY is missing',
            $mail->canDeliver((string) config('mail.default')) => 'Mail server ('.config('mail.default').')',
            default => 'Not set up: emails are only written to the log',
        };

        return [
            ['label' => 'Environment', 'value' => $production ? 'Production' : ucfirst((string) app()->environment())],
            ['label' => 'Site address', 'value' => (string) config('app.url')],
            ['label' => 'Time zone', 'value' => 'Saved in UTC, shown in Philippine Time (Asia/Manila)'],
            ['label' => 'Sign-in timeout', 'value' => 'Administrators after '.(int) config('compass.admin_idle_minutes').' minutes idle; others after '.(int) config('compass.idle_minutes').' minutes'],
            ['label' => 'Administrator two-factor', 'value' => config('compass.admin_two_factor_required') ? 'Required' : 'Not required'],
            ['label' => 'Email delivery', 'value' => $email],
            ['label' => 'Software', 'value' => 'PHP '.PHP_VERSION.', Laravel '.app()->version()],
        ];
    }
}
