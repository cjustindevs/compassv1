<?php

namespace Tests\Feature;

use App\Models\AppointmentRequest;
use App\Models\ConsentRecord;
use App\Models\HelpSeeker;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\Session;
use App\Models\User;
use App\Services\ConsentService;
use App\Support\RaceMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Panel, Dec 23: what happens when two people act at once, or someone acts on a page that is out of date.
 * The first action stands and the second person gets a plain message, never an error page.
 * The other cases are covered where each feature is tested; docs/TWO_PEOPLE_AT_ONCE.md lists them all.
 */
class RaceConditionTest extends TestCase
{
    use RefreshDatabase;

    private User $professionalUser;
    private User $seekerUser;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function referral(string $status = Referral::STATUS_ACCEPTED): Referral
    {
        $this->professionalUser = User::factory()->create(['role' => 'professional', 'is_active' => true]);
        $professional = PsychologyProfessional::create(['user_account_id' => $this->professionalUser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes',
            'email' => $this->professionalUser->email, 'is_available' => true, 'weekly_availability' => ['thu' => ['start' => '09:00', 'end' => '12:00']]]);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'QuietRiver', 'age' => 20, 'gender' => 'female']);
        $session = Session::create(['seeker_id' => $seeker->id, 'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()]);
        $referral = Referral::create(['session_id' => $session->id, 'professional_id' => $professional->id, 'approved_at' => now(), 'help_seeker_consent' => true,
            'status' => $status, 'referral_reason' => 'Ongoing worry', 'referral_date' => now()]);
        ConsentRecord::create(['seeker_id' => $seeker->id, 'referral_id' => $referral->id, 'document_type' => 'informed_consent', 'purpose' => 'referral',
            'version' => ConsentService::VERSION, 'decision' => 'accepted', 'consent_given' => true, 'consent_date' => now()]);

        return $referral;
    }

    private function appointment(): array
    {
        return ['starts_at' => '2026-12-26T10:00', 'ends_at' => '2026-12-26T11:00', 'meeting_format' => 'video', 'meeting_details' => 'Join with the link sent by email.'];
    }

    public function test_scheduling_on_an_outdated_page_goes_back_with_a_plain_message_and_api_calls_still_get_409(): void
    {
        $referral = $this->referral();
        $page = route('professional.referral.show', $referral);
        // The Seeker withdrew consent after the Professional opened the page.
        $referral->update(['help_seeker_consent' => false]);

        $this->actingAs($this->professionalUser)->from($page)->post(route('professional.referral.appointment', $referral), $this->appointment())
            ->assertRedirect($page)->assertSessionHasErrors(['appointment' => 'This referral can no longer be scheduled. Refresh the page to see its current status.'])
            ->assertSessionHasInput('meeting_details');
        $this->postJson(route('professional.referral.appointment', $referral), $this->appointment())->assertStatus(409);
        $this->assertDatabaseCount('referral_appointments', 0);
    }

    public function test_a_409_without_its_own_words_gets_the_general_plain_message(): void
    {
        \Illuminate\Support\Facades\Route::post('/__race-probe', fn () => abort(409))->middleware('web');
        $this->from('/')->post('/__race-probe')->assertRedirect('/')->assertSessionHas('error', RaceMessages::CHANGED);
    }

    public function test_a_professional_who_accepts_twice_is_told_the_case_is_already_open(): void
    {
        $referral = $this->referral(Referral::STATUS_PENDING_PROFESSIONAL);
        $this->actingAs($this->professionalUser)->post(route('professional.referral.accept', $referral->id), $this->appointment())->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);

        // The second tab, or a double click.
        $this->post(route('professional.referral.accept', $referral->id), $this->appointment())
            ->assertRedirect(route('professional.referral.show', $referral->id))->assertSessionHas('info', 'You already accepted this referral. Its case is open.');
        $this->assertSame(1, ReferralAppointment::count());
    }

    public function test_the_seeker_cancelling_and_the_professional_approving_at_once_keep_only_the_first_answer(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00'])->assertSessionHasNoErrors();
        $request = AppointmentRequest::sole();

        // The Professional approves first; the Seeker's cancel arrives from an older page.
        $this->actingAs($this->professionalUser)->post(route('professional.booking.approve', $request), ['meeting_format' => 'video', 'meeting_details' => 'Link by email.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.cancel', $request))
            ->assertSessionHasErrors(['starts_at' => 'This request was already answered. Refresh the page.']);
        $this->assertSame(AppointmentRequest::APPROVED, $request->fresh()->status);
        $this->assertSame(1, ReferralAppointment::where('status', 'scheduled')->count());

        // The other way round: the Seeker cancels first and the Professional's answer comes late.
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-31 10:00'])->assertSessionHasNoErrors();
        $second = AppointmentRequest::latest('id')->first();
        $this->post(route('seeker.booking.cancel', $second))->assertSessionHasNoErrors();
        $this->actingAs($this->professionalUser)->post(route('professional.booking.decline', $second), ['decline_reason' => 'I am away that day.'])
            ->assertSessionHasErrors(['request' => 'This request was already cancelled.']);
    }
}
