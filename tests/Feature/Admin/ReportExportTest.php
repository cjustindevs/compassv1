<?php

namespace Tests\Feature\Admin;

use App\Models\HelpSeeker;
use App\Models\Session;
use App\Models\User;
use App\Services\AdminReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Administrator report catalog: CSV export and print views with summary data only. */
class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private int $seekers = 0;

    private function seekerSession(array $data = []): Session
    {
        $n = $this->seekers++ ? $this->seekers : '';
        $user = User::factory()->create(['role' => 'seeker', 'email' => "private.seeker{$n}@gmail.com", 'name' => "PrivateAlias9{$n}"]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => "PrivateAlias9{$n}"]);

        return Session::create($data + ['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => 'completed',
            'risk_level' => 'low', 'duration' => 40, 'created_date' => now()]);
    }

    public function test_every_catalog_report_exports_and_prints_for_an_administrator(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        foreach (AdminReportBuilder::REPORTS as $report) {
            $csv = $this->get(route('admin.reports.export', $report))->assertOk()
                ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
            $data = app(AdminReportBuilder::class)->build($report);
            $this->assertStringContainsString($data['title'], $csv, $report);
            $this->assertStringContainsString(implode(',', array_map(fn ($c) => str_contains($c, ' ') || str_contains($c, '(') ? '"'.$c.'"' : $c, [$data['columns'][0]])), $csv, $report);
            $this->get(route('admin.reports.print', $report))->assertOk()->assertSee($data['title'])->assertSee($data['columns'][1])->assertSee('Confidential');
        }
        $this->assertSame(6, \App\Models\AuditLog::where('action', 'report_exported')->count());
        $this->assertSame(6, \App\Models\AuditLog::where('action', 'report_printed')->count());
    }

    public function test_monthly_session_numbers_are_counted_and_no_personal_details_are_included(): void
    {
        $this->seekerSession();
        $this->seekerSession(['session_type' => 'voice', 'session_status' => 'cancelled', 'duration' => null]);
        $admin = User::factory()->create(['role' => 'admin']);
        $data = app(AdminReportBuilder::class)->build('monthly-session');
        $thisMonth = collect($data['rows'])->last();
        $this->assertSame(now('Asia/Manila')->format('M Y'), $thisMonth[0]);
        $this->assertSame([2, 1, 1, 1, 1], array_slice($thisMonth, 1, 5));
        $this->assertSame('40', $thisMonth[6]);

        $csv = $this->actingAs($admin)->get(route('admin.reports.export', 'monthly-session'))->streamedContent();
        $users = $this->get(route('admin.reports.export', 'users-activity'))->streamedContent();
        foreach ([$csv, $users] as $file) {
            $this->assertStringNotContainsString('private.seeker@gmail.com', $file);
            $this->assertStringNotContainsString('PrivateAlias9', $file);
        }
        $this->assertStringContainsString('"Help Seeker",2,2,0,0,2', $users);
    }

    public function test_spreadsheet_formulas_are_not_exported_as_formulas(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        \Illuminate\Support\Facades\DB::table('incident_reports')->insert(['user_account_id' => $admin->id, 'incident_category' => '=HYPERLINK("x")',
            'description' => 'private narrative', 'risk_level' => 'high', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $csv = $this->actingAs($admin)->get(route('admin.reports.export', 'emergency-incident-log'))->streamedContent();
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('private narrative', $csv);
    }

    public function test_only_administrators_can_export_and_unknown_reports_are_not_found(): void
    {
        foreach (['seeker', 'helper', 'moderator', 'adviser', 'professional'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('admin.reports.export', 'monthly-session'))->assertRoleBlocked();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.reports.export', 'all-the-data'))->assertNotFound();
        $this->get(route('admin.reports.print', 'all-the-data'))->assertNotFound();
    }
}
