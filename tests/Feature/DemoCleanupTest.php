<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\DefenseDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** compass:demo-cleanup: preview by default; --apply removes the defense batch and closes demo accounts. */
class DemoCleanupTest extends TestCase
{
    use RefreshDatabase;

    private function setUpData(): array
    {
        $real = User::factory()->create(['role' => 'admin', 'email' => 'director@university.edu.ph', 'password' => Hash::make('RealPass!2026')]);
        $realStaff = User::factory()->create(['role' => 'adviser', 'email' => 'ana@compass.edu.ph']);
        $demoAdmin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com', 'password' => Hash::make('password')]);
        $demoHelper = User::factory()->create(['role' => 'helper', 'email' => 'Rina@Compass.Local']);
        $demoAdviser = User::factory()->create(['role' => 'adviser', 'email' => 'adviser@compass.edu.ph']);
        $qa = User::factory()->create(['role' => 'admin', 'email' => 'qa.plan.admin@example.test']);

        // A fake defense batch: two notifications stand in for the batch tables.
        $ids = [];
        foreach (['First', 'Second'] as $title) {
            $ids[] = DB::table('notifications')->insertGetId(['user_account_id' => $real->id, 'title' => '[DEMO] '.$title, 'message' => 'demo', 'notification_type' => 'system', 'status' => 'unread', 'created_at' => now(), 'updated_at' => now()]);
        }
        $keep = DB::table('notifications')->insertGetId(['user_account_id' => $real->id, 'title' => 'Real notice', 'message' => 'real', 'notification_type' => 'system', 'status' => 'unread', 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::create(['action' => DefenseDemoData::ACTION, 'module' => 'demo_data', 'description' => DefenseDemoData::BATCH, 'outcome' => 'success',
            'metadata' => ['batch' => DefenseDemoData::BATCH, 'counts' => ['notifications' => 2], 'record_ids' => ['notifications' => $ids]]]);

        return compact('real', 'realStaff', 'demoAdmin', 'demoHelper', 'demoAdviser', 'qa', 'ids', 'keep');
    }

    public function test_preview_lists_changes_and_writes_nothing(): void
    {
        $d = $this->setUpData();
        $auditBefore = AuditLog::count();

        $this->artisan('compass:demo-cleanup')
            ->expectsOutputToContain('dry run')
            ->expectsOutputToContain('Demo/test accounts to deactivate (password replaced, signed out, records kept): 4')
            ->expectsOutputToContain('Run again with --apply')
            ->assertSuccessful();

        $this->assertSame(3, DB::table('notifications')->count());
        $this->assertTrue($d['demoAdmin']->fresh()->is_active);
        $this->assertSame($auditBefore, AuditLog::count());
    }

    public function test_apply_removes_the_batch_and_closes_only_demo_accounts(): void
    {
        $d = $this->setUpData();

        $this->artisan('compass:demo-cleanup', ['--apply' => true])
            ->expectsOutputToContain('Removed 2 demo records and deactivated 4 accounts')
            ->assertSuccessful();

        $this->assertSame([$d['keep']], DB::table('notifications')->pluck('id')->all());
        foreach (['demoAdmin', 'demoHelper', 'demoAdviser', 'qa'] as $key) {
            $user = $d[$key]->fresh();
            $this->assertFalse((bool) $user->is_active, $key);
            $this->assertFalse(Hash::check('password', $user->password), $key);
        }
        $this->assertTrue($d['real']->fresh()->is_active);
        $this->assertTrue(Hash::check('RealPass!2026', $d['real']->fresh()->password));
        $this->assertTrue($d['realStaff']->fresh()->is_active, 'Only listed @compass.edu.ph demo addresses are matched.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'demo_data_removed', 'description' => 'Demo cleanup: removed 2 defense demo records and deactivated 4 demo/test accounts.']);

        // Running again finds nothing left to do.
        $this->artisan('compass:demo-cleanup', ['--apply' => true])
            ->expectsOutputToContain('Removed 0 demo records and deactivated 0 accounts')->assertSuccessful();
    }

    public function test_refuses_when_only_demo_administrators_exist(): void
    {
        $d = $this->setUpData();
        $d['real']->update(['role' => 'adviser']);

        $this->artisan('compass:demo-cleanup', ['--apply' => true])
            ->expectsOutputToContain('Create your own Administrator account first')
            ->assertFailed();

        $this->assertTrue($d['demoAdmin']->fresh()->is_active);
        $this->assertSame(3, DB::table('notifications')->count());
    }
}
