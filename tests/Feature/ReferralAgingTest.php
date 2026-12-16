<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ReferralAging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** COMPASS paper, Core module "Referral Aging": overdue referrals remind the people who must act, once a day. */
class ReferralAgingTest extends TestCase
{
    use RefreshDatabase;

    private Adviser $adviser;

    private Helper $helper;

    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['role' => 'adviser']);
        $this->adviser = Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $user->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $this->helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $this->adviser->id, 'first_name' => 'Hal', 'last_name' => 'Helper', 'email' => $hu->email]);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'Seeker'.$su->id]);
        $this->session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $this->helper->id, 'session_type' => 'chat',
            'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()->subDays(6)]);
    }

    private function referral(string $status, array $extra = []): Referral
    {
        return Referral::create($extra + ['session_id' => $this->session->id, 'helper_id' => $this->helper->id,
            'adviser_id' => $this->adviser->id, 'referral_reason' => 'Needs professional support', 'status' => $status]);
    }

    private function reminders(int $userId, string $title): int
    {
        return Notification::where('user_account_id', $userId)->where('title', $title)->count();
    }

    public function test_status_changes_restart_the_waiting_clock(): void
    {
        $this->travelTo(now()->subDays(5));
        $referral = $this->referral(Referral::STATUS_PENDING_ADVISER);
        $this->travelBack();
        $this->assertTrue(app(ReferralAging::class)->isOverdue($referral->fresh()));

        $referral->update(['review_notes' => 'Still reading']);
        $this->assertTrue(app(ReferralAging::class)->isOverdue($referral->fresh()), 'Edits without a status change keep the clock.');

        $referral->update(['status' => Referral::STATUS_PENDING_PROFESSIONAL]);
        $this->assertFalse(app(ReferralAging::class)->isOverdue($referral->fresh()));
    }

    public function test_overdue_adviser_review_reminds_the_adviser_once_a_day_until_it_moves_on(): void
    {
        $this->travelTo(now()->subDays(4));
        $referral = $this->referral(Referral::STATUS_PENDING_ADVISER);
        $this->travelBack();
        $aging = app(ReferralAging::class);

        $this->assertSame('Overdue 1 day', $aging->label($referral->fresh()));
        $this->assertSame(1, $aging->run());
        $this->assertSame(1, $this->reminders($this->adviser->user_account_id, 'Referral review overdue'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'referral_overdue_reminder']);

        $this->assertSame(0, $aging->run(), 'No second reminder on the same day.');
        $this->travel(25)->hours();
        $this->assertSame(1, $aging->run());
        $this->assertSame(2, $this->reminders($this->adviser->user_account_id, 'Referral review overdue'));

        $referral->fresh()->update(['status' => Referral::STATUS_PENDING_CONSENT]);
        $this->travel(2)->days();
        $this->assertSame(0, $aging->run(), 'Consent stages wait on the Seeker, so nobody is reminded.');
    }

    public function test_referral_within_the_turnaround_period_is_not_reminded(): void
    {
        $this->travelTo(now()->subDays(2));
        $referral = $this->referral(Referral::STATUS_PENDING_ADVISER);
        $this->travelBack();
        $this->assertNull(app(ReferralAging::class)->label($referral->fresh()));
        $this->assertSame(0, app(ReferralAging::class)->run());
    }

    public function test_a_referral_handed_to_another_professional_restarts_the_clock(): void
    {
        $first = PsychologyProfessional::create(['user_account_id' => User::factory()->create(['role' => 'professional'])->id, 'first_name' => 'Pia', 'last_name' => 'One', 'email' => 'one@gmail.com', 'is_available' => true]);
        $second = PsychologyProfessional::create(['user_account_id' => User::factory()->create(['role' => 'professional'])->id, 'first_name' => 'Pat', 'last_name' => 'Two', 'email' => 'two@gmail.com', 'is_available' => true]);
        $this->travelTo(now()->subDays(5));
        $referral = $this->referral(Referral::STATUS_PENDING_PROFESSIONAL, ['professional_id' => $first->id]);
        $this->travelBack();
        $this->assertTrue(app(ReferralAging::class)->isOverdue($referral->fresh()));

        $referral->update(['professional_id' => $second->id]);

        $this->assertFalse(app(ReferralAging::class)->isOverdue($referral->fresh()), 'The new Professional is not told it is overdue on day one.');
        $this->assertSame(0, app(ReferralAging::class)->run());
    }

    public function test_waiting_on_the_professional_reminds_the_professional_and_the_adviser(): void
    {
        $proUser = User::factory()->create(['role' => 'professional']);
        $pro = PsychologyProfessional::create(['user_account_id' => $proUser->id, 'first_name' => 'Pia', 'last_name' => 'Pro', 'email' => $proUser->email, 'is_available' => true]);
        $this->travelTo(now()->subDays(3)->subMinute());
        $this->referral(Referral::STATUS_PENDING_PROFESSIONAL, ['professional_id' => $pro->id]);
        $this->travelBack();

        $this->assertSame(1, app(ReferralAging::class)->run());
        $this->assertSame(1, $this->reminders($proUser->id, 'Referral response overdue'));
        $this->assertSame(1, $this->reminders($this->adviser->user_account_id, 'Referral waiting on the Professional'));
    }

    public function test_unassigned_referral_reminds_moderators_and_admins(): void
    {
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->travelTo(now()->subDays(5));
        $this->referral(Referral::STATUS_PENDING_ADVISER_ASSIGNMENT, ['adviser_id' => null]);
        $this->travelBack();

        app(ReferralAging::class)->run();
        $this->assertSame(1, $this->reminders($moderator->id, 'Referral still needs an Adviser'));
        $this->assertSame(1, $this->reminders($admin->id, 'Referral still needs an Adviser'));
    }

    /** Every program rule at its default, with the given changes (System configuration saves them together). */
    private function rules(array $changes): array
    {
        return $changes + collect(\App\Support\ProgramRules::definitions())->map(fn ($rule) => $rule['default'])->all();
    }

    public function test_admin_can_change_the_turnaround_period(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.configuration'))->assertOk()
            ->assertSee('Referral turnaround period')->assertSee('name="referral_turnaround_days"', false);

        $this->patch(route('admin.configuration.update'), $this->rules(['referral_turnaround_days' => 0]))->assertSessionHasErrors('referral_turnaround_days');
        $this->patch(route('admin.configuration.update'), $this->rules(['referral_turnaround_days' => 31]))->assertSessionHasErrors('referral_turnaround_days');
        $this->patch(route('admin.configuration.update'), $this->rules(['referral_turnaround_days' => 7]))->assertRedirect()->assertSessionHas('configuration_status');
        $this->assertSame(7, app(ReferralAging::class)->turnaroundDays());
        $this->assertSame('7', SystemSetting::get(ReferralAging::SETTING));
        $this->assertDatabaseHas('audit_logs', ['action' => 'program_setting_changed']);

        $this->travelTo(now()->subDays(5));
        $referral = $this->referral(Referral::STATUS_PENDING_ADVISER);
        $this->travelBack();
        $this->assertFalse(app(ReferralAging::class)->isOverdue($referral->fresh()), 'Five days is within a seven-day turnaround.');

        foreach (['adviser', 'moderator', 'helper'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->patch(route('admin.configuration.update'), $this->rules(['referral_turnaround_days' => 1]))->assertForbidden();
        }
    }

    public function test_overdue_badge_shows_in_the_adviser_and_professional_lists(): void
    {
        $proUser = User::factory()->create(['role' => 'professional']);
        $pro = PsychologyProfessional::create(['user_account_id' => $proUser->id, 'first_name' => 'Pia', 'last_name' => 'Pro', 'email' => $proUser->email, 'is_available' => true]);
        $this->travelTo(now()->subDays(5));
        $this->referral(Referral::STATUS_PENDING_ADVISER);
        $this->referral(Referral::STATUS_PENDING_PROFESSIONAL, ['professional_id' => $pro->id, 'approved_at' => now(), 'help_seeker_consent' => true]);
        $this->travelBack();

        $this->actingAs($this->adviser->user)->get(route('adviser.referrals'))->assertOk()->assertSee('Overdue 2 days');
        $this->actingAs($proUser)->get(route('professional.referrals'))->assertOk()->assertSee('Overdue 2 days');
    }
}
