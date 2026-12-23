<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\HelperReadinessService;
use App\Services\ReferralAppointmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeekerWorkflowFixtures;
use Tests\TestCase;

/**
 * Regression coverage for the Helper -> Adviser referral delivery defect and the
 * downstream workflow that depended on it.
 *
 * A helper can only notice the need for professional support while documenting
 * a session, so recommendations must survive every concluded session state, not
 * just a live one, and must never be discarded for lack of an assigned Adviser.
 */
class ReferralDeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase, SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.enforce_duty_hours' => false]);
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode(str_repeat('v', 32))]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
        $this->travelTo(Carbon::parse('2026-09-26 09:00', 'Asia/Manila')->utc());
    }

    protected function tearDown(): void
    {
        DB::purge('identity_vault');
        parent::tearDown();
    }

    private function readyHelper(): array
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create([
            'user_account_id' => $user->id,
            'first_name' => 'Test',
            'last_name' => 'Helper',
            'email' => $user->email,
            'status' => 'available',
            'availability' => 'available',
            'competency_level' => 3,
            'competency_risk_level' => 3,
        ]);
        $this->verifiedHelperFixture($helper);
        HelperSchedule::create([
            'helper_id' => $helper->id,
            'date' => now('Asia/Manila')->toDateString(),
            'shift_start' => '18:00',
            'shift_end' => '23:00',
            'created_by' => $user->id,
            'is_active' => true,
        ]);
        $this->actingAs($user);
        app(HelperReadinessService::class)->submit($user, [
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
            'availability_status' => 'available',
            'exercise_completed' => 'completed',
            'skills_confirmed' => HelperReadinessService::SKILLS,
        ]);

        return [$user, $helper->fresh()];
    }

    private function seekerUser(): User
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create([
            'user_account_id' => $user->id,
            'generated_alias' => 'Seeker'.$user->id,
            'pseudo_id' => 'PS-TEST-'.$user->id,
            'age' => 20,
            'gender' => 'male',
        ]);
        $this->consentFixture($user);

        return $user;
    }

    private function makeSession(Helper $helper, User $seekerUser, string $status = Session::STATUS_ACTIVE, ?string $riskLevel = 'low'): Session
    {
        $session = Session::create([
            'seeker_id' => $seekerUser->helpSeeker->id,
            'helper_id' => $helper->id,
            'risk_level' => $riskLevel,
            'session_status' => $status,
            'start_time' => now()->subHour(),
            'helper_accepted_at' => now()->subHour(),
            'submitted_at' => now(),
            'created_date' => now(),
        ]);
        $this->conversationFixture($session);
        return $session;
    }

    private function adviserUser(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge(['role' => 'adviser', 'is_active' => true], $overrides));
        Adviser::create([
            'user_account_id' => $user->id,
            'first_name' => 'Adviser',
            'last_name' => 'Reviewer',
            'email' => $user->email,
        ]);

        return $user;
    }

    private function professional(): PsychologyProfessional
    {
        return PsychologyProfessional::create([
            'user_account_id' => User::factory()->create(['role' => 'professional', 'is_active' => true])->id,
            'first_name' => 'Professional',
            'last_name' => 'One',
            'email' => 'pro@example.com',
            'is_available' => true,
        ]);
    }

    public function test_helper_can_recommend_from_an_evaluated_session(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $adviser = $helper->adviser;
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'The seeker would benefit from professional anxiety support.',
        ])->assertSessionHasNoErrors();

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->assertSame(Referral::STATUS_PENDING_ADVISER, $referral->status);
        $this->assertSame($adviser->id, $referral->adviser_id);
        $this->assertSame($helper->id, $referral->helper_id);

        // The assigned Adviser must actually receive it.
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $adviser->user_account_id,
            'notification_type' => 'referral',
            'title' => 'New referral request',
        ]);
        $this->actingAs($adviser->user)
            ->get(route('adviser.referrals'))
            ->assertOk()
            ->assertSee('professional anxiety support');
    }

    public function test_helper_can_recommend_from_a_completed_session(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_COMPLETED);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'Follow-up with a professional was recommended.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(Referral::STATUS_PENDING_ADVISER, Referral::where('session_id', $session->id)->firstOrFail()->status);
    }

    public function test_helper_cannot_recommend_from_a_cancelled_session(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_CANCELLED);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'This should never be accepted.',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_recommendation_never_stores_a_null_priority(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();

        // A session can legitimately carry no assessed risk level, and
        // referrals.priority_level is NOT NULL.
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED, null);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'No risk level was recorded for this session.',
        ])->assertSessionHasNoErrors();

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->assertNotNull($referral->priority_level);
        $this->assertSame(Referral::PRIORITY_LOW, $referral->priority_level);
    }

    public function test_repeat_recommendation_updates_the_row_and_renotifies(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $adviser = $helper->adviser;
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);

        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => 'First attempt.']);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();

        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => 'Revised with more detail.']);

        // The submission must not be silently discarded as a duplicate.
        $this->assertSame(1, Referral::where('session_id', $session->id)->count());
        $this->assertSame('Revised with more detail.', $referral->fresh()->referral_reason);
        $this->assertSame(Referral::STATUS_PENDING_ADVISER, $referral->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $adviser->user_account_id,
            'title' => 'New referral request',
        ]);
    }

    public function test_recommendation_cannot_roll_back_a_referral_that_progressed(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $this->professional();

        [$referral] = $this->referralAwaitingProfessional($helper, $seekerUser, 'Original recommendation.');
        $this->assertSame(Referral::STATUS_PENDING_PROFESSIONAL, $referral->status);
        $this->storeIdentity($seekerUser, $referral);

        $professional = $referral->fresh()->professional;
        $this->actingAs(User::find($professional->user_account_id))
            ->post(route('professional.referral.accept', $referral->id), ['starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'video', 'meeting_details' => 'Secure link provided by professional.'])
            ->assertRedirect();
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);

        // A repeat recommendation must not drag an accepted case back to review.
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $referral->session_id), [
            'summary' => 'Late duplicate submission.',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);
        $this->assertSame(1, Referral::where('session_id', $referral->session_id)->count());
    }

    public function test_another_sessions_open_referral_does_not_block_a_new_recommendation(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $first = $this->makeSession($helper, $seekerUser, Session::STATUS_EVALUATED);

        $this->post(route('helper.session.referral.consent', $first->id), ['summary' => 'First referral.']);

        $firstReferral = Referral::where('session_id', $first->id)->firstOrFail();
        $second = $this->makeSession($helper, $seekerUser, Session::STATUS_ACTIVE);

        $this->post(route('helper.session.referral.consent', $second->id), ['summary' => 'Second referral.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, Referral::count());
        $this->assertSame('First referral.', $firstReferral->fresh()->referral_reason);
        $this->assertSame(Referral::STATUS_PENDING_ADVISER, $firstReferral->fresh()->status);
        $this->assertDatabaseHas('referrals', ['session_id'=>$second->id, 'referral_reason'=>'Second referral.', 'status'=>Referral::STATUS_PENDING_ADVISER, 'help_seeker_consent'=>false]);
    }

    public function test_identical_recommendation_retry_does_not_duplicate_notifications(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser());
        $url = route('helper.session.referral.consent', $session->id);
        $this->post($url, ['summary' => 'Professional support recommended.'])->assertSessionHasNoErrors();
        $count = Notification::count();
        $this->post($url, ['summary' => 'Professional support recommended.'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('referrals', 1);
        $this->assertSame($count, Notification::count());
    }

    public function test_missing_referral_migration_returns_a_form_error_without_partial_submission(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser());
        Schema::table('referrals', fn ($table) => $table->dropColumn('recommendation_form'));
        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => 'Professional support recommended.'])
            ->assertRedirect()->assertSessionHasErrors('summary');
        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_short_recommendation_form_has_one_notes_box_and_an_other_reason(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser());
        $payload = ['summary' => 'A Professional can support you more than peer listening can.', 'form_version' => \App\Services\ReferralForm::VERSION,
            'indicators' => ['Other'], 'adviser_notes' => 'Weeks of low mood; grounding done in session.', 'recommended_urgency' => 'priority'];

        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), $payload)
            ->assertSessionHasErrors('indicator_other');
        $this->post(route('helper.session.referral.consent', $session->id), $payload + ['referral_explained' => 'yes', 'indicator_other' => 'Sleep problems'])
            ->assertSessionHasErrors('referral_explained');
        $this->assertDatabaseCount('referrals', 0);

        $this->post(route('helper.session.referral.consent', $session->id), $payload + ['indicator_other' => 'Sleep problems'])->assertSessionHasNoErrors();
        $referral = $session->referrals()->firstOrFail();
        $this->assertSame('Weeks of low mood; grounding done in session.', $referral->recommendation_form['adviser_notes']);
        $this->assertArrayNotHasKey('receiving_office', $referral->recommendation_form, 'Empty optional fields are not stored.');
        $this->actingAs($helper->adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSee('Notes for the Adviser')->assertSee('Weeks of low mood; grounding done in session.')
            ->assertSee('Other reason')->assertSee('Sleep problems')->assertDontSee('Referral explained');
    }

    public function test_complete_recommendation_is_encrypted_and_visible_to_assigned_adviser(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser());
        $payload = ['summary' => 'Professional follow-up recommended.', 'form_version' => 'referral-v4',
            'indicators' => ['Help seeker requested professional assistance'], 'session_summary' => 'Private factual summary.',
            'observations' => 'Persistent distress reported. They spoke more openly as the session went on.', 'actions_taken' => 'Active listening and support.',
            'receiving_office' => 'DWCC Guidance Office', 'referral_explained' => 'yes', 'recommended_urgency' => 'priority'];
        $this->post(route('helper.session.referral.consent', $session->id), $payload)->assertSessionHasNoErrors();
        $referral = $session->referrals()->firstOrFail();
        $this->assertSame('Private factual summary.', $referral->recommendation_form['session_summary']);
        $this->assertStringNotContainsString('Private factual summary.', $referral->getRawOriginal('recommendation_form'));
        $this->actingAs($helper->adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()->assertSee('Private factual summary.');
        $this->post(route('adviser.referral.reject', $referral), ['rejection_reason' => 'Please clarify the observations.'])->assertSessionHasNoErrors();
        $this->assertSame('pending_adviser', $referral->fresh()->status);
        $this->assertNotNull($referral->fresh()->clarification_requested_at);
        $this->assertNull($referral->fresh()->approved_at);
    }

    public function test_unassigned_referral_is_preserved_and_resolvable_by_a_moderator(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $helper->update(['adviser_id' => null]);
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'Unassigned helper needs a supervisor.',
        ])->assertSessionHasNoErrors();

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->assertSame(Referral::STATUS_PENDING_ADVISER_ASSIGNMENT, $referral->status);
        $this->assertNull($referral->adviser_id);
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $moderator->id,
            'title' => 'Referral awaiting Adviser assignment',
        ]);

        $adviserUser = $this->adviserUser();
        $adviser = Adviser::where('user_account_id', $adviserUser->id)->firstOrFail();

        $this->actingAs($moderator)
            ->post(route('moderator.referrals.assign-adviser', $referral->id), ['adviser_id' => $adviser->id])
            ->assertRedirect();

        $referral->refresh();
        $this->assertSame($adviser->id, $referral->adviser_id);
        $this->assertSame(Referral::STATUS_PENDING_ADVISER, $referral->status);
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $adviserUser->id,
            'title' => 'New referral request',
        ]);

        // The referral is now actionable by the newly assigned Adviser.
        $this->actingAs($adviserUser)->get(route('adviser.referrals'))->assertOk()->assertSee('Unassigned helper');
    }

    public function test_an_administrator_can_open_and_action_the_unassigned_queue(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $helper->update(['adviser_id' => null]);
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'Unassigned helper needs a supervisor.',
        ])->assertSessionHasNoErrors();

        $referral = Referral::where('session_id', $session->id)->firstOrFail();

        // Administrators receive this queue notification, so the link must work.
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $admin->id,
            'title' => 'Referral awaiting Adviser assignment',
        ]);
        $this->actingAs($admin)->get(route('moderator.referrals.unassigned'))->assertOk();

        $adviserUser = $this->adviserUser();
        $adviser = Adviser::where('user_account_id', $adviserUser->id)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('moderator.referrals.assign-adviser', $referral->id), ['adviser_id' => $adviser->id])
            ->assertRedirect();

        $this->assertSame($adviser->id, $referral->fresh()->adviser_id);
    }

    public function test_unassigned_referrals_shell_only_shows_sidebar_chrome_for_roles_with_a_sidebar(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $html = $this->actingAs($admin)->get(route('moderator.referrals.unassigned'))->assertOk()->getContent();
        $this->assertStringNotContainsString('main-content', $html);
        $this->assertStringNotContainsString('hamburgerBtn', $html);

        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $html = $this->actingAs($moderator)->get(route('moderator.referrals.unassigned'))->assertOk()->getContent();
        $this->assertStringContainsString('main-content', $html);
        $this->assertStringContainsString('hamburgerBtn', $html);
    }

    public function test_unassigned_completion_row_uses_a_middot_separator(): void
    {
        $this->assertStringNotContainsString(
            'Referral #{{ $completionAssignment->id }} ?',
            file_get_contents(resource_path('views/moderator/unassigned-referrals.blade.php'))
        );
    }

    public function test_a_helper_cannot_assign_an_adviser_to_an_unassigned_referral(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $helper->update(['adviser_id' => null]);
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => 'Pending assignment.']);

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $adviser = Adviser::where('user_account_id', $this->adviserUser()->id)->firstOrFail();

        $this->post(route('moderator.referrals.assign-adviser', $referral->id), ['adviser_id' => $adviser->id])
            ->assertForbidden();

        $this->get(route('moderator.referrals.unassigned'))->assertRoleBlocked();
    }

    public function test_scheduling_notifies_the_seeker_the_helper_and_the_adviser(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $this->professional();

        [$referral] = $this->referralAwaitingProfessional($helper, $seekerUser, 'Needs scheduled support.');
        $this->storeIdentity($seekerUser, $referral);
        $referral->refresh();

        $professionalUser = User::find($referral->professional->user_account_id);
        $this->actingAs($professionalUser)->post(route('professional.referral.accept', $referral->id), ['starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'video', 'meeting_details' => 'Secure link provided by professional.']);

        $this->actingAs($professionalUser)->post(route('professional.referral.appointment', $referral->id), [
            'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(3)->addHour()->format('Y-m-d\TH:i'),
            'meeting_details' => 'Video call link to follow.',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $seekerUser->id,
            'title' => 'Referral appointment updated',
        ]);
        // The helper coordinates with the seeker and must learn the new time.
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $helper->user_account_id,
            'title' => 'Referral appointment updated',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $helper->adviser->user_account_id,
            'title' => 'Referral appointment updated',
        ]);
        $this->actingAs($seekerUser)->get(route('seeker.referrals'))
            ->assertOk()->assertSee($referral->professional->full_name)
            ->assertSee('Video call link to follow.')
            ->assertSee('Times are in Philippine Time (PHT).')
            ->assertSee('Your response')->assertSee('Set for you. Ask for another time if it does not work')->assertDontSee('Seeker response');
        $appointment = $referral->appointments()->latest('id')->firstOrFail();
        // Panel comment (Dec 15): there is no Confirm step; the Seeker can only ask for another time.
        $this->get(route('seeker.referral.support', $referral))->assertOk()->assertDontSee('Confirm appointment')->assertSee('Ask for another time');
        $this->post(route('seeker.appointment.respond', $appointment), ['decision' => 'confirmed'])->assertSessionHasErrors('decision');
        $this->assertNull($appointment->fresh()->seeker_response);
        $this->actingAs(User::factory()->create(['role' => 'seeker', 'is_active' => true]))
            ->post(route('seeker.appointment.respond', $appointment), ['decision' => 'reschedule_requested'])->assertForbidden();
        $this->actingAs($seekerUser);
        $appointment->update(['starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(90)]);
        app(ReferralAppointmentService::class)->sendReminders();
        app(ReferralAppointmentService::class)->sendReminders();
        $this->assertSame(1, Notification::where('title', 'Appointment reminder')->where('user_account_id', $seekerUser->id)->count());
        $this->post(route('seeker.appointment.respond', $appointment), ['decision' => 'reschedule_requested'])->assertRedirect();
        $this->assertSame('reschedule_requested', $appointment->fresh()->seeker_response);
        $this->assertSame('scheduled', $appointment->fresh()->status);

    }

    public function test_adviser_cannot_request_clarification_when_no_helper_can_respond(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => 'No helper attached.']);

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        // A pre-created screening row can exist without a helper; asking that
        // referral for clarification would block it forever.
        $referral->update(['helper_id' => null]);

        $this->actingAs($helper->adviser->user)
            ->post(route('adviser.referral.request-info', $referral->id), ['info_request' => 'Please clarify the risk level.'])
            ->assertSessionHasErrors('info_request');

        $this->assertNull($referral->fresh()->clarification_requested_at);
    }

    /**
     * Drives a referral all the way to an assigned professional:
     * helper recommendation -> adviser approval -> seeker consent -> identity.
     */
    private function referralAwaitingProfessional(Helper $helper, User $seekerUser, string $summary): array
    {
        $session = $this->makeSession($helper, $seekerUser, Session::STATUS_EVALUATED);
        $this->post(route('helper.session.referral.consent', $session->id), ['summary' => $summary]);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();

        $this->actingAs($helper->adviser->user)
            ->postJson(route('referrals.review', $referral), ['approved' => true, 'notes' => 'Approved for professional support.'])
            ->assertOk();
        $referral->refresh();

        $this->actingAs($seekerUser)
            ->post(route('referrals.consent', $referral), ['consent_given' => 1])
            ->assertRedirect(route('seeker.referrals'));
        $referral->refresh();

        return [$referral->fresh(), $session];
    }

    private function storeIdentity(User $seekerUser, Referral $referral): void
    {
        $this->actingAs($seekerUser)->post(route('identity.store', $referral), [
            'real_name' => 'Jane Seeker',
            'phone_number' => '+63 917 000 0000',
            'identity_disclosure' => 1,
        ])->assertOk();
        $this->assertNull($referral->fresh()->professional_id);
        $professional = PsychologyProfessional::where('is_available', true)->firstOrFail();
        $this->actingAs($referral->adviser->user)->post(route('adviser.referral.assign', $referral), [
            'professional_id' => $professional->id, 'reason' => 'Designated professional for this referral.',
        ])->assertSessionHasNoErrors();
    }

    public function test_professional_chosen_at_approval_receives_the_referral_when_the_seeker_shares_details(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $professional = $this->professional();
        $session = $this->makeSession($helper, $seekerUser, Session::STATUS_EVALUATED);
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), ['summary' => 'A Professional can help more.'])->assertSessionHasNoErrors();
        $referral = Referral::where('session_id', $session->id)->firstOrFail();

        $this->actingAs($helper->adviser->user)->post(route('adviser.referral.approve', $referral->case_reference), [
            'review_notes' => 'Appropriate for professional care.', 'planned_professional_id' => $professional->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($professional->id, $referral->fresh()->planned_professional_id);
        $this->assertNull($referral->fresh()->professional_id, 'Nothing reaches the Professional before the Seeker agrees.');
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $professional->user_account_id]);

        $this->actingAs($seekerUser)->post(route('referrals.consent', $referral), ['consent_given' => 1]);
        $this->actingAs($seekerUser)->post(route('identity.store', $referral), [
            'real_name' => 'Jane Seeker', 'phone_number' => '+63 917 000 0000', 'identity_disclosure' => 1,
        ])->assertOk()->assertJsonPath('professional', 'Professional One');

        $referral->refresh();
        $this->assertSame($professional->id, $referral->professional_id);
        $this->assertSame(Referral::STATUS_PENDING_PROFESSIONAL, $referral->status);
        $this->assertTrue((bool) $referral->identity_disclosed, 'Contact details are released with no separate Adviser step.');
        $release = DB::connection('identity_vault')->table('idv_release_records')->where('referral_id', $referral->id)->first();
        $this->assertSame('seeker', $release->authorized_by_role);
        $this->assertSame(['phone_number', 'real_name'], collect(json_decode($release->information_released, true))->sort()->values()->all());
        $this->assertDatabaseHas('notifications', ['user_account_id' => $professional->user_account_id, 'title' => 'New referral for you']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->adviser->user_account_id, 'title' => 'Referral sent to the Professional']);
    }

    public function test_updated_contact_details_reach_the_chosen_professional_without_an_adviser_step(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $professional = $this->professional();
        $session = $this->makeSession($helper, $seekerUser, Session::STATUS_EVALUATED);
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), ['summary' => 'A Professional can help more.']);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->actingAs($helper->adviser->user)->post(route('adviser.referral.approve', $referral->case_reference), [
            'review_notes' => 'Appropriate for professional care.', 'planned_professional_id' => $professional->id,
        ])->assertSessionHasNoErrors();
        $this->actingAs($seekerUser)->post(route('referrals.consent', $referral), ['consent_given' => 1]);
        $this->post(route('identity.store', $referral), ['real_name' => 'Jane Seeker', 'phone_number' => '+63 917 000 0000', 'identity_disclosure' => 1])->assertOk();

        // The Seeker corrects their details later: the same Professional keeps access, with no release step for the Adviser.
        $this->post(route('identity.store', $referral), ['real_name' => 'Jane Q. Seeker', 'phone_number' => '+63 917 111 1111', 'identity_disclosure' => 1])
            ->assertOk()->assertJsonPath('professional', 'Professional One');
        $this->assertTrue((bool) $referral->fresh()->identity_disclosed);
        $this->assertSame(2, DB::connection('identity_vault')->table('idv_release_records')->where('referral_id', $referral->id)->where('authorized_by_role', 'seeker')->count());
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $helper->adviser->user_account_id, 'title' => 'Identity ready for release']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $professional->user_account_id, 'title' => 'Seeker updated their contact details']);
        $this->actingAs(User::find($professional->user_account_id))->get(route('identity.show', $referral))->assertOk()->assertSee('Jane Q. Seeker');
    }

    public function test_an_unavailable_chosen_professional_falls_back_to_the_advisers_choice(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $professional = $this->professional();
        $session = $this->makeSession($helper, $seekerUser, Session::STATUS_EVALUATED);
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), ['summary' => 'A Professional can help more.']);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->actingAs($helper->adviser->user)->post(route('adviser.referral.approve', $referral->case_reference), [
            'review_notes' => 'Appropriate for professional care.', 'planned_professional_id' => $professional->id,
        ])->assertSessionHasNoErrors();
        $professional->update(['is_available' => false]);

        $this->actingAs($seekerUser)->post(route('referrals.consent', $referral), ['consent_given' => 1]);
        $this->actingAs($seekerUser)->post(route('identity.store', $referral), [
            'real_name' => 'Jane Seeker', 'phone_number' => '+63 917 000 0000', 'identity_disclosure' => 1,
        ])->assertOk()->assertJsonMissingPath('professional');

        $this->assertNull($referral->fresh()->professional_id);
        $this->assertFalse((bool) $referral->fresh()->identity_disclosed);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->adviser->user_account_id, 'title' => 'Choose another Professional']);
    }

    public function test_seeker_is_notified_when_a_professional_accepts(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $this->professional();

        [$referral] = $this->referralAwaitingProfessional($helper, $seekerUser, 'Needs professional anxiety support.');
        $availableProfessional = PsychologyProfessional::firstOrFail();
        $this->actingAs($availableProfessional->user)->get(route('professional.referrals'))
            ->assertOk()->assertViewHas('pending', fn ($pending) => ! $pending->contains('id', $referral->id));
        $this->storeIdentity($seekerUser, $referral);
        $referral->refresh();

        $professional = $referral->professional;
        $this->assertNotNull($professional, 'Adviser assignment should forward the referral to a professional.');
        $this->actingAs($professional->user)->postJson(route('professional.referral.accept', $referral))->assertUnprocessable();
        $this->assertSame(Referral::STATUS_PENDING_PROFESSIONAL, $referral->fresh()->status);

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $seekerUser->id,
            'title' => 'A professional was assigned to your referral',
        ]);
        $this->actingAs($professional->user)->get(route('professional.referrals'))
            ->assertOk()->assertViewHas('pending', fn ($pending) => $pending->contains('id', $referral->id));

        $this->actingAs(User::find($professional->user_account_id))
            ->post(route('professional.referral.accept', $referral->id), ['starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'video', 'meeting_details' => 'Secure link provided by professional.'])
            ->assertRedirect();

        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);

        // The seeker is the person the referral exists for and must be told.
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $seekerUser->id,
            'title' => 'A professional has accepted your referral',
        ]);
    }

    public function test_notes_cannot_be_added_to_a_concluded_case(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $this->professional();

        [$referral] = $this->referralAwaitingProfessional($helper, $seekerUser, 'Support needed.');
        $this->storeIdentity($seekerUser, $referral);
        $referral->refresh();

        $professionalUser = User::find($referral->professional->user_account_id);
        $this->actingAs($professionalUser)->post(route('professional.referral.accept', $referral->id), ['starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'video', 'meeting_details' => 'Secure link provided by professional.']);

        $payload = ['intervention_type' => 'counseling_session', 'notes' => 'Intervention note.'];
        $this->actingAs($professionalUser)->post(route('professional.cases.notes', $referral->id), $payload);
        $this->assertDatabaseHas('professional_notes', ['referral_id' => $referral->id]);

        $response = $this->actingAs($professionalUser)->post(route('professional.cases.status', $referral->case_reference), ['status' => Referral::STATUS_COMPLETED, 'outcome' => 'Completed the documented professional intervention.', 'follow_up_required' => false]);
        $response->assertRedirect();
        $this->assertStringNotContainsString('/case/'.$referral->id, $response->headers->get('Location'));
        $this->get($response->headers->get('Location'))->assertOk()->assertDontSee('Save Intervention Note');
        $this->actingAs(User::factory()->create(['role' => 'professional', 'is_active' => true]))->get(route('professional.cases.show', $referral->case_reference))->assertForbidden();
        $this->actingAs($professionalUser);

        $report = $referral->completionReviews()->sole();
        $this->actingAs($helper->adviser->user)->post(route('referrals.completion.review', $report), [
            'decision' => 'confirmed', 'review_notes' => 'Reviewed the completion report and appointment disposition.',
            'appointments_action' => 'cancelled', 'appointments_reason' => 'Future test appointment cancelled following documented completion.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_COMPLETED, $referral->fresh()->status);

        // Concluded work must not accrue new clinical notes.
        $this->actingAs($professionalUser)->post(route('professional.cases.notes', $referral->id), $payload)
            ->assertRedirect()->assertSessionHas('error');

        $this->assertSame(1, ProfessionalNote::where('referral_id', $referral->id)->count());
    }

    public function test_identity_submission_fails_closed_when_the_seeker_has_no_pseudo_id(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $this->professional();

        [$referral] = $this->referralAwaitingProfessional($helper, $seekerUser, 'Needs professional support.');
        $seekerUser->helpSeeker->forceFill(['pseudo_id' => null])->save();

        // A legacy seeker without a vault key must surface a controlled
        // unavailable response, never a TypeError from a typed parameter.
        $this->actingAs($seekerUser)
            ->post(route('identity.store', $referral), [
                'real_name' => 'Jane Seeker',
                'phone_number' => '+63 917 000 0000',
                'identity_disclosure' => 1,
            ])
            ->assertStatus(503);

        // Nothing was written, so the referral cannot be forwarded onward.
        $this->assertNull($referral->fresh()->professional_id);
    }

    /** Review (Dec 15): the whole six-step referral, with every page each role opens loading at every stage. */
    public function test_end_to_end_referral_walkthrough_keeps_every_role_page_working(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $seekerUser = $this->seekerUser();
        $professional = $this->professional();
        $professionalUser = User::find($professional->user_account_id);
        $adviserUser = $helper->adviser->user;
        $session = $this->makeSession($helper, $seekerUser);
        $referral = null;
        $pages = function (string $stage) use (&$referral, $helper, $seekerUser, $professionalUser, $adviserUser) {
            $r = $referral->fresh();
            $visits = [
                [$helper->user, [route('helper.dashboard'), route('helper.cases'), route('helper.referral.status', $r->id)]],
                [$adviserUser, [route('adviser.dashboard'), route('adviser.referrals'), route('adviser.referral.show', $r->case_reference)]],
                [$seekerUser, [route('seeker.referrals'), route('seeker.privacy'), route('notifications')]],
                [$professionalUser, [route('professional.dashboard'), route('professional.referrals'), route('professional.cases'), route('professional.reports')]],
            ];
            if ($r->professional_id) {
                $visits[3][1][] = route('professional.referral.show', $r->id);
                if (in_array($r->status, ['in_progress', 'completed'], true)) {
                    $visits[3][1][] = route('professional.cases.show', $r->case_reference);
                }
            }
            foreach ($visits as [$user, $urls]) {
                foreach ($urls as $url) {
                    $status = $this->actingAs($user)->get($url)->getStatusCode();
                    $this->assertContains($status, [200], "{$stage}: {$user->role} page {$url} returned {$status}");
                }
            }
        };

        // 1. Helper recommends with the short form.
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), [
            'summary' => 'A Professional can support you with sleep and low mood.', 'form_version' => \App\Services\ReferralForm::VERSION,
            'indicators' => ['Other'], 'indicator_other' => 'Sleep problems', 'adviser_notes' => 'Two weeks of poor sleep.', 'recommended_urgency' => 'priority',
        ])->assertSessionHasNoErrors();
        $referral = $session->referrals()->firstOrFail();
        $pages('recommended');
        $this->actingAs($helper->user)->get(route('helper.referral.status', $referral->id))->assertSee('Next: a COMPASS Adviser reviews the recommendation.');

        // 2. Adviser approves and chooses the Professional.
        $this->actingAs($adviserUser)->post(route('adviser.referral.approve', $referral->case_reference), ['review_notes' => 'Appropriate for professional care.', 'planned_professional_id' => $professional->id])->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_PENDING_CONSENT, $referral->fresh()->status);
        $this->assertStringContainsString('sleep and low mood', Notification::where('user_account_id', $seekerUser->id)->latest('id')->value('message'));
        $pages('approved');
        $this->actingAs($seekerUser)->get(route('seeker.privacy'))->assertSee('Why your Helper recommends this')->assertSee('sleep and low mood');

        // 3. Seeker agrees and shares contact details; the referral goes to the chosen Professional.
        $this->actingAs($seekerUser)->post(route('referrals.consent', $referral), ['consent_given' => 1])->assertRedirect(route('seeker.referrals'));
        $this->get(route('seeker.referrals'))->assertOk()->assertSee('identity-dialog-'.$referral->id, false);
        $this->get(route('seeker.privacy'))->assertSee('One more step: share your contact details');
        $this->post(route('identity.store', $referral), ['real_name' => 'Jane Seeker', 'phone_number' => '+63 917 000 0000', 'identity_disclosure' => 1])->assertOk();
        $this->assertSame(Referral::STATUS_PENDING_PROFESSIONAL, $referral->fresh()->status);
        $this->assertSame($professional->id, $referral->fresh()->professional_id);
        $this->get(route('seeker.privacy'))->assertDontSee('id="seekerReferralPrompt"', false)->assertSee('data-consent-locked', false);
        $pages('with professional, not accepted');
        $this->actingAs($adviserUser)->get(route('adviser.referral.show', $referral->fresh()->case_reference))->assertSee('Next: the Professional accepts and sets the first appointment.');

        // 4. Professional accepts with the first appointment; the case starts.
        $this->actingAs($professionalUser)->post(route('professional.referral.accept', $referral->id), ['starts_at' => now('Asia/Manila')->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now('Asia/Manila')->addDays(2)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'video', 'meeting_details' => 'Secure link sent by text.'])
            ->assertSessionHasNoErrors()->assertRedirectContains('/professional/case/');
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);
        $this->actingAs($seekerUser)->get(route('seeker.referrals'))->assertSee('Secure link sent by text.')->assertSee('Ask for another time')->assertDontSee('Confirm appointment');
        $pages('in progress');

        // 5. Professional completes; the referral closes and the future appointment is cancelled.
        $this->actingAs($professionalUser)->post(route('referrals.completion.submit', $referral), ['outcome' => 'Sleep plan in place; Seeker coping well.', 'follow_up_required' => false])->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_COMPLETED, $referral->fresh()->status);
        $this->assertSame('cancelled', $referral->appointments()->sole()->status);
        $pages('completed');
        $this->actingAs($adviserUser)->get(route('adviser.referral.show', $referral->fresh()->case_reference))->assertSee('Reopen referral');
        $this->actingAs($seekerUser)->get(route('seeker.privacy'))->assertDontSee('data-consent-locked', false);

        // 6. Adviser reopens; the Professional sets a new time and completes again; the Adviser marks it read.
        $report = $referral->completionReviews()->latest('id')->firstOrFail();
        $this->actingAs($adviserUser)->post(route('referrals.completion.review', $report), ['decision' => 'follow_up_requested', 'review_notes' => 'The Seeker asked for one more session.'])->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);
        $pages('reopened');
        $this->actingAs($professionalUser)->post(route('professional.referral.appointment', $referral), ['starts_at' => now('Asia/Manila')->addDays(3)->format('Y-m-d\TH:i'), 'ends_at' => now('Asia/Manila')->addDays(3)->addHour()->format('Y-m-d\TH:i'), 'meeting_format' => 'phone', 'meeting_details' => 'Phone call at the agreed number.'])->assertSessionHasNoErrors();
        $this->post(route('referrals.completion.submit', $referral), ['outcome' => 'Final session done; no further support needed.', 'follow_up_required' => false])->assertSessionHasNoErrors();
        $this->actingAs($adviserUser)->post(route('referrals.completion.review', $referral->completionReviews()->latest('id')->firstOrFail()), ['decision' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_COMPLETED, $referral->fresh()->status);
        $pages('marked read');
    }

    public function test_professional_sets_weekly_hours_and_a_maximum_caseload(): void
    {
        $professional = $this->professional();
        $user = User::find($professional->user_account_id);
        $days = ['mon' => ['on' => 1, 'start' => '09:00', 'end' => '17:00'], 'wed' => ['on' => 1, 'start' => '13:00', 'end' => '12:00']];
        $this->actingAs($user)->put(route('professional.profile.schedule'), ['days' => $days, 'max_caseload' => 2])->assertSessionHasErrors('days.wed.end');
        $days['wed']['end'] = '16:00';
        $days['fri'] = ['start' => '08:00', 'end' => '10:00'];
        $this->put(route('professional.profile.schedule'), ['days' => $days, 'max_caseload' => 2])->assertRedirect(route('professional.profile'))->assertSessionHasNoErrors();
        $professional->refresh();
        $this->assertSame('Mon 9:00 AM–5:00 PM, Wed 1:00 PM–4:00 PM', $professional->availabilitySummary(), 'A day left unticked is not saved.');
        $this->assertSame(2, $professional->max_caseload);
        $this->get(route('professional.profile'))->assertOk()->assertSee('Weekly hours and caseload')->assertSee('Now: 0 of 2 Seekers.');
    }

    public function test_a_professional_at_their_maximum_caseload_gets_no_new_referrals(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $professional = $this->professional();
        $professional->update(['max_caseload' => 1, 'weekly_availability' => ['tue' => ['start' => '10:00', 'end' => '12:00']]]);
        $busy = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        Referral::create(['session_id' => $busy->id, 'helper_id' => $helper->id, 'adviser_id' => $helper->adviser_id, 'professional_id' => $professional->id, 'status' => Referral::STATUS_IN_PROGRESS,
            'approved_at' => now(), 'help_seeker_consent' => true, 'priority_level' => 'low', 'referral_reason' => 'Existing case.', 'referral_date' => now()]);
        $this->assertTrue($professional->isFull());

        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), ['summary' => 'A Professional can help more.']);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->actingAs($helper->adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertDontSee('<option value="'.$professional->id.'"', false)->assertSee('1 Professional is at their maximum caseload and not listed.');
        $this->post(route('adviser.referral.approve', $referral->case_reference), ['review_notes' => 'Appropriate for professional care.', 'planned_professional_id' => $professional->id])
            ->assertSessionHasErrors();
        $this->assertNull($referral->fresh()->approved_at);

        $professional->update(['max_caseload' => 2]);
        $this->get(route('adviser.referral.show', $referral->case_reference))->assertSee('Professional One · Not seen yet · 1 of 2 Seekers · Tue 10:00 AM–12:00 PM');
    }

    public function test_available_professionals_who_are_online_are_listed_first_with_their_last_seen(): void
    {
        Event::fake();
        [, $helper] = $this->readyHelper();
        $away = $this->professional();
        $away->update(['first_name' => 'Amy', 'last_name' => 'Away']);
        $away->user->forceFill(['last_seen_at' => now()->subHours(3)])->save();
        $online = PsychologyProfessional::create(['user_account_id' => User::factory()->create(['role' => 'professional', 'is_active' => true])->id,
            'first_name' => 'Zed', 'last_name' => 'Online', 'email' => 'zed@example.com', 'is_available' => true]);
        $online->user->forceFill(['last_seen_at' => now()->subMinute()])->save();

        $session = $this->makeSession($helper, $this->seekerUser(), Session::STATUS_EVALUATED);
        $this->actingAs($helper->user)->post(route('helper.session.referral.consent', $session->id), ['summary' => 'A Professional can help more.']);
        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->actingAs($helper->adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSeeInOrder(['Zed Online · Online now', 'Amy Away · Last seen']);
    }
}
