<?php

namespace Tests\Feature;

use App\Models\{Adviser, EmergencyAlert, HelpSeeker, Helper, PsychologyProfessional, Referral, Session, User};
use App\Services\IdentityVaultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdentityVaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:' . base64_encode(str_repeat('v', 32))]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::purge('identity_vault');
        parent::tearDown();
    }

    private function referral(): Referral
    {
        $seeker = HelpSeeker::create(['user_account_id' => User::factory()->create(['role' => 'seeker'])->id,
            'generated_alias' => 'Calm-Star', 'pseudo_id' => 'PS-TEST-123']);
        $adviser = Adviser::create(['user_account_id' => User::factory()->create(['role' => 'adviser'])->id,
            'first_name' => 'Adviser', 'last_name' => 'Test', 'email' => 'adviser@example.com']);
        $helper = Helper::create(['user_account_id' => User::factory()->create(['role' => 'helper'])->id,
            'first_name' => 'Helper', 'last_name' => 'Test', 'email' => 'helper@example.com', 'adviser_id' => $adviser->id]);
        $professional = PsychologyProfessional::create(['user_account_id' => User::factory()->create(['role' => 'professional'])->id,
            'first_name' => 'Professional', 'last_name' => 'Test', 'email' => 'professional@example.com']);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id,
            'session_status' => 'active', 'session_type' => 'chat', 'risk_level' => 'moderate', 'created_date' => now()]);
        return Referral::create(['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $adviser->id,
            'professional_id' => $professional->id, 'status' => 'pending_professional', 'approved_at' => now(),
            'help_seeker_consent' => true, 'consent_obtained_at' => now(), 'referral_reason' => 'Support', 'referral_date' => now(), 'priority_level' => 'moderate']);
    }

    public function test_identity_submission_gates_professional_assignment_and_is_encrypted(): void
    {
        $referral=$this->referral();
        $professional=$referral->professional;
        $professional->update(['is_available'=>true]);
        $referral->update(['professional_id'=>null,'professional_notified_at'=>null]);
        $this->actingAs($referral->session->seeker->user);
        $this->postJson(route('identity.store',$referral),['real_name'=>'Fictional Person','phone_number'=>'+639170000000'])->assertUnprocessable();
        $this->assertNull($referral->fresh()->professional_id);
        $this->postJson(route('identity.store',$referral),['identity_disclosure'=>true,'real_name'=>'Fictional Person','phone_number'=>'+639170000000'])->assertOk();
        $this->assertNull($referral->fresh()->professional_id);
        $this->actingAs($referral->adviser->user)->post(route('adviser.referral.assign', $referral), [
            'professional_id' => $professional->id, 'reason' => 'Designated professional for approved referral.',
        ])->assertSessionHasNoErrors();
        $this->assertSame($professional->id, $referral->fresh()->professional_id);
        $row=DB::connection('identity_vault')->table('idv_identities')->first();
        $this->assertNotSame('Fictional Person',$row->real_name);
        $this->assertDatabaseHas('consent_records',['purpose'=>'identity_disclosure','decision'=>'accepted','referral_id'=>$referral->id]);
        $this->assertDatabaseCount('identity_vault',0);
    }

    public function test_approval_does_not_reuse_preapproval_consent(): void
    {
        $referral = $this->referral();
        $referral->update(['status' => 'pending_adviser', 'approved_at' => null, 'reviewed_at' => null]);
        $this->actingAs($referral->adviser->user)->post(route('adviser.referral.approve', $referral), [
            'review_notes' => 'Reviewed the final recommendation.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('pending_consent', $referral->fresh()->status);
        $this->assertFalse($referral->fresh()->help_seeker_consent);
        $this->assertNull($referral->fresh()->professional_id);
        $this->actingAs($referral->session->seeker->user)->get(route('identity.form', $referral))->assertStatus(409);
    }

    public function test_availability_and_storage_self_test_use_no_real_identity(): void
    {
        $this->assertTrue(app(IdentityVaultService::class)->isAvailable());
        $this->artisan('identity-vault:verify')->assertSuccessful();
        $this->assertDatabaseCount('idv_identities', 0, 'identity_vault');
        $this->assertDatabaseHas('idv_access_logs', ['action' => 'storage_self_test', 'access_status' => 'success'], 'identity_vault');
    }

    public function test_legacy_migration_verifies_ciphertext_before_scrubbing_source_and_is_idempotent(): void
    {
        $referral = $this->referral();
        $seeker = $referral->session->seeker;
        $seeker->user->update(['name' => 'Legacy Private Name', 'email' => 'legacy@example.com']);
        DB::table('identity_vault')->insert(['seeker_id' => $seeker->id, 'real_name' => 'Legacy Private Name', 'email' => 'legacy@example.com']);
        $this->artisan('identity-vault:migrate-legacy')->assertSuccessful();
        $this->assertDatabaseCount('identity_vault', 0);
        $this->assertSame('Calm-Star', $seeker->user->fresh()->name);
        $this->assertSame('calm-star@compass.local', $seeker->user->fresh()->email);
        $row = DB::connection('identity_vault')->table('idv_identities')->first();
        $this->assertNotSame('Legacy Private Name', $row->real_name);
        $this->artisan('identity-vault:migrate-legacy')->assertSuccessful();
        $this->assertDatabaseCount('idv_identities', 1, 'identity_vault');
    }

    public function test_legacy_migration_keeps_source_when_vault_audit_fails(): void
    {
        $referral = $this->referral();
        $seeker = $referral->session->seeker;
        $seeker->user->update(['name' => 'Retain Private Name', 'email' => 'retain@example.com']);
        DB::connection('identity_vault')->getSchemaBuilder()->drop('idv_access_logs');
        $this->artisan('identity-vault:migrate-legacy')->assertFailed();
        $this->assertSame('retain@example.com', $seeker->user->fresh()->email);
    }

    private function store(Referral $referral): void
    {
        $this->actingAs($referral->session->seeker->user)->postJson(route('identity.store', $referral), [
            'identity_disclosure' => true, 'real_name' => 'Private Test Name', 'phone_number' => '+639171234567', 'email' => 'private@example.com',
        ])->assertOk();
    }

    public function test_identity_is_encrypted_separately_and_released_only_to_assigned_professional(): void
    {
        $referral = $this->referral();
        $this->store($referral);
        $row = DB::connection('identity_vault')->table('idv_identities')->first();
        $this->assertNotSame('Private Test Name', $row->real_name);
        $this->assertStringNotContainsString('private@example.com', json_encode($row));
        $this->assertDatabaseCount('identity_vault', 0);
        $this->actingAs($referral->professional->user)->get(route('identity.show', $referral))->assertForbidden();
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        $this->actingAs($referral->professional->user)->get(route('identity.show', $referral))
            ->assertOk()->assertSee('Private Test Name')->assertDontSee('private@example.com')->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('identity.acknowledge', $referral))->assertRedirect();
        $this->assertTrue((bool) DB::connection('identity_vault')->table('idv_release_records')->value('recipient_acknowledged'));
    }

    public function test_changed_release_fields_are_versioned_and_latest_selection_is_used(): void
    {
        $referral = $this->referral();
        $this->store($referral);
        $this->actingAs($referral->adviser->user);
        foreach ([['phone_number'], ['real_name', 'email']] as $fields) {
            $this->post(route('identity.release', $referral), ['fields' => $fields, 'reason' => 'Contact details needed for referral coordination.'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(2, DB::connection('identity_vault')->table('idv_release_records')->count());
        $this->actingAs($referral->professional->user);
        $identity = app(IdentityVaultService::class)->readForReferral($referral);
        $this->assertSame('Private Test Name', $identity['real_name']);
        $this->assertSame('private@example.com', $identity['email']);
        $this->assertArrayNotHasKey('phone_number', $identity);
        $referral->update(['status' => 'in_progress']);
        $this->get(route('professional.cases.show', $referral->case_reference))->assertOk()->assertSee('View released identity');
    }

    public function test_admin_helper_moderator_and_unassigned_professional_are_denied_and_logged(): void
    {
        $referral = $this->referral();
        $this->store($referral);
        foreach (['admin', 'helper', 'moderator', 'professional', 'seeker', 'adviser'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('identity.show', $referral))->assertForbidden();
        }
        $this->assertGreaterThanOrEqual(6, DB::connection('identity_vault')->table('idv_access_logs')->where('access_status', 'denied')->count());
    }

    public function test_replacing_identity_requires_a_new_release_even_for_the_same_referral(): void
    {
        $referral = $this->referral(); $this->store($referral);
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        $this->actingAs($referral->session->seeker->user)->postJson(route('identity.store', $referral), [
            'identity_disclosure' => true, 'real_name' => 'Updated Private Name', 'phone_number' => '+639171234567',
        ])->assertOk();
        $this->assertFalse($referral->fresh()->identity_disclosed);
        $this->actingAs($referral->professional->user)->get(route('identity.show', $referral))->assertForbidden();
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        $this->actingAs($referral->professional->user)->get(route('identity.show', $referral))->assertOk()->assertSee('Updated Private Name');
    }

    public function test_consent_and_approval_are_required_and_plaintext_is_not_flashed_on_validation_error(): void
    {
        $referral = $this->referral();
        $referral->update(['help_seeker_consent' => false]);
        $this->actingAs($referral->session->seeker->user)->postJson(route('identity.store', $referral), [
            'identity_disclosure' => true, 'real_name' => 'Private Test Name', 'phone_number' => '+639171234567',
        ])->assertForbidden();
        $this->post(route('identity.store', $referral), ['real_name' => 'Private Test Name'])->assertUnprocessable()->assertSessionMissing('_old_input');
        $this->assertSame(0, DB::connection('identity_vault')->table('idv_identities')->count());
    }

    public function test_audit_failure_fails_closed_without_returning_plaintext(): void
    {
        $referral = $this->referral(); $this->store($referral);
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        DB::connection('identity_vault')->getSchemaBuilder()->drop('idv_access_logs');
        $this->actingAs($referral->professional->user)->getJson(route('identity.show', $referral))
            ->assertStatus(503)->assertDontSee('Private Test Name');
    }

    public function test_expired_identity_is_unreadable_and_purged(): void
    {
        $referral = $this->referral(); $this->store($referral);
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        $this->travel(366)->days();
        $this->actingAs($referral->professional->user)->getJson(route('identity.show', $referral))->assertStatus(503)->assertDontSee('Private Test Name');
        auth()->logout();
        $this->artisan('identity-vault:purge-expired')->assertSuccessful();
        $row = DB::connection('identity_vault')->table('idv_identities')->first();
        $this->assertNotSame('Fictional Person',$row->real_name);
        $this->assertFalse((bool) $row->is_active);
    }

    public function test_release_without_a_stored_identity_fails_cleanly(): void
    {
        $referral = $this->referral();
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral))
            ->assertRedirect()
            ->assertSessionHasErrors('identity_release');
        $this->store($referral);
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
    }

    public function test_embedded_identity_modal_restores_saved_consent(): void
    {
        $referral = $this->referral();
        $this->store($referral);
        $this->actingAs($referral->session->seeker->user);
        app(\App\Services\ConsentService::class)->decide($referral->session->seeker->user, 'identity_disclosure', 'accepted', $referral->session_id, $referral->id);
        $response = $this->get(route('identity.form', [$referral, 'embedded' => 1]))->assertOk();
        $response->assertSee('data-identity-saved="1"', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $checkbox = $xpath->query('//input[@name="identity_disclosure"]')->item(0);
        $this->assertTrue($checkbox->hasAttribute('checked'));
        $this->assertTrue($checkbox->hasAttribute('disabled'));
        $this->assertTrue($xpath->query('//button[@data-identity-submit]')->item(0)->hasAttribute('hidden'));
    }

    public function test_identity_form_is_gated_on_approval_consent_and_open_status(): void
    {
        $referral = $this->referral();
        $seeker = $referral->session->seeker->user;
        $this->actingAs($seeker)->get(route('identity.form', $referral))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'seeker']))->get(route('identity.form', $referral))->assertForbidden();

        $referral->update(['status' => Referral::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->actingAs($seeker)->get(route('identity.form', $referral))->assertStatus(409);

        $referral->update(['status' => Referral::STATUS_PENDING_PROFESSIONAL, 'completed_at' => null, 'help_seeker_consent' => false]);
        $this->actingAs($seeker)->get(route('identity.form', $referral))->assertStatus(409);
    }

    public function test_identity_disclosure_reuses_the_canonical_referral_consent_terms(): void
    {
        $referral = $this->referral();
        $seeker = $referral->session->seeker->user;

        $marker = 'Personal data is processed under the Data Privacy Act of 2012';
        $identityPage = $this->actingAs($seeker)->get(route('identity.form', $referral));
        $identityPage->assertOk()->assertSee('Identity Disclosure Consent')->assertSee($marker);

        $referralPage = $this->actingAs($seeker)->get(route('seeker.referrals'));
        $referralPage->assertOk()->assertSee('Identity Disclosure Consent')->assertSee($marker);

        $terms = view('partials.referral-consent-terms')->render();
        $this->assertStringContainsString($marker, $terms);
        $this->assertStringContainsString('Contact details are voluntary', $terms);
    }

    public function test_seeker_referral_page_hides_identity_actions_until_the_referral_is_approvable(): void
    {
        $referral = $this->referral();
        $seeker = $referral->session->seeker->user;

        $referral->update(['status' => Referral::STATUS_CONSENT_REQUESTED, 'approved_at' => null]);
        $this->actingAs($seeker)->get(route('seeker.referrals'))
            ->assertOk()
            ->assertDontSee('Provide contact details</button>', false)->assertDontSee('Share your contact details to continue')
            ->assertDontSee('>Withdraw referral</button>', false);

        $referral->update(['status' => Referral::STATUS_COMPLETED, 'approved_at' => now(), 'completed_at' => now()]);
        $this->actingAs($seeker)->get(route('seeker.referrals'))
            ->assertOk()
            ->assertSee('no longer an open case')
            ->assertDontSee('Provide contact details</button>', false)->assertDontSee('Share your contact details to continue')
            ->assertDontSee('>Withdraw referral</button>', false);

        $this->actingAs($seeker)->get(route('identity.form', $referral))->assertStatus(409);
    }

    public function test_adviser_review_notes_are_required_and_rendered_on_the_detail_page(): void
    {
        $referral = $this->referral();
        $referral->update(['status' => Referral::STATUS_PENDING_ADVISER, 'approved_at' => null, 'professional_id' => null, 'help_seeker_consent' => false]);
        $adviser = $referral->adviser->user;

        $this->actingAs($adviser)->get(route('adviser.referral.show', $referral->case_reference))
            ->assertOk()->assertSee('Review Notes')->assertSee('Choose the Professional and add a short note')->assertSee('Professional who will see the Seeker');

        $this->actingAs($adviser)->post(route('adviser.referral.approve', $referral->id))->assertSessionHasErrors('review_notes');
        $this->post(route('adviser.referral.approve', $referral->id), ['review_notes' => 'Supporting evidence is consistent and consent is pending.'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(Referral::STATUS_PENDING_CONSENT, $referral->fresh()->status);
        $this->assertSame('Supporting evidence is consistent and consent is pending.', $referral->fresh()->review_notes);
    }

    public function test_professional_identity_link_only_on_active_referrals(): void
    {
        $referral = $this->referral();
        $this->store($referral);
        $this->actingAs($referral->adviser->user)->post(route('identity.release', $referral), ['fields'=>['real_name','phone_number']])->assertRedirect();
        $professional = $referral->professional->user;

        $referral->update(['status' => Referral::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->actingAs($professional)->get(route('professional.referral.show', $referral->id))
            ->assertOk()->assertDontSee('View released identity');
        $this->actingAs($professional)->get(route('identity.show', $referral))->assertForbidden();

        $referral->update(['status' => Referral::STATUS_IN_PROGRESS, 'completed_at' => null]);
        $this->actingAs($professional)->get(route('professional.referral.show', $referral->id))
            ->assertOk()->assertSee('View released identity');
    }

    public function test_emergency_requires_designated_responder_and_active_life_threat(): void
    {
        $referral = $this->referral(); $this->store($referral);
        $session = $referral->session;
        $session->update(['risk_level' => 'emergency', 'requires_immediate_action' => true]);
        EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id,
            'alert_type' => 'safety_threat', 'trigger_reason' => 'Immediate threat', 'status' => 'referred']);
        $url = route('identity.emergency', $session);
        $reason = ['reason' => 'Immediate threat to life requires emergency contact.'];
        $this->actingAs($referral->helper->user)->postJson($url, $reason)->assertForbidden();
        $this->actingAs($referral->professional->user)->postJson($url, $reason)->assertForbidden();
        config(['identity_vault.emergency_responder_ids' => [$referral->professional->user_account_id]]);
        $this->post($url, $reason)->assertOk()->assertSee('Private Test Name');
        $this->assertDatabaseHas('idv_release_records', ['release_reason' => 'life_threatening_emergency', 'consent_obtained' => false, 'reviewed_at' => null], 'identity_vault');
    }

    public function test_new_referral_form_accepts_email_only_and_encrypts_optional_demographics(): void
    {
        $referral=$this->referral();
        $this->actingAs($referral->session->seeker->user)->postJson(route('identity.store',$referral),[
            'identity_disclosure'=>true,'real_name'=>'Fictional Person','email'=>'reach@example.test','age'=>21,'gender'=>'prefer_not_to_say',
        ])->assertOk();
        $row=DB::connection('identity_vault')->table('idv_identities')->first();
        $this->assertNotSame('21',$row->age);
        $this->assertNotSame('prefer_not_to_say',$row->gender);
        $this->assertNotSame('Fictional Person',$row->real_name);
        $this->assertNull($row->phone_number);
        $this->actingAs($referral->adviser->user);
        app(IdentityVaultService::class)->releaseForReferral($referral,['email','age','gender']);
        $this->actingAs($referral->professional->user);
        $released=app(IdentityVaultService::class)->readForReferral($referral->fresh());
        $this->assertSame('21',$released['age']);
        $this->assertSame('reach@example.test',$released['email']);
        $this->assertArrayNotHasKey('real_name',$released);
    }

    public function test_identity_form_requires_contact_and_explicit_emergency_contact_authorization(): void
    {
        $referral=$this->referral();
        $this->actingAs($referral->session->seeker->user);
        $this->postJson(route('identity.store',$referral),['identity_disclosure'=>true,'age'=>21])->assertUnprocessable();
        $data=['identity_disclosure'=>true,'real_name'=>'Fictional Person','email'=>'reach@example.test','emergency_contact_name'=>'Authorized Contact','emergency_contact_phone'=>'+639170000000'];
        $this->postJson(route('identity.store',$referral),$data)->assertUnprocessable();
        $this->postJson(route('identity.store',$referral),$data+['emergency_contact_authorized'=>true,'age'=>999])->assertUnprocessable();
        $this->postJson(route('identity.store',$referral),$data+['emergency_contact_authorized'=>true,'age'=>21])->assertOk();
        $this->assertNotSame('Authorized Contact',DB::connection('identity_vault')->table('idv_identities')->value('emergency_contact_name'));
    }

    public function test_the_seeker_gives_their_full_name_when_sharing_contact_details(): void
    {
        $referral = $this->referral();
        $this->actingAs($referral->session->seeker->user);

        // The form asks for the name the Professional will use.
        $this->get(route('seeker.referrals'))->assertOk()
            ->assertSee('name="real_name"', false)->assertSee('Full name')->assertSee('autocomplete="name"', false);

        // Without a name the details are not stored.
        $this->postJson(route('identity.store', $referral), ['identity_disclosure' => true, 'phone_number' => '+639170000000'])
            ->assertUnprocessable()->assertJsonValidationErrors(['real_name' => 'Enter your full name so the Professional knows who they are meeting.']);
        $this->assertSame(0, DB::connection('identity_vault')->table('idv_identities')->whereNotNull('real_name')->count());

        $this->postJson(route('identity.store', $referral), ['identity_disclosure' => true, 'real_name' => 'Fictional Person', 'phone_number' => '+639170000000'])->assertOk();
    }

    public function test_the_professional_on_the_seekers_referral_is_the_emergency_responder(): void
    {
        $referral = $this->referral(); $this->store($referral);
        $referral->update(['status' => Referral::STATUS_ACCEPTED]);
        $session = $referral->session;
        $session->update(['risk_level' => 'emergency', 'requires_immediate_action' => true]);
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id,
            'alert_type' => 'safety_threat', 'trigger_reason' => 'Immediate threat', 'status' => 'referred']);
        config(['identity_vault.emergency_responder_ids' => []]);
        $url = route('identity.emergency', $session);
        $reason = ['reason' => 'Immediate threat to life requires emergency contact.'];

        // A Professional who is not on this referral cannot break the glass.
        $stranger = User::factory()->create(['role' => 'professional', 'is_active' => true]);
        PsychologyProfessional::create(['user_account_id' => $stranger->id, 'first_name' => 'Other', 'last_name' => 'Professional', 'email' => 'other@example.com']);
        $this->actingAs($stranger)->postJson($url, $reason)->assertForbidden();

        // The assigned Professional sees the emergency form and can open the identity, with no ID list needed.
        $this->actingAs($referral->professional->user)->get(route('professional.referral.show', $referral->id))->assertOk()->assertSee('Open emergency identity (audited)');
        $this->post($url, $reason)->assertOk()->assertSee('Private Test Name');
        $this->assertDatabaseHas('idv_release_records', ['release_reason' => 'life_threatening_emergency', 'released_to_user_id' => $referral->professional->user_account_id, 'reviewed_at' => null], 'identity_vault');

        // Once the emergency is over, the override closes again.
        $alert->update(['status' => 'resolved']);
        $this->get(route('professional.referral.show', $referral->id))->assertOk()->assertDontSee('Open emergency identity (audited)');
        $this->postJson($url, $reason)->assertForbidden();
    }

    /** An emergency identity read on the referral's session, coordinated by $coordinator (or another Adviser). */
    private function emergencyRead(Referral $referral, ?Adviser $coordinator = null): EmergencyAlert
    {
        $this->store($referral);
        $session = $referral->session;
        $session->update(['risk_level' => 'emergency', 'requires_immediate_action' => true]);
        $coordinator ??= Adviser::create(['user_account_id' => User::factory()->create(['role' => 'adviser'])->id,
            'first_name' => 'Coral', 'last_name' => 'Coordinator', 'email' => 'coral@example.com']);
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id, 'adviser_id' => $coordinator->id,
            'alert_type' => 'safety_threat', 'trigger_reason' => 'Immediate threat', 'status' => 'referred']);
        config(['identity_vault.emergency_responder_ids' => [$referral->professional->user_account_id]]);
        $this->actingAs($referral->professional->user)->post(route('identity.emergency', $session), ['reason' => 'Immediate threat to life requires emergency contact.'])->assertOk();

        return $alert;
    }

    public function test_an_adviser_who_is_not_the_coordinator_gets_a_statement_instead_of_a_403(): void
    {
        $referral = $this->referral();
        $this->emergencyRead($referral);
        $adviser = $referral->adviser->user;
        $page = route('adviser.referral.show', $referral->case_reference);

        $this->actingAs($adviser)->get($page)->assertOk()
            ->assertSee('Only the emergency coordinator for this case (Coral Coordinator) can record this review.')
            ->assertDontSee('Record access review');
        $this->from($page)
            ->post(route('identity.emergency-review', $referral->session), ['notes' => 'Reviewed the emergency access and it was justified.'])
            ->assertRedirect($page)
            ->assertSessionHas('error', \App\Http\Controllers\IdentityVaultController::REVIEW_NOT_ALLOWED);
        $this->assertNull(DB::connection('identity_vault')->table('idv_release_records')->value('reviewed_at'));
    }

    public function test_the_coordinator_records_the_review_and_short_notes_come_back_as_a_message(): void
    {
        $referral = $this->referral();
        $this->emergencyRead($referral, $referral->adviser);
        $page = route('adviser.referral.show', $referral->case_reference);

        $this->actingAs($referral->adviser->user)->get($page)->assertOk()->assertSee('Record access review');
        $this->from($page)->post(route('identity.emergency-review', $referral->session), ['notes' => 'Too short'])
            ->assertRedirect($page)->assertSessionHasErrors(['notes' => 'Write at least 20 characters for the access review.']);
        $this->from($page)->post(route('identity.emergency-review', $referral->session), ['notes' => 'Reviewed the emergency access and it was justified.'])
            ->assertRedirect($page)->assertSessionHas('success', 'Emergency access review recorded.');
        $this->assertNotNull(DB::connection('identity_vault')->table('idv_release_records')->value('reviewed_at'));

        $this->get($page)->assertOk()->assertSee('Nothing to review.')->assertDontSee('Record access review');
    }
}
