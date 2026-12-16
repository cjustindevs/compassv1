<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StaffAgreementAcceptance;
use App\Models\User;
use App\Services\StaffAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff accept the confidentiality agreement once; nothing is asked until an Administrator sets its text. */
class StaffAgreementTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role = 'helper'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function setText(string $text): void
    {
        app(StaffAgreement::class)->save($text, null);
    }

    /** What the agreement page posts: the box ticked and the version that was shown. */
    private function agreed(?string $version = null): array
    {
        return ['agree' => '1', 'version' => $version ?? app(StaffAgreement::class)->version()];
    }

    public function test_the_page_carries_the_version_being_shown(): void
    {
        $this->setText('Staff confidentiality terms.');
        $this->actingAs($this->staff())->get(route('staff-agreement.show'))
            ->assertSee('name="version" value="'.app(StaffAgreement::class)->version().'"', false);
    }

    public function test_accepting_a_version_that_changed_while_reading_is_not_recorded(): void
    {
        $this->setText('First version.');
        $shown = app(StaffAgreement::class)->version();
        $this->setText('Second version with new terms.');

        $this->actingAs($this->staff())->post(route('staff-agreement.accept'), $this->agreed($shown))
            ->assertRedirect(route('staff-agreement.show'))
            ->assertSessionHas('info', 'The agreement changed while you were reading it. Read the new version and accept it to continue.');
        $this->assertSame(0, StaffAgreementAcceptance::count());
        $this->get('/dashboard')->assertRedirect(route('staff-agreement.show'));
    }

    public function test_a_double_submitted_acceptance_is_stored_once_without_an_error(): void
    {
        $this->setText('Staff confidentiality terms.');
        $helper = $this->staff();
        // Simulate the second click's request saving its row between this request's check and its insert.
        $raced = false;
        \Illuminate\Support\Facades\DB::connection()->beforeExecuting(function (string $sql) use (&$raced, $helper) {
            if ($raced || ! preg_match('/^insert\b.*staff_agreement_acceptances/i', $sql)) return;
            $raced = true;
            \Illuminate\Support\Facades\DB::table('staff_agreement_acceptances')->insert(['user_account_id' => $helper->id,
                'version' => app(StaffAgreement::class)->version(), 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->actingAs($helper)->post(route('staff-agreement.accept'), $this->agreed())->assertRedirect(route('helper.dashboard'));
        $this->assertTrue($raced, 'The second click was simulated.');
        $this->assertSame(1, StaffAgreementAcceptance::count());
        $this->assertSame(0, AuditLog::where('action', 'staff_agreement_accepted')->count(), 'The request that saved the row records the audit entry.');
    }

    public function test_nothing_is_asked_while_no_agreement_text_is_set(): void
    {
        $this->actingAs($this->staff())->get('/dashboard')->assertRedirect(route('helper.dashboard'));
        $this->get(route('staff-agreement.show'))->assertRedirect(route('dashboard'));
    }

    public function test_every_staff_role_is_asked_before_opening_pages(): void
    {
        $this->setText("Keep every Seeker's information private.");
        foreach (['helper', 'moderator', 'adviser', 'professional'] as $role) {
            $this->actingAs($this->staff($role))->get('/dashboard')->assertRedirect(route('staff-agreement.show'));
        }
        $this->get(route('staff-agreement.show'))->assertOk()
            ->assertSee('Confidentiality agreement')
            ->assertSee("Keep every Seeker's information private.", false)
            ->assertSee('I have read and agree to this agreement.');
    }

    public function test_seekers_and_administrators_are_never_asked(): void
    {
        $this->setText('Staff confidentiality terms.');
        $this->actingAs(User::factory()->create(['role' => 'seeker', 'is_active' => true]))->get('/dashboard')->assertRedirect(route('seeker.dashboard'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))->get('/dashboard')->assertRedirect(route('admin.dashboard'));
    }

    public function test_background_requests_continue_so_a_live_chat_is_never_cut_off(): void
    {
        $this->setText('Staff confidentiality terms.');
        $this->actingAs($this->staff())->getJson('/dashboard')->assertRedirect(route('helper.dashboard'));
        $this->post(route('logout'))->assertRedirect();
    }

    public function test_staff_accept_once_and_the_acceptance_is_recorded(): void
    {
        $this->setText('Staff confidentiality terms.');
        $helper = $this->staff();

        $this->actingAs($helper)->post(route('staff-agreement.accept'), [])->assertSessionHasErrors('agree');
        $this->assertSame(0, StaffAgreementAcceptance::count());

        $this->post(route('staff-agreement.accept'), $this->agreed())->assertRedirect(route('helper.dashboard'));
        $this->get('/dashboard')->assertRedirect(route('helper.dashboard'));
        $this->post(route('staff-agreement.accept'), $this->agreed())->assertRedirect(route('helper.dashboard'));

        $acceptance = StaffAgreementAcceptance::sole();
        $this->assertSame($helper->id, $acceptance->user_account_id);
        $this->assertSame(app(StaffAgreement::class)->version(), $acceptance->version);
        $this->assertSame(1, AuditLog::where('action', 'staff_agreement_accepted')->where('user_account_id', $helper->id)->count());
    }

    public function test_changed_text_is_accepted_again_and_clearing_it_stops_asking(): void
    {
        $this->setText('First version.');
        $helper = $this->staff();
        $this->actingAs($helper)->post(route('staff-agreement.accept'), $this->agreed());

        $this->setText('Second version.');
        $this->get('/dashboard')->assertRedirect(route('staff-agreement.show'));

        $this->setText('');
        $this->get('/dashboard')->assertRedirect(route('helper.dashboard'));
    }

    public function test_the_administrator_sets_the_text_on_system_configuration(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.configuration'))->assertOk()
            ->assertSee('Staff confidentiality agreement')
            ->assertSee('Not in use. Staff are not asked to accept anything until you add the text.');

        $this->patch(route('admin.configuration.agreement'), ['agreement_text' => "Keep Seeker information private.\nReport any breach."])
            ->assertRedirect(route('admin.configuration'))
            ->assertSessionHas('configuration_status', 'Saved the staff confidentiality agreement. Staff accept it the next time they open a page.');
        $this->assertSame("Keep Seeker information private.\nReport any breach.", app(StaffAgreement::class)->text());
        $this->assertSame(1, AuditLog::where('action', 'staff_agreement_changed')->count());

        $this->get(route('admin.configuration'))->assertSee('In use. 0 of 0 staff accounts have accepted this version.');
    }

    public function test_only_administrators_can_change_the_text(): void
    {
        $this->actingAs($this->staff('adviser'))->patch(route('admin.configuration.agreement'), ['agreement_text' => 'x'])->assertForbidden();
        $this->assertNull(app(StaffAgreement::class)->text());
    }
}
