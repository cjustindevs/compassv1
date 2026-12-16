<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Helper;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SessionDurationService;
use App\Support\ProgramRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin: Manage system configuration. Program rules are editable within safe limits and every change is audited. */
class SystemConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function defaults(array $changes = []): array
    {
        return $changes + collect(ProgramRules::definitions())->map(fn ($rule) => $rule['default'])->all();
    }

    public function test_only_administrators_can_open_or_change_the_configuration(): void
    {
        foreach (['adviser', 'moderator', 'helper', 'professional', 'seeker'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.configuration'))->assertRoleBlocked();
            $this->actingAs($user)->patch(route('admin.configuration.update'), $this->defaults(['session_minutes' => 60]))->assertForbidden();
        }
        $this->assertSame(90, ProgramRules::sessionMinutes());
    }

    public function test_page_lists_every_rule_with_its_limits_and_the_deployment_summary_without_secrets(): void
    {
        config(['services.resend.key' => 're_secret_value_123']);
        $admin = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($admin)->get(route('admin.configuration'))->assertOk()
            ->assertSee('System configuration')->assertSee('Program rules')->assertSee('Deployment')
            ->assertSee('Session time limit')->assertSee('Sessions per Helper duty')->assertSee('Helpers per Adviser')
            ->assertSee('Break time limit')->assertSee('Stop new sessions before duty ends')->assertSee('Referral turnaround period')
            ->assertSee('Allowed: 30 to 180. Documented default: 90.')
            ->assertSee('Saved in UTC, shown in Philippine Time (Asia/Manila)')
            ->assertDontSee('re_secret_value_123')->assertDontSee((string) config('app.key'))->getContent();
        $this->assertMatchesRegularExpression('/name="session_minutes"\s+min="30" max="180"/', $html);
        // The rail links to the page under System.
        $this->assertStringContainsString('href="'.route('admin.configuration').'"', $html);
    }

    public function test_saving_changes_only_what_changed_and_records_before_and_after(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.configuration.update'), $this->defaults(['session_minutes' => 60, 'sessions_per_duty' => 3]))
            ->assertRedirect(route('admin.configuration'))
            ->assertSessionHas('configuration_status', 'Saved: Session time limit, Sessions per Helper duty. The change is recorded in the Audit Logs.');

        $this->assertSame(60, ProgramRules::sessionMinutes());
        $this->assertSame(3, ProgramRules::sessionsPerDuty());
        $logs = AuditLog::where('action', 'program_setting_changed')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['setting' => 'program.session_minutes', 'from' => 90, 'to' => 60], $logs[0]->metadata);
        $this->assertSame('Session time limit changed from 90 to 60 minutes.', $logs[0]->description);
        $this->assertSame('system_configuration', $logs[0]->module);
        $this->assertSame($admin->id, $logs[0]->user_account_id);

        // Saving again without changes writes nothing new.
        $this->patch(route('admin.configuration.update'), $this->defaults(['session_minutes' => 60, 'sessions_per_duty' => 3]))
            ->assertSessionHas('configuration_status', 'No rules changed.');
        $this->assertSame(2, AuditLog::where('action', 'program_setting_changed')->count());
    }

    public function test_values_outside_the_safe_limits_are_rejected_and_nothing_is_saved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.configuration.update'), $this->defaults(['session_minutes' => 20, 'sessions_per_duty' => 2.5, 'helpers_per_adviser' => 12]))
            ->assertSessionHasErrors(['session_minutes' => 'Enter a whole number from 30 to 180.', 'sessions_per_duty']);
        $this->assertSame(15, ProgramRules::helpersPerAdviser(), 'A valid field is not saved when another field fails.');
        $this->assertSame(0, AuditLog::where('action', 'program_setting_changed')->count());

        $this->patch(route('admin.configuration.update'), array_diff_key($this->defaults(), ['break_timeout_minutes' => 1]))
            ->assertSessionHasErrors('break_timeout_minutes');
    }

    public function test_a_bad_stored_value_is_kept_inside_the_limits(): void
    {
        SystemSetting::put('program.sessions_per_duty', 99);
        SystemSetting::put('program.session_minutes', 'not a number');
        $this->assertSame(5, ProgramRules::sessionsPerDuty());
        $this->assertSame(90, ProgramRules::sessionMinutes());
        SystemSetting::put('program.last_call_minutes', 0);
        $this->assertSame(0, ProgramRules::lastCallMinutes(), 'Zero is a real choice for last call, not "unset".');
    }

    public function test_the_rest_of_compass_uses_the_saved_rules(): void
    {
        SystemSetting::put('program.sessions_per_duty', 3);
        SystemSetting::put('program.helpers_per_adviser', 5);
        SystemSetting::put('program.session_minutes', 60);

        $helperUser = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'first_name' => 'Hal', 'last_name' => 'One', 'email' => $helperUser->email]);
        $this->assertSame(3, $helper->getRemainingCapacity());
        $this->assertSame(5, Helper::getRemainingSlotsForAdviser(999));

        $session = new \App\Models\Session(['session_status' => 'active']);
        $session->start_time = now()->subMinutes(30);
        $state = app(SessionDurationService::class)->state($session);
        $this->assertSame(3600, $state['limit_seconds']);
        $this->assertFalse($state['warning']);
        $session->start_time = now()->subMinutes(56);
        $this->assertTrue(app(SessionDurationService::class)->state($session)['warning'], 'The wrap-up warning comes five minutes before the limit.');
    }

    public function test_program_rules_left_the_personal_settings_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()
            ->assertDontSee('settings-program', false)->assertDontSee('Referral turnaround period');
    }
}
