<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use App\Services\SensitiveGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA, December 6, 2026: session data should not be screenshotted. Discouraged and logged, never "blocked". */
class SensitiveGuardTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeekerWorkflowFixtures;

    private function helperUser(): User
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-16 19:00', 'Asia/Manila')->utc());
        $this->seed(\Database\Seeders\HelperModuleSeeder::class);
        $user = User::where('role', 'helper')->firstOrFail();
        $this->verifiedHelperFixture($user->helper);

        return $user;
    }

    private function post_(User $user, string $action, string $context)
    {
        return $this->actingAs($user)->postJson(route('sensitive-guard.event'), ['action' => $action, 'context' => $context]);
    }

    public function test_helper_notes_page_is_guarded_with_a_watermark_and_logging(): void
    {
        $user = $this->helperUser();
        $session = Session::where('helper_id', $user->helper->id)->firstOrFail();
        $html = $this->actingAs($user)->get(route('helper.session.notes', $session->id))->assertOk()->getContent();

        $this->assertStringContainsString('data-sensitive-guard', $html);
        $this->assertStringContainsString('js/sensitive-guard.js', $html);
        $this->assertStringContainsString('data-log-url="'.route('sensitive-guard.event').'"', $html);
        $this->assertMatchesRegularExpression('/data-watermark="'.preg_quote(e($user->name), '/').' · Helper · /', $html);
    }

    public function test_seeker_chat_only_blurs_and_blocks_copying(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        $html = (string) $this->actingAs($seeker)->blade(
            "@include('partials.sensitive-guard', ['page' => 'Support chat', 'log' => false, 'watermark' => false])"
        );

        $this->assertStringContainsString('data-sensitive-guard', $html);
        $this->assertStringNotContainsString('data-log-url', $html);
        $this->assertStringNotContainsString('data-watermark', $html);
        $this->assertStringContainsString('For your privacy', $html);

        $chat = file_get_contents(resource_path('views/session/chat.blade.php'));
        $this->assertStringContainsString("'log' => auth()->user()?->role !== 'seeker', 'watermark' => auth()->user()?->role !== 'seeker'", $chat);
    }

    public function test_every_sensitive_page_turns_the_guard_on(): void
    {
        foreach ([
            'helper/chat/show', 'helper/pre-session-assessment', 'helper/notes', 'helper/cases-show', 'helper/referral-status',
            'adviser/transcript-content', 'adviser/live-session', 'adviser/screening-conversation', 'adviser/evaluate',
            'adviser/referral-detail', 'adviser/session', 'adviser/emergency-detail', 'moderator/sessions',
            'professional/referral-detail', 'professional/case-detail', 'session/chat', 'session/voice',
        ] as $view) {
            $this->assertStringContainsString("@include('partials.sensitive-guard'", file_get_contents(resource_path("views/{$view}.blade.php")), $view);
        }
    }

    public function test_screenshot_key_is_logged_once_per_half_minute_and_the_adviser_is_told(): void
    {
        $user = $this->helperUser();
        $session = Session::where('helper_id', $user->helper->id)->firstOrFail();
        $adviserUserId = $user->helper->adviser->user_account_id;
        $context = SensitiveGuard::context($user, 'Session notes', $session);

        $this->post_($user, 'screenshot_key', $context)->assertOk()->assertJson(['recorded' => true]);
        $this->post_($user, 'screenshot_key', $context)->assertOk()->assertJson(['recorded' => false]);

        $log = AuditLog::where('module', 'screen_capture')->sole();
        $this->assertSame('SCREENSHOT_KEY_PRESSED', $log->action);
        $this->assertSame($user->id, (int) $log->user_account_id);
        $this->assertSame($session->getTable(), $log->target_type);
        $this->assertSame($session->id, (int) $log->target_id);
        $this->assertSame('Pressed a screenshot key on Session notes', $log->description);

        $notice = Notification::where('user_account_id', $adviserUserId)->where('title', 'Screenshot attempt on a session page')->sole();
        $this->assertStringContainsString('/adviser/helper/'.$user->helper->id, $notice->link);

        $this->travel(31)->seconds();
        $this->post_($user, 'screenshot_key', $context)->assertJson(['recorded' => true]);
        $this->assertSame(2, AuditLog::where('module', 'screen_capture')->count());
    }

    public function test_print_tells_the_adviser_but_copy_is_only_logged(): void
    {
        $user = $this->helperUser();
        $adviserUserId = $user->helper->adviser->user_account_id;
        $context = SensitiveGuard::context($user, 'Helper chat');

        $this->post_($user, 'copy', $context)->assertJson(['recorded' => true]);
        $this->assertSame(0, Notification::where('user_account_id', $adviserUserId)->where('title', 'like', '%attempt on a session page')->count());

        $this->post_($user, 'print', $context)->assertJson(['recorded' => true]);
        $this->assertSame(1, Notification::where('user_account_id', $adviserUserId)->where('title', 'Print attempt on a session page')->count());
        $this->assertEqualsCanonicalizing(['COPY_ATTEMPTED', 'PRINT_ATTEMPTED'], AuditLog::where('module', 'screen_capture')->pluck('action')->all());
    }

    public function test_someone_elses_or_a_forged_page_record_is_refused(): void
    {
        $owner = User::factory()->create(['role' => 'adviser']);
        $other = User::factory()->create(['role' => 'adviser']);

        $this->post_($other, 'screenshot_key', SensitiveGuard::context($owner, 'Referral details'))->assertForbidden();
        $this->post_($other, 'screenshot_key', 'not-a-sealed-context')->assertForbidden();
        $this->post_($other, 'delete_everything', SensitiveGuard::context($other, 'Referral details'))->assertUnprocessable();
        $this->assertSame(0, AuditLog::where('module', 'screen_capture')->count());

        auth()->logout();
        $this->postJson(route('sensitive-guard.event'), ['action' => 'print', 'context' => 'x'])->assertUnauthorized();
    }

    public function test_admin_audit_logs_can_filter_screenshot_or_copy_attempts(): void
    {
        $adviser = User::factory()->create(['role' => 'adviser', 'name' => 'Ada Adviser']);
        app(SensitiveGuard::class)->record($adviser, 'print', ['p' => 'Referral details', 't' => null, 'i' => null]);
        app(\App\Services\AuditLogger::class)->record($adviser, 'PASSWORD_CHANGED', 'authentication', 'Password changed');

        $admin = User::factory()->create(['role' => 'admin']);

        $html = $this->actingAs($admin)->get(route('admin.audit-logs', ['category' => 'screen_capture']))->assertOk()->getContent();
        $this->assertStringContainsString('Screenshot or copy attempt', $html);
        $this->assertStringContainsString('Tried to print Referral details', $html);
        $this->assertStringNotContainsString('Password changed', $html);
    }
}
