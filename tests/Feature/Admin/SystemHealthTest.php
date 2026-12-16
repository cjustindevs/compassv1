<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\SystemHealthMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_the_shared_login(): void
    {
        $this->get(route('admin.system-health'))
            ->assertRedirect(route('login'));
    }

    public function test_non_administrator_cannot_access_system_health(): void
    {
        $helper = User::factory()->create(['role' => 'helper']);

        $this->actingAs($helper)
            ->get(route('admin.system-health'))
            ->assertRoleBlocked();
    }

    public function test_administrator_sees_live_checks_instead_of_preview_numbers(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($administrator)->get(route('admin.system-health'))
            ->assertOk()
            ->assertSee('System Health')
            ->assertSee('Live checks of COMPASS services, run when this page opens.')
            ->assertSee('Web application')
            ->assertSee('Database')
            ->assertSee('Identity Vault database')
            ->assertSee('Connected')
            ->assertSee('Background tasks')
            ->assertSee('Not running')
            ->assertSee('Email delivery')
            ->assertSee('Voice calls')
            ->assertSee('Cache and sessions')
            ->assertSee('Security and configuration')
            ->assertSee('Debug mode')
            ->assertSee('Administrator two-factor')
            ->assertSee('Recent errors &amp; warnings', false)
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Preview metrics')
            ->assertDontSee('CPU Usage (24h)')
            ->assertDontSee('99.98%')
            ->assertDontSee('184 GB')
            ->assertDontSee('Restart server');
    }

    public function test_background_task_heartbeat_and_recent_problems_are_shown(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        \Illuminate\Support\Facades\Cache::forever(SystemHealthMonitor::SCHEDULER_KEY, now()->timestamp);
        \App\Models\StaffMail::create(['user_id' => $administrator->id, 'event_key' => 'health-test', 'payload' => ['email' => 'x@gmail.com'],
            'available_at' => now(), 'attempts' => 5, 'failure_code' => 'provider_rejected']);
        \App\Models\AuditLog::create(['user_account_id' => $administrator->id, 'action' => 'admin_signin_alert', 'module' => 'authentication',
            'description' => '5 failed Administrator sign-ins in 15 minutes (wrong passwords).']);

        $this->actingAs($administrator)->get(route('admin.system-health'))->assertOk()
            ->assertSee('Ran less than a minute ago')
            ->assertSee('1 failed (24h)')
            ->assertSee('An email could not be delivered (provider rejected).')
            ->assertSee('5 failed Administrator sign-ins in 15 minutes')
            ->assertDontSee('Background tasks are not running');
    }

    public function test_email_is_healthy_again_once_a_later_email_is_delivered(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        \Illuminate\Support\Facades\Cache::forever(SystemHealthMonitor::SCHEDULER_KEY, now()->timestamp);
        $failed = \App\Models\StaffMail::create(['user_id' => $administrator->id, 'event_key' => 'before-setup', 'payload' => ['email' => 'x@gmail.com'],
            'available_at' => now(), 'attempts' => 5, 'failure_code' => 'non_delivering_mailer']);
        $failed->forceFill(['updated_at' => now()->subHours(3)])->saveQuietly();

        $mail = fn () => collect((new SystemHealthMonitor)->snapshot()['services'])->firstWhere('id', 'mail');
        $this->assertSame('warning', $mail()['status'], 'No email has gone out since the failure.');

        \App\Models\StaffMail::create(['user_id' => $administrator->id, 'event_key' => 'after-setup', 'payload' => ['email' => 'x@gmail.com'],
            'available_at' => now(), 'attempts' => 1, 'sent_at' => now()->subHour()]);
        $this->assertSame('healthy', $mail()['status']);
        $this->assertStringStartsWith('1 sent · 1 failed (24h) · delivering again since', $mail()['metric']);
    }

    public function test_waiting_email_points_at_the_stopped_background_tasks(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        \App\Models\StaffMail::create(['user_id' => $administrator->id, 'event_key' => 'waiting', 'payload' => ['email' => 'x@gmail.com'],
            'available_at' => now()->subHour(), 'attempts' => 0]);

        $mail = collect((new SystemHealthMonitor)->snapshot()['services'])->firstWhere('id', 'mail');
        $this->assertSame('warning', $mail['status']);
        $this->assertStringContainsString('1 waiting over 15 min because background tasks are not running', $mail['metric']);
    }

    public function test_dashboard_status_card_names_the_services_that_need_attention(): void
    {
        $snapshot = (new SystemHealthMonitor)->snapshot();
        foreach ($snapshot['services'] as $i => $service) {
            $snapshot['services'][$i]['status'] = $service['id'] === 'db-identity_vault' ? 'warning' : 'healthy';
        }
        $this->app->instance(SystemHealthMonitor::class, new class($snapshot) extends SystemHealthMonitor
        {
            public function __construct(private readonly array $snapshot) {}

            public function snapshot(): array
            {
                return $this->snapshot;
            }
        });

        $technical = app(\App\Services\TechnicalDashboardSummary::class)->data(\App\Services\AnalyticsPeriod::fromRequest(request()));
        $card = collect(app(\App\Services\DashboardIndicators::class)->admin(\App\Services\AnalyticsPeriod::fromRequest(request()), $technical))
            ->firstWhere('label', 'System status');

        $this->assertSame('Degraded', $card['value']);
        $this->assertSame('Needs attention: Identity Vault database', $card['detail']);
    }

    public function test_overall_status_is_calculated_from_provider_service_states(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $snapshot = (new SystemHealthMonitor)->snapshot();
        $snapshot['services'][0]['status'] = 'critical';

        $this->app->instance(SystemHealthMonitor::class, new class($snapshot) extends SystemHealthMonitor
        {
            /**
             * @param  array<string, mixed>  $snapshot
             */
            public function __construct(private readonly array $snapshot) {}

            public function snapshot(): array
            {
                return $this->snapshot;
            }
        });

        $this->actingAs($administrator)
            ->get(route('admin.system-health'))
            ->assertOk()
            ->assertSee('Overall status: Critical')
            ->assertSee('health-service-critical', false);
    }

    public function test_monitoring_failure_renders_a_contained_error_without_sensitive_details(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->app->instance(SystemHealthMonitor::class, new class extends SystemHealthMonitor
        {
            public function snapshot(): array
            {
                throw new RuntimeException('monitor-token-and-private-host');
            }
        });

        $this->actingAs($administrator)
            ->get(route('admin.system-health'))
            ->assertOk()
            ->assertSee('Unable to retrieve system health')
            ->assertSee('Some monitoring information may be unavailable. Please try again.')
            ->assertDontSee('monitor-token-and-private-host');
    }

    public function test_health_page_is_a_simple_status_list_with_details_collapsed(): void
    {
        // QA Nov 24 (Admin): make the system health interface more simple.
        $html = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.system-health'))->assertOk()->getContent();
        $this->assertStringContainsString('<section class="health-service-list"', $html);
        $this->assertStringContainsString('class="health-service-row health-service-', $html);
        $this->assertStringContainsString('<details class="health-details"', $html, 'Configuration checks and server details are one click away.');
        $this->assertLessThan(strpos($html, '<details class="health-details"'), strpos($html, 'id="health-incidents"'), 'Recent errors stay visible above the details.');
        $this->assertStringNotContainsString('Voice recordings', $html, 'Calls are never recorded, so preview data must not suggest recordings.');
    }

    public function test_configuration_checks_say_where_helper_certificates_are_stored(): void
    {
        $check = fn () => collect((new SystemHealthMonitor)->snapshot()['checks'])->firstWhere('label', 'Helper certificates');

        config(['filesystems.helper_documents_disk' => null, 'filesystems.disks.s3.bucket' => 'compass-private', 'filesystems.disks.s3.key' => 'test-key']);
        $this->assertTrue($check()['ok']);
        $this->assertSame('Stored in the private Cloudflare R2 bucket', $check()['detail']);

        // In production, the server's own disk is wiped on every deploy, so that is a warning.
        config(['filesystems.helper_documents_disk' => 'local']);
        $this->app['env'] = 'production';
        $this->assertFalse($check()['ok']);
        $this->assertSame('warning', $check()['status']);
        $this->assertSame("Stored on the server's own disk, which is wiped on every deploy. Fill in the AWS_* settings for the R2 bucket.", $check()['detail']);
    }
}
