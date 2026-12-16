<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\ConsentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class ProfessionalModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $professionalUser;

    protected PsychologyProfessional $professional;

    protected User $adviserUser;

    protected Referral $pendingReferral;

    protected function setUp(): void
    {
        parent::setUp();

        // Professional (Dr. Maria Santos)
        $this->professionalUser = User::create([
            'name' => 'Dr. Maria Santos',
            'email' => 'maria@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'professional',
            'email_verified_at' => now(),
        ]);

        $this->professional = PsychologyProfessional::create([
            'user_account_id' => $this->professionalUser->id,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => 'maria@compass.edu.ph',
            'specialization' => 'Clinical Psychology',
            'license_number' => 'PSY-2024-001',
            'is_available' => true,
        ]);

        // Adviser
        $adviserUser = User::create([
            'name' => 'Dr. Elena Cruz',
            'email' => 'elena@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'adviser',
            'email_verified_at' => now(),
        ]);

        $this->adviserUser = $adviserUser;

        $adviser = Adviser::create([
            'user_account_id' => $adviserUser->id,
            'first_name' => 'Elena',
            'last_name' => 'Cruz',
            'email' => 'elena@compass.edu.ph',
        ]);

        // Helper
        $helperUser = User::create([
            'name' => 'Helper One',
            'email' => 'helper1@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'helper',
            'email_verified_at' => now(),
        ]);

        $helper = Helper::create([
            'user_account_id' => $helperUser->id,
            'adviser_id' => $adviser->id,
            'first_name' => 'Helper',
            'last_name' => 'One',
            'email' => 'helper1@compass.edu.ph',
        ]);

        // Seeker
        $seekerUser = User::create([
            'name' => 'Seeker One',
            'email' => 'seeker1@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'seeker',
            'email_verified_at' => now(),
        ]);

        $seeker = HelpSeeker::create([
            'user_account_id' => $seekerUser->id,
            'generated_alias' => 'TestAlias42',
        ]);

        // Session
        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $helper->id,
            'session_type' => 'chat',
            'session_status' => 'completed',
            'risk_level' => 'high',
            'completion_status' => 'completed',
            'created_date' => now()->subDays(5),
        ]);

        // Pending professional referral
        $this->pendingReferral = Referral::create([
            'session_id' => $session->id,
            'helper_id' => $helper->id,
            'adviser_id' => $adviser->id,
            'professional_id' => $this->professional->id,
            'priority_level' => Referral::PRIORITY_HIGH,
            'help_seeker_consent' => true, 'approved_at' => now()->subDays(2), 'consent_obtained_at' => now()->subDay(),
            'identity_disclosed' => false,
            'referral_reason' => 'Persistent anxiety affecting daily functioning.',
            'referral_date' => now()->subDay(),
            'status' => Referral::STATUS_PENDING_PROFESSIONAL,
        ]);

        // Completed referral (owned by the professional)
        Referral::create([
            'session_id' => $session->id,
            'helper_id' => $helper->id,
            'adviser_id' => $adviser->id,
            'professional_id' => $this->professional->id,
            'priority_level' => Referral::PRIORITY_LOW,
            'help_seeker_consent' => true, 'approved_at' => now()->subDays(2), 'consent_obtained_at' => now()->subDay(),
            'identity_disclosed' => true,
            'referral_reason' => 'Career counseling following academic stress.',
            'referral_date' => now()->subDays(10),
            'closed_date' => now()->subDays(2),
            'status' => Referral::STATUS_COMPLETED,
        ]);
    }

    public function test_professional_dashboard_renders_with_database_stats(): void
    {
        $response = $this->actingAs($this->professionalUser)->get(route('professional.dashboard'));

        $response->assertOk();
        $response->assertSee('COMPASS – Today');
        $response->assertSee('New referrals');
        $response->assertSee('Needs your answer');
        $response->assertSee('TestAlias42');
        $response->assertDontSee('Awaiting Adviser Review');
    }

    public function test_today_lists_the_next_seven_days_and_what_needs_an_answer(): void
    {
        $referral = $this->activeReferralWithConsent();
        \App\Models\ReferralAppointment::create([
            'referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => now('Asia/Manila')->addDay()->setTime(9, 30)->utc(), 'ends_at' => now('Asia/Manila')->addDay()->setTime(10, 30)->utc(),
            'meeting_format' => 'video', 'meeting_details' => 'Link', 'status' => 'scheduled',
        ]);
        \App\Models\ReferralAppointment::create([
            'referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => now()->addDays(12), 'ends_at' => now()->addDays(12)->addHour(), 'meeting_details' => 'Too far ahead', 'status' => 'cancelled',
        ]);
        ProfessionalNote::create(['referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'session_id' => $referral->session_id,
            'intervention_type' => 'individual_therapy', 'notes' => 'Session one.', 'follow_up_plan' => 'Check sleep diary', 'follow_up_date' => now('Asia/Manila')->addDays(3)->toDateString()]);
        $other = $this->pendingReferral->replicate();
        $other->fill(['status' => Referral::STATUS_PENDING_PROFESSIONAL])->save();

        $this->actingAs($this->professionalUser)->get(route('professional.dashboard'))->assertOk()
            ->assertViewHas('agenda', fn ($agenda) => $agenda->count() === 2 && $agenda->first()['label'] === 'Tomorrow'
                && $agenda->first()['items']->first()['time'] === '9:30 AM' && $agenda->last()['items']->first()['kind'] === 'Follow-up due')
            ->assertViewHas('newReferrals', fn ($rows) => $rows->pluck('id')->all() === [$other->id])
            ->assertSee('Check sleep diary')->assertSee('My numbers');

        $this->post(route('referrals.completion.submit', $referral), ['outcome' => 'Goals reached over six sessions.', 'next_support' => 'none'])->assertSessionHasNoErrors();
        $this->getJson(route('professional.dashboard.stats'))->assertJsonPath('completed', 1);
    }

    public function test_dashboard_stats_endpoint_returns_counts(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->getJson(route('professional.dashboard.stats'));

        $response->assertOk()
            ->assertJson([
                'pending' => 1,
                'active' => 0,
                // A legacy completed status has no Adviser confirmation evidence.
                'completed' => 0,
            ]);
        $completed = Referral::where('professional_id',$this->professional->id)->where('status',Referral::STATUS_COMPLETED)->firstOrFail();
        $completed->completionReviews()->create(['professional_id'=>$this->professional->id,'submitted_by'=>$this->professionalUser->id,
            'summary'=>'Recorded completion evidence','review_status'=>'confirmed','reviewed_by'=>$this->adviserUser->id,'reviewed_at'=>now()]);
        $this->getJson(route('professional.dashboard.stats'))->assertOk()->assertJsonPath('completed',1);
    }

    public function test_referrals_page_shows_pipeline(): void
    {
        $response = $this->actingAs($this->professionalUser)->get(route('professional.referrals'));

        $response->assertOk();
        $response->assertSee('My Seekers');
        $response->assertSee('New referrals');
        $response->assertSee('TestAlias42');
        $response->assertViewHas('tab', 'new');
    }

    public function test_referral_detail_renders_for_owned_referral(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->get(route('professional.referral.show', $this->pendingReferral->id));

        $response->assertOk();
        $response->assertSee('Referral #'.$this->pendingReferral->id);
        $response->assertSee('Schedule and accept');
    }

    public function test_professional_cannot_view_another_professionals_referral(): void
    {
        $otherUser = User::create([
            'name' => 'Dr. Juan Dela Cruz',
            'email' => 'juan@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'professional',
            'email_verified_at' => now(),
        ]);

        PsychologyProfessional::create([
            'user_account_id' => $otherUser->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@compass.edu.ph',
        ]);

        $this->actingAs($otherUser)
            ->get(route('professional.referral.show', $this->pendingReferral->id))
            ->assertNotFound();
    }

    public function test_accept_referral_creates_notification_and_updates_status(): void
    {
        $referral = $this->pendingReferral;
        $seeker = $referral->session->seeker;
        $this->actingAs($seeker->user);
        app(ConsentService::class)->decide($seeker->user, 'referral', 'accepted', $referral->session_id, $referral->id);
        $response = $this->actingAs($this->professionalUser)
            ->post(route('professional.referral.accept', $this->pendingReferral->id), [
                'starts_at' => now('Asia/Manila')->addDay()->format('Y-m-d\TH:i'),
                'ends_at' => now('Asia/Manila')->addDay()->addHour()->format('Y-m-d\TH:i'),
                'meeting_format' => 'video',
                'meeting_details' => 'Use the approved appointment link.',
            ]);

        $response->assertRedirectContains('/professional/case/');

        // Accepting starts the case: there is no separate Start case step.
        $this->assertDatabaseHas('referrals', [
            'id' => $this->pendingReferral->id,
            'status' => Referral::STATUS_IN_PROGRESS,
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $this->adviserUser->id,
            'notification_type' => 'referral',
        ]);
    }

    public function test_decline_referral_requires_reason_and_notifies_adviser(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->post(route('professional.referral.decline', $this->pendingReferral->id), [
                'decline_reason' => 'Case is outside my area of specialization.',
            ]);

        $response->assertRedirect(route('professional.referrals'));

        $this->assertDatabaseHas('referrals', [
            'id' => $this->pendingReferral->id,
            'status' => Referral::STATUS_NO_PROFESSIONAL_AVAILABLE,
            'decline_reason' => 'Case is outside my area of specialization.',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $this->adviserUser->id,
            'title' => 'Professional assignment declined',
        ]);
    }

    public function test_decline_referral_validation_requires_reason(): void
    {
        $this->actingAs($this->professionalUser)
            ->post(route('professional.referral.decline', $this->pendingReferral->id), [])
            ->assertSessionHasErrors('decline_reason');
    }

    public function test_start_case_moves_accepted_referral_to_in_progress(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_ACCEPTED]);

        $response = $this->actingAs($this->professionalUser)
            ->post(route('professional.referral.start', $this->pendingReferral->id));

        $response->assertRedirect(route('professional.cases'));

        $this->assertDatabaseHas('referrals', [
            'id' => $this->pendingReferral->id,
            'status' => Referral::STATUS_IN_PROGRESS,
        ]);
    }

    public function test_reports_count_a_referral_the_professional_completed_in_plain_words(): void
    {
        $referral = $this->activeReferralWithConsent();
        $this->actingAs($this->professionalUser)->post(route('referrals.completion.submit', $referral), [
            'outcome' => 'Goals reached over six sessions.', 'next_support' => 'none',
        ])->assertSessionHasNoErrors();
        $completedAt = $referral->fresh()->completed_at->timezone('Asia/Manila')->format('M d, Y g:i A');

        $page = $this->get(route('professional.reports', ['activity' => 'completed']))->assertOk()
            ->assertViewHas('analytics', fn ($data) => $data['completed']['total'] === 1)
            ->assertSee($completedAt)
            ->assertSee('Counted on the day you completed them')
            ->getContent();
        foreach (['Adviser confirmation', 'legacy', 'Legacy', 'Unrecorded'] as $jargon) {
            $this->assertStringNotContainsString($jargon, $page);
        }
        $csv = $this->get(route('professional.reports.export', ['activity' => 'completed']))->streamedContent();
        $this->assertStringContainsString('Completed', $csv);
        $this->assertStringNotContainsString('Adviser-confirmed', $csv);
    }

    public function test_professional_reports_are_tables_and_charts_stay_on_the_dashboard(): void
    {
        $reports = $this->actingAs($this->professionalUser)->get(route('professional.reports'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-analytics-chart', $reports);
        $this->assertStringContainsString('Referral records', $reports);
        $this->assertStringContainsString('href="'.route('professional.dashboard').'"', $reports);
        $this->get(route('professional.dashboard'))->assertOk()->assertSee('data-analytics-chart', false)
            ->assertSee('No referrals were received or completed in the selected period.');
    }

    public function test_notifications_are_reached_from_each_roles_own_sidebar(): void
    {
        \App\Models\Notification::create(['user_account_id' => $this->professionalUser->id, 'title' => 'New referral', 'message' => 'Review it', 'notification_type' => 'referral', 'status' => 'unread']);
        $html = $this->actingAs($this->professionalUser)->get(route('notifications'))->assertOk()->getContent();
        $this->assertStringContainsString(route('professional.referrals'), $html, 'Professional menu, not the Seeker one.');
        $this->assertStringNotContainsString(route('request.screening'), $html);
        $this->assertMatchesRegularExpression('/<span class="nav-badge" id="notifBadge"\s*>\s*1\s*<\/span>/', $html);

        $admin = \App\Models\User::factory()->create(['role' => 'admin', 'is_active' => true]);
        \App\Models\Notification::create(['user_account_id' => $admin->id, 'title' => 'Backup finished', 'message' => 'Nightly backup completed', 'notification_type' => 'system', 'status' => 'unread']);
        $adminHtml = $this->actingAs($admin)->get(route('notifications'))->assertOk()->getContent();
        $this->assertStringContainsString('admin-sidebar', $adminHtml);
        $this->assertStringContainsString('Backup finished', $adminHtml);
        $this->assertMatchesRegularExpression('/class="nav-item active"\s+href="'.preg_quote(route('notifications'), '/').'"/', $adminHtml);
        $this->assertStringContainsString('action="'.route('notifications.read-all').'"', $adminHtml);
    }

    public function test_professional_sidebar_is_short_with_profile_in_the_user_block(): void
    {
        $html = $this->actingAs($this->professionalUser)->get(route('professional.dashboard'))->assertOk()->getContent();
        $nav = substr($html, strpos($html, '<nav class="sidebar-nav">'));
        $nav = substr($nav, 0, strpos($nav, '</nav>'));
        preg_match_all('/<span class="nav-text">([^<]+)<\/span>/', $nav, $items);
        $this->assertSame(['Today', 'My Seekers', 'My numbers', 'Notifications', 'Settings'], $items[1]);
        preg_match_all('/<div class="nav-section">([^<]+)<\/div>/', $nav, $sections);
        $this->assertSame(['Work', 'Account'], $sections[1]);
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('professional.profile'), '/').'" class="sidebar-user[ "]/', $html);
        $this->assertStringNotContainsString('Available for referrals', $html);
    }

    public function test_my_seekers_lists_new_active_and_completed_with_next_appointment(): void
    {
        $active = $this->pendingReferral->replicate();
        $active->fill(['status' => Referral::STATUS_IN_PROGRESS, 'accepted_at' => now()->subDay(), 'referral_reason' => 'Active care reason.'])->save();
        \App\Models\ReferralAppointment::create([
            'referral_id' => $active->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => now()->addDays(3)->setTime(9, 0), 'ends_at' => now()->addDays(3)->setTime(10, 0),
            'meeting_details' => 'Room 2', 'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->professionalUser)->get(route('professional.referrals'))->assertOk();
        $response->assertViewHas('pending', fn ($rows) => $rows->pluck('id')->all() === [$this->pendingReferral->id]);
        $response->assertViewHas('active', fn ($rows) => $rows->pluck('id')->all() === [$active->id]);
        $response->assertViewHas('completed', fn ($rows) => $rows->count() === 1);
        $response->assertSee('id="seekerSearch"', false)->assertSee('data-alias="testalias42"', false)
            ->assertSee('Next appointment:')->assertSee('Schedule and accept');

        $html = $this->get(route('professional.cases'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="panel-active" data-seeker-panel="active"/', $html);
        $this->assertMatchesRegularExpression('/tab-panel hidden" id="panel-new"/', $html);
        $this->get(route('professional.referrals', ['tab' => 'completed']))->assertOk()->assertViewHas('tab', 'completed');
    }

    public function test_cases_page_lists_active_cases(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_IN_PROGRESS]);

        $response = $this->actingAs($this->professionalUser)->get(route('professional.cases'));

        $response->assertOk();
        $response->assertSee('In your care');
        $response->assertViewHas('tab', 'active');
        $response->assertSee('TestAlias42');
        $response->assertSee('#'.$this->pendingReferral->id);
    }

    public function test_case_detail_renders_only_for_active_case(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_IN_PROGRESS]);

        $response = $this->actingAs($this->professionalUser)
            ->get(route('professional.cases.show', $this->pendingReferral->case_reference));

        $response->assertOk();
        $response->assertSee('Add a note');
        $response->assertSee('Session notes');
        $response->assertSee('Raise a safety concern');
        $response->assertSee('Hand to another Professional');
    }

    public function test_case_detail_hidden_for_pending_referral(): void
    {
        $this->actingAs($this->professionalUser)
            ->get(route('professional.cases.show', $this->pendingReferral->case_reference))
            ->assertNotFound();
    }

    public function test_add_intervention_notes_stores_professional_note(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_IN_PROGRESS]);

        $response = $this->actingAs($this->professionalUser)
            ->post(route('professional.cases.notes', $this->pendingReferral->id), [
                'intervention_type' => 'individual_therapy',
                'notes' => 'Conducted CBT session focused on anxiety management.',
                'follow_up_plan' => 'Monitor coping strategies weekly.',
                'follow_up_date' => now()->addWeek()->toDateString(),
            ]);

        $response->assertRedirect();
        $reference = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertSame((string) $this->pendingReferral->id, Crypt::decryptString(hex2bin($reference)));

        $this->assertDatabaseHas('professional_notes', [
            'referral_id' => $this->pendingReferral->id,
            'professional_id' => $this->professional->id,
            'intervention_type' => 'individual_therapy',
        ]);

        $this->assertSame(1, ProfessionalNote::where('referral_id', $this->pendingReferral->id)->count());
    }

    public function test_add_notes_auto_starts_accepted_case(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_ACCEPTED]);

        $this->actingAs($this->professionalUser)
            ->post(route('professional.cases.notes', $this->pendingReferral->id), [
                'intervention_type' => 'initial_assessment',
                'notes' => 'Initial assessment completed.',
            ]);

        $this->assertDatabaseHas('referrals', [
            'id' => $this->pendingReferral->id,
            'status' => Referral::STATUS_IN_PROGRESS,
        ]);
    }

    public function test_completing_the_case_closes_the_referral_and_the_adviser_can_still_mark_it_read(): void
    {
        $this->pendingReferral->update(['status' => Referral::STATUS_IN_PROGRESS]);
        $this->actingAs($this->professionalUser)->post(route('professional.cases.status', $this->pendingReferral->id), [
            'status' => Referral::STATUS_COMPLETED, 'outcome' => 'Professional work completed for this test case.', 'follow_up_required' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_COMPLETED, $this->pendingReferral->fresh()->status);
        $this->assertNotNull($this->pendingReferral->fresh()->closed_date);
        $review = $this->pendingReferral->completionReviews()->sole();
        $this->actingAs($this->adviserUser)->post(route('referrals.completion.review', $review), ['decision' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $review->fresh()->review_status);
        $this->assertSame(Referral::STATUS_COMPLETED, $this->pendingReferral->fresh()->status);
    }

    public function test_reports_page_renders_metrics(): void
    {
        $response = $this->actingAs($this->professionalUser)->get(route('professional.reports'));

        $response->assertOk();
        $response->assertSee('Performance Reports');
        $response->assertSee('Referrals received');
        $response->assertSee('Referrals accepted');
    }

    public function test_report_export_returns_csv(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->get(route('professional.reports.export', ['period' => 'yearly']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Referral ID', $response->streamedContent());
    }

    public function test_profile_page_renders_professional_info(): void
    {
        $response = $this->actingAs($this->professionalUser)->get(route('professional.profile'));

        $response->assertOk();
        $response->assertSee('Dr. Maria Santos');
        $response->assertSee('PSY-2024-001');
    }

    public function test_profile_update_persists_changes(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->put(route('professional.profile.update'), [
                'name' => 'Dr. Maria Santos II',
                'email' => 'maria@compass.edu.ph',
                'specialization' => 'Trauma-Informed Therapy',
                'license_number' => 'PSY-2024-100',
                'phone' => '+63 917 555 9999',
            ]);

        $response->assertRedirect(route('professional.profile'));

        $this->assertDatabaseHas('psychology_professionals', [
            'id' => $this->professional->id,
            'specialization' => 'Trauma-Informed Therapy',
            'license_number' => 'PSY-2024-100',
            'phone' => '+63 917 555 9999',
        ]);
    }

    public function test_availability_update_persists(): void
    {
        $response = $this->actingAs($this->professionalUser)
            ->post(route('professional.profile.availability'), [
                'is_available' => 0,
            ]);

        $response->assertRedirect();

        $this->assertFalse((bool) $this->professional->fresh()->is_available);
    }

    public function test_settings_page_renders(): void
    {
        $response = $this->actingAs($this->professionalUser)->get(route('professional.settings'));

        $response->assertOk();
        $response->assertSee('Availability');
    }

    public function test_non_professional_is_blocked_from_professional_pages(): void
    {
        $seeker = User::create([
            'name' => 'Blocked Seeker',
            'email' => 'blocked@compass.edu.ph',
            'password' => bcrypt('password123'),
            'role' => 'seeker',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($seeker)
            ->get(route('professional.dashboard'))
            ->assertRoleBlocked();
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get(route('professional.dashboard'))->assertRedirect(route('login'));
    }

    /** An in-progress referral with current referral consent, ready for notes and appointments. */
    private function activeReferralWithConsent(): Referral
    {
        $referral = $this->pendingReferral;
        $seeker = $referral->session->seeker;
        $this->actingAs($seeker->user);
        app(ConsentService::class)->decide($seeker->user, 'referral', 'accepted', $referral->session_id, $referral->id);
        $referral->update(['status' => Referral::STATUS_IN_PROGRESS, 'accepted_at' => now()->subDay(), 'professional_notified_at' => now()->subDays(2)]);

        return $referral->fresh();
    }

    public function test_new_and_active_referrals_open_the_same_seeker_page_with_tabs(): void
    {
        $this->actingAs($this->professionalUser)->get(route('professional.referral.show', $this->pendingReferral->id))
            ->assertOk()->assertViewIs('professional.seeker')->assertViewHas('tab', 'overview')
            ->assertSee('Schedule and accept')->assertSee('Notes open once you accept this referral.')
            ->assertSee('data-seeker-tab="safety"', false);

        $referral = $this->activeReferralWithConsent();
        $this->actingAs($this->professionalUser)->get(route('professional.cases.show', [$referral->case_reference, 'tab' => 'notes']))
            ->assertOk()->assertViewIs('professional.seeker')->assertViewHas('tab', 'notes')
            ->assertSee('id="panel-notes" role="tabpanel" aria-labelledby="tab-notes" >', false)
            ->assertDontSee('Schedule and accept');
    }

    public function test_a_note_can_name_another_intervention_and_set_the_next_appointment(): void
    {
        $referral = $this->activeReferralWithConsent();
        $start = now('Asia/Manila')->addDays(3)->setTime(10, 0);

        $this->actingAs($this->professionalUser)->post(route('professional.cases.notes', $referral->case_reference), [
            'intervention_type' => 'other', 'notes' => 'Talked through coping steps.',
        ])->assertSessionHasErrors('intervention_other');

        $this->post(route('professional.cases.notes', $referral->case_reference), [
            'intervention_type' => 'other', 'intervention_other' => 'Art therapy', 'notes' => 'Talked through coping steps.',
            'schedule_next' => '1', 'next_starts_at' => now('Asia/Manila')->subDay()->format('Y-m-d\TH:i'),
            'next_ends_at' => now('Asia/Manila')->subDay()->addHour()->format('Y-m-d\TH:i'), 'next_meeting_details' => 'Room 4',
        ])->assertSessionHasErrors('next_starts_at');
        $this->assertDatabaseMissing('professional_notes', ['referral_id' => $referral->id, 'intervention_other' => 'Art therapy']);

        $this->post(route('professional.cases.notes', $referral->case_reference), [
            'intervention_type' => 'other', 'intervention_other' => 'Art therapy', 'notes' => 'Talked through coping steps.',
            'schedule_next' => '1', 'next_starts_at' => $start->format('Y-m-d\TH:i'),
            'next_ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'), 'next_meeting_format' => 'in_person', 'next_meeting_details' => 'Room 4',
        ])->assertSessionHasNoErrors()->assertRedirectContains('tab=notes');

        $this->assertDatabaseHas('professional_notes', ['referral_id' => $referral->id, 'intervention_type' => 'other', 'intervention_other' => 'Art therapy']);
        $this->assertSame(1, \App\Models\ReferralAppointment::where('referral_id', $referral->id)->where('status', 'scheduled')->count());
        $this->get(route('professional.cases.show', [$referral->case_reference, 'tab' => 'notes']))->assertSee('Other: Art therapy');
    }

    public function test_the_next_appointment_can_be_set_after_the_last_one_has_passed(): void
    {
        $referral = $this->activeReferralWithConsent();
        $past = \App\Models\ReferralAppointment::create([
            'referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHour(), 'meeting_details' => 'Room 1', 'status' => 'scheduled',
        ]);
        $start = now('Asia/Manila')->addDays(5)->setTime(14, 0);

        $this->actingAs($this->professionalUser)->post(route('professional.referral.appointment', $referral), [
            'starts_at' => $start->format('Y-m-d\TH:i'), 'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'meeting_format' => 'video', 'meeting_details' => 'Secure link',
        ])->assertSessionHasNoErrors();

        $this->assertSame('completed', $past->fresh()->status);
        $this->assertSame(1, \App\Models\ReferralAppointment::where('referral_id', $referral->id)->where('status', 'scheduled')->count());
    }

    public function test_an_urgent_safety_concern_opens_a_new_emergency_case_even_after_an_earlier_one_was_resolved(): void
    {
        $referral = $this->activeReferralWithConsent();
        $old = \App\Models\EmergencyAlert::create([
            'seeker_id' => $referral->session->seeker_id, 'session_id' => $referral->session_id, 'alert_type' => 'safety_threat',
            'risk_level' => 'emergency', 'triggered_at' => now()->subMonth(), 'trigger_reason' => 'Earlier alert', 'status' => 'resolved',
        ]);

        $this->actingAs($this->professionalUser)->post(route('professional.cases.concern', $referral->case_reference), ['level' => 'urgent', 'details' => 'short'])
            ->assertSessionHasErrors('details');

        $this->post(route('professional.cases.concern', $referral->case_reference), [
            'level' => 'urgent', 'details' => 'The Seeker described a plan to harm themselves tonight.',
        ])->assertSessionHasNoErrors()->assertRedirectContains('tab=safety');

        $alert = \App\Models\EmergencyAlert::where('session_id', $referral->session_id)->where('id', '!=', $old->id)->sole();
        $this->assertNotContains($alert->status, ['resolved', 'closed']);
        $this->assertSame($referral->id, (int) $alert->referral_id);
        $this->assertStringContainsString('Raised by the Professional', $alert->trigger_reason);
        $this->assertDatabaseHas('professional_notes', ['referral_id' => $referral->id, 'intervention_type' => 'safety_concern']);
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $this->professionalUser->id, 'title' => 'Emergency reported on your referral']);
    }

    public function test_a_safety_concern_and_a_hand_off_request_reach_the_adviser(): void
    {
        $referral = $this->activeReferralWithConsent();

        $this->actingAs($this->professionalUser)->post(route('professional.cases.concern', $referral->case_reference), [
            'level' => 'concern', 'details' => 'Sleep has been getting worse over two weeks.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->adviserUser->id, 'title' => 'Safety concern from the Professional']);
        $this->assertSame(0, \App\Models\EmergencyAlert::count());

        $this->post(route('professional.cases.handoff', $referral->case_reference), ['reason' => 'Needs a specialist in eating disorders.'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('professional.cases.handoff', $referral->case_reference), ['reason' => 'Needs a specialist in eating disorders.'])
            ->assertSessionHas('info');
        $this->assertSame(1, \App\Models\Notification::where('user_account_id', $this->adviserUser->id)->where('title', 'Hand-off requested')->count());
        $this->assertSame(1, ProfessionalNote::where('referral_id', $referral->id)->where('intervention_type', 'handoff_request')->count());
        $this->get(route('professional.cases.show', [$referral->case_reference, 'tab' => 'safety']))
            ->assertSee('Concerns and hand-off requests you sent')->assertSee('Needs a specialist in eating disorders.');
    }

    public function test_a_concern_and_hand_off_reach_moderators_when_the_adviser_is_inactive(): void
    {
        $referral = $this->activeReferralWithConsent();
        $this->adviserUser->update(['is_active' => false]);
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        $this->actingAs($this->professionalUser)->post(route('professional.cases.concern', $referral->case_reference), [
            'level' => 'concern', 'details' => 'Sleep has been getting worse over two weeks.',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => ! str_contains($m, 'sent to the Adviser'));
        $this->post(route('professional.cases.handoff', $referral->case_reference), ['reason' => 'Needs a specialist in eating disorders.'])
            ->assertSessionHas('success', fn ($m) => ! str_contains($m, 'sent to the Adviser'));

        $this->assertDatabaseMissing('notifications', ['user_account_id' => $this->adviserUser->id]);
        $this->assertSame(2, \App\Models\Notification::where('user_account_id', $moderator->id)->where('link', '/moderator/referrals/unassigned')->count());
    }

    public function test_a_note_only_accepts_a_listed_intervention_type(): void
    {
        $referral = $this->activeReferralWithConsent();

        $this->actingAs($this->professionalUser)->post(route('professional.cases.notes', $referral->case_reference), [
            'intervention_type' => 'handoff_request', 'notes' => 'Pretending to be a hand-off request.',
        ])->assertSessionHasErrors('intervention_type');
        $this->assertDatabaseMissing('professional_notes', ['referral_id' => $referral->id, 'intervention_type' => 'handoff_request']);
    }

    public function test_completing_tells_the_seeker_which_future_appointment_was_cancelled(): void
    {
        $referral = $this->activeReferralWithConsent();
        $start = now('Asia/Manila')->addDays(4)->setTime(15, 0);
        \App\Models\ReferralAppointment::create([
            'referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => $start->copy()->utc(), 'ends_at' => $start->copy()->addHour()->utc(), 'meeting_details' => 'Room 1', 'status' => 'scheduled',
        ]);

        $this->actingAs($this->professionalUser)->post(route('referrals.completion.submit', $referral), [
            'outcome' => 'Goals reached over six sessions.', 'next_support' => 'none',
        ])->assertSessionHasNoErrors();

        $notice = \App\Models\Notification::where('user_account_id', $referral->session->seeker->user_account_id)
            ->where('title', 'Referral support completed')->sole();
        $this->assertStringContainsString('appointment on '.$start->format('M d, Y g:i A').' PHT was cancelled', $notice->message);
    }

    public function test_completing_a_referral_records_what_support_comes_next(): void
    {
        $referral = $this->activeReferralWithConsent();

        $this->actingAs($this->professionalUser)->post(route('referrals.completion.submit', $referral), [
            'outcome' => 'Goals reached over six sessions.', 'next_support' => 'other_service',
        ])->assertSessionHasErrors('next_support_service');

        $this->post(route('referrals.completion.submit', $referral), [
            'outcome' => 'Goals reached over six sessions.', 'next_support' => 'other_service', 'next_support_service' => 'University guidance office',
        ])->assertSessionHasNoErrors();

        $report = $referral->completionReviews()->sole();
        $this->assertTrue((bool) $report->follow_up_required);
        $this->assertSame('Next support: University guidance office.', $report->follow_up_notes);
        $this->assertSame(Referral::STATUS_COMPLETED, $referral->fresh()->status);
    }

    public function test_earlier_chat_summaries_show_only_when_the_seeker_shared_them(): void
    {
        $referral = $this->activeReferralWithConsent();
        $earlier = $referral->session->replicate();
        $earlier->save();
        \App\Models\SessionReport::create(['session_id' => $earlier->id, 'session_summary' => 'Earlier chat about exam stress.']);
        \App\Models\SessionReport::query()->where('session_id', $earlier->id)->update(['created_at' => now()->subWeeks(2)]);

        $this->actingAs($this->professionalUser)->get(route('professional.cases.show', [$referral->case_reference, 'tab' => 'history']))
            ->assertSee('The Seeker has not shared summaries')->assertDontSee('Earlier chat about exam stress.');

        $referral->forceFill(['seeker_history_shared_at' => now()])->save();
        $this->get(route('professional.cases.show', [$referral->case_reference, 'tab' => 'history']))
            ->assertSee('Earlier chat about exam stress.');
    }
}
