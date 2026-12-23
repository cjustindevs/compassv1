<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\AppointmentRequest;
use App\Models\ConsentRecord;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\ReferralMessage;
use App\Models\Session;
use App\Models\User;
use App\Services\AppointmentBooking;
use App\Services\ConsentService;
use App\Services\ReferralMessages;
use App\Services\SeekerNoAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Panel and client, Dec 23: booking from the Professional's hours, Professional and Seeker messages, and no-answer follow-up. */
class AfterReferralTest extends TestCase
{
    use RefreshDatabase;

    private User $professionalUser;
    private PsychologyProfessional $professional;
    private User $seekerUser;
    private User $adviserUser;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday morning in Manila, so the weekly hours give predictable times.
        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function referral(string $status = Referral::STATUS_ACCEPTED, array $hours = ['thu' => ['start' => '09:00', 'end' => '12:00']]): Referral
    {
        $this->professionalUser = User::factory()->create(['role' => 'professional', 'is_active' => true]);
        $this->professional = PsychologyProfessional::create(['user_account_id' => $this->professionalUser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes',
            'email' => $this->professionalUser->email, 'is_available' => true, 'weekly_availability' => $hours]);
        $this->adviserUser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $this->adviserUser->id, 'first_name' => 'Lea', 'last_name' => 'Cruz', 'email' => $this->adviserUser->email]);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'QuietRiver', 'age' => 20, 'gender' => 'female']);
        $session = Session::create(['seeker_id' => $seeker->id, 'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()]);
        $referral = Referral::create(['session_id' => $session->id, 'professional_id' => $this->professional->id, 'adviser_id' => $adviser->id, 'approved_at' => now(),
            'help_seeker_consent' => true, 'status' => $status, 'referral_reason' => 'Ongoing worry', 'referral_date' => now(), 'stage_started_at' => now()]);
        ConsentRecord::create(['seeker_id' => $seeker->id, 'referral_id' => $referral->id, 'document_type' => 'informed_consent', 'purpose' => 'referral',
            'version' => ConsentService::VERSION, 'decision' => 'accepted', 'consent_given' => true, 'consent_date' => now()]);

        return $referral;
    }

    private function seekerFor(Referral $referral): User
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Other'.$user->id, 'age' => 21, 'gender' => 'male']);
        $session = Session::create(['seeker_id' => $seeker->id, 'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()]);
        $other = $referral->replicate(['case_reference']);
        $other->session_id = $session->id;
        $other->save();
        ConsentRecord::create(['seeker_id' => $seeker->id, 'referral_id' => $other->id, 'document_type' => 'informed_consent', 'purpose' => 'referral',
            'version' => ConsentService::VERSION, 'decision' => 'accepted', 'consent_given' => true, 'consent_date' => now()]);
        $user->setRelation('otherReferral', $other);

        return $user;
    }

    public function test_open_times_come_from_weekly_hours_and_leave_out_booked_and_asked_times(): void
    {
        $referral = $this->referral();
        $booking = app(AppointmentBooking::class);
        $times = $booking->openSlots($referral)->map(fn ($s) => $s['starts_at']->format('D H:i'))->all();
        // Thursday 9-12 for two weeks: three one-hour blocks each.
        $this->assertSame(['Thu 09:00', 'Thu 10:00', 'Thu 11:00', 'Thu 09:00', 'Thu 10:00', 'Thu 11:00'], $times);

        ReferralAppointment::create(['referral_id' => $referral->id, 'professional_id' => $this->professional->id, 'created_by' => $this->professionalUser->id,
            'starts_at' => Carbon::parse('2026-12-24 09:30', 'Asia/Manila')->utc(), 'ends_at' => Carbon::parse('2026-12-24 10:30', 'Asia/Manila')->utc(),
            'meeting_format' => 'video', 'meeting_details' => 'Link', 'status' => 'scheduled']);
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 11:00'])->assertSessionHasNoErrors();

        $left = $booking->openSlots($referral->fresh())->map(fn ($s) => $s['starts_at']->format('m-d H:i'))->all();
        $this->assertSame(['12-31 09:00', '12-31 10:00', '12-31 11:00'], $left);
    }

    public function test_a_referral_has_one_waiting_request_and_the_first_request_for_a_time_wins(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00', 'seeker_note' => 'Mornings are best'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $request = AppointmentRequest::sole();
        $this->assertSame(AppointmentRequest::PENDING, $request->status);
        $this->assertSame('/professional/referral/'.$referral->id.'#booking-'.$referral->id, Notification::where('user_account_id', $this->professionalUser->id)->where('title', 'Appointment request')->value('link'));
        // Links fit the notifications table (255 characters) on PostgreSQL.
        $this->assertLessThanOrEqual(255, strlen(Notification::max('link') ?? ''));

        $this->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 10:00'])
            ->assertSessionHasErrors(['starts_at' => 'You already asked for Thu, Dec 24, 9:00 AM PHT. Wait for the Professional\'s answer, or cancel that request first.']);

        // A different Seeker of the same Professional cannot take the same time.
        $other = $this->seekerFor($referral);
        $this->actingAs($other)->post(route('seeker.booking.request', $other->otherReferral), ['starts_at' => '2026-12-24 09:00'])
            ->assertSessionHasErrors(['starts_at' => 'That time is no longer open. Choose another time.']);

        // Two requests at once: the unique key keeps the first.
        $this->expectException(\Illuminate\Database\QueryException::class);
        AppointmentRequest::create(['referral_id' => $other->otherReferral->id, 'professional_id' => $this->professional->id, 'starts_at' => $request->starts_at, 'ends_at' => $request->ends_at,
            'status' => AppointmentRequest::PENDING, 'active_referral_id' => $other->otherReferral->id, 'active_slot_key' => $request->active_slot_key]);
    }

    public function test_times_outside_the_schedule_cannot_be_asked_for(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 15:00'])
            ->assertSessionHasErrors(['starts_at' => 'That time is no longer open. Choose another time.']);
        $this->assertDatabaseCount('appointment_requests', 0);
    }

    public function test_approving_makes_the_appointment_and_declining_frees_the_time(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00']);
        $request = AppointmentRequest::sole();

        $this->actingAs($this->professionalUser)->post(route('professional.booking.decline', $request), ['decline_reason' => 'I have a clinic meeting then.'])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentRequest::DECLINED, $request->fresh()->status);
        $this->assertNull($request->fresh()->active_slot_key);
        $this->assertTrue(Notification::where('user_account_id', $this->seekerUser->id)->where('title', 'Choose another time')->exists());
        $this->post(route('professional.booking.approve', $request), ['meeting_format' => 'video', 'meeting_details' => 'Link'])
            ->assertSessionHasErrors(['request' => 'This request was already declined.']);

        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00'])->assertSessionHasNoErrors();
        $second = AppointmentRequest::latest('id')->first();
        $this->actingAs($this->professionalUser)->post(route('professional.booking.approve', $second), ['meeting_format' => 'video', 'meeting_details' => 'Join with the link sent by email.'])
            ->assertRedirectContains('/professional/case/')->assertRedirectContains('#booking-'.$referral->id)->assertSessionHasNoErrors();
        $appointment = ReferralAppointment::sole();
        $this->assertSame('scheduled', $appointment->status);
        $this->assertTrue($appointment->starts_at->equalTo(Carbon::parse('2026-12-24 09:00', 'Asia/Manila')));
        $this->assertSame($appointment->id, $second->fresh()->appointment_id);
        $this->assertTrue(Notification::where('user_account_id', $this->seekerUser->id)->where('title', 'Appointment approved')->exists());
        $this->assertNotContains('12-24 09:00', app(AppointmentBooking::class)->openSlots($referral->fresh())->map(fn ($s) => $s['starts_at']->format('m-d H:i'))->all());
    }

    public function test_only_the_referral_professional_answers_and_only_its_seeker_cancels(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00']);
        $request = AppointmentRequest::sole();
        $stranger = User::factory()->create(['role' => 'professional', 'is_active' => true]);
        PsychologyProfessional::create(['user_account_id' => $stranger->id, 'first_name' => 'Other', 'last_name' => 'Pro', 'email' => $stranger->email]);
        $this->actingAs($stranger)->post(route('professional.booking.approve', $request), ['meeting_format' => 'video', 'meeting_details' => 'x'])->assertForbidden();
        $other = $this->seekerFor($referral);
        $this->actingAs($other)->post(route('seeker.booking.cancel', $request))->assertForbidden();

        $this->actingAs($this->seekerUser)->post(route('seeker.booking.cancel', $request))->assertSessionHasNoErrors();
        $this->assertSame(AppointmentRequest::CANCELLED, $request->fresh()->status);
        $this->post(route('seeker.booking.cancel', $request))->assertSessionHasErrors(['starts_at' => 'This request was already answered. Refresh the page.']);
    }

    public function test_unanswered_requests_expire_when_their_time_passes(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 09:00']);
        Carbon::setTestNow(Carbon::parse('2026-12-24 09:05', 'Asia/Manila'));
        $this->assertSame(1, app(AppointmentBooking::class)->expire());
        $this->assertSame(AppointmentRequest::CANCELLED, AppointmentRequest::sole()->status);
        $this->assertNull(AppointmentRequest::sole()->active_referral_id);
    }

    public function test_the_seeker_page_lists_open_times_and_the_professional_page_shows_the_request(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->get(route('seeker.referrals'))->assertOk()
            ->assertSee('Ask for this time')->assertSee('value="2026-12-24 09:00"', false);
        $this->post(route('seeker.booking.request', $referral), ['starts_at' => '2026-12-24 10:00']);
        $this->get(route('seeker.referrals'))->assertSee('Thu, Dec 24, 10:00 AM PHT')->assertSee('Cancel this request');
        $this->actingAs($this->professionalUser)->get(route('professional.cases.show', $referral->case_reference))->assertOk()
            ->assertSee('Thu, Dec 24, 10:00 AM PHT')->assertSee('Approve')->assertSee('Decline');
    }

    public function test_messages_are_only_for_the_professional_and_the_seeker_and_are_encrypted(): void
    {
        $referral = $this->referral();
        $this->actingAs($this->seekerUser)->post(route('referral.messages.send', $referral), ['body' => 'Can we talk about my sleep?'])->assertSessionHasNoErrors();
        $message = ReferralMessage::sole();
        $this->assertSame('seeker', $message->sender_role);
        $this->assertNotSame('Can we talk about my sleep?', DB::table('referral_messages')->value('body'));
        $this->assertTrue(Notification::where('user_account_id', $this->professionalUser->id)->where('title', 'New message from the Seeker')
            ->where('message', 'Open the referral to read it.')->exists());

        $this->actingAs($this->professionalUser)->get(route('professional.cases.show', $referral->case_reference))->assertSee('Can we talk about my sleep?');
        $this->assertNotNull($message->fresh()->read_at);
        $this->post(route('referral.messages.send', $referral), ['body' => 'Yes, at our next meeting.'])->assertSessionHasNoErrors();
        $this->actingAs($this->seekerUser)->get(route('seeker.referrals'))->assertSee('Yes, at our next meeting.');

        // The Adviser follows progress but does not read the messages.
        $this->actingAs($this->adviserUser)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertDontSee('Can we talk about my sleep?')->assertDontSee('Yes, at our next meeting.');
        $this->post(route('referral.messages.send', $referral), ['body' => 'Hello'])->assertForbidden();
        $other = $this->seekerFor($referral);
        $this->actingAs($other)->post(route('referral.messages.send', $referral), ['body' => 'Hello'])->assertForbidden();
        $this->assertSame(2, ReferralMessage::count());
    }

    public function test_messages_close_when_the_referral_is_not_active(): void
    {
        $referral = $this->referral(Referral::STATUS_COMPLETED);
        $this->actingAs($this->seekerUser)->post(route('referral.messages.send', $referral), ['body' => 'Hello'])
            ->assertSessionHasErrors(['body' => 'Messages are closed for this referral.']);
    }

    public function test_presence_and_last_seen(): void
    {
        $this->referral();
        $this->assertSame('Not seen yet', ReferralMessages::presence($this->seekerUser));
        $this->actingAs($this->seekerUser)->get(route('seeker.referrals'))->assertOk();
        $this->assertSame('Online now', ReferralMessages::presence($this->seekerUser->fresh()));
        Carbon::setTestNow(now()->addMinutes(30));
        $this->assertSame('Last seen Dec 23, 8:00 AM PHT', ReferralMessages::presence($this->seekerUser->fresh()));
    }

    public function test_a_seeker_who_does_not_answer_is_reminded_daily_then_the_adviser_is_told(): void
    {
        $referral = $this->referral();
        ReferralMessage::create(['referral_id' => $referral->id, 'sender_user_id' => $this->professionalUser->id, 'sender_role' => 'professional', 'body' => 'How are you this week?']);
        $service = app(SeekerNoAnswer::class);
        $limit = $service->limitDays();

        $this->assertSame(['reminded' => 0, 'returned' => 0], $service->run());
        Carbon::setTestNow(now()->addDay()->addMinute());
        $this->assertSame(['reminded' => 1, 'returned' => 0], $service->run());
        $this->assertSame(['reminded' => 0, 'returned' => 0], $service->run(), 'Once a day only.');
        $this->assertTrue(Notification::where('user_account_id', $this->seekerUser->id)->where('title', 'Your Professional is waiting for your reply')->exists());

        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00', 'Asia/Manila')->addDays($limit)->addMinute());
        $this->assertSame(1, $service->run()['returned']);
        $this->assertNotNull($referral->fresh()->seeker_no_answer_at);
        $this->assertTrue(Notification::where('user_account_id', $this->adviserUser->id)->where('title', 'No answer from the Seeker')->exists());
        $this->assertTrue(Notification::where('user_account_id', $this->seekerUser->id)->where('title', 'Your Adviser will follow up')->exists());
        $this->assertSame(0, $service->run()['returned'], 'Returned only once.');

        $this->actingAs($this->adviserUser)->get(route('adviser.referral.show', $referral->case_reference))->assertSee('No answer from the Seeker')->assertSee('Keep waiting');
        $this->post(route('adviser.referral.keep-waiting', $referral))->assertSessionHasNoErrors();
        $this->assertNull($referral->fresh()->seeker_no_answer_at);
        $this->assertSame(0, $service->run()['returned'], 'The clock starts again.');

        // The Seeker answering ends the wait.
        $this->actingAs($this->seekerUser)->post(route('referral.messages.send', $referral), ['body' => 'Sorry, I was busy.']);
        $this->assertNull($service->waitingSince($referral->fresh()));
    }

    public function test_waiting_for_consent_counts_from_the_stage_start(): void
    {
        $referral = $this->referral(Referral::STATUS_CONSENT_REQUESTED);
        $this->assertTrue($referral->stage_started_at->equalTo(app(SeekerNoAnswer::class)->waitingSince($referral)));
        Carbon::setTestNow(now()->addDay()->addMinute());
        app(SeekerNoAnswer::class)->run();
        $this->assertTrue(Notification::where('user_account_id', $this->seekerUser->id)->where('title', 'Your referral needs your answer')->exists());
    }

    public function test_notes_shared_with_the_adviser_show_in_case_progress_and_others_do_not(): void
    {
        $referral = $this->referral(Referral::STATUS_IN_PROGRESS);
        $this->actingAs($this->professionalUser)->post(route('professional.cases.notes', $referral->id), [
            'intervention_type' => 'individual_therapy', 'notes' => 'Shared progress: sleeping better.', 'shared_with_adviser' => '1'])->assertSessionHasNoErrors();
        $this->post(route('professional.cases.notes', $referral->id), [
            'intervention_type' => 'individual_therapy', 'notes' => 'Private clinical detail.'])->assertSessionHasNoErrors();
        $this->assertSame([true, false], ProfessionalNote::orderBy('id')->pluck('shared_with_adviser')->all());

        $this->actingAs($this->adviserUser)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSee('Case progress')->assertSee('Notes the Professional shared')->assertSee('Shared progress: sleeping better.')->assertDontSee('Private clinical detail.');
    }

    public function test_the_note_form_has_no_separate_follow_up_date(): void
    {
        $referral = $this->referral(Referral::STATUS_IN_PROGRESS);
        $this->actingAs($this->professionalUser)->get(route('professional.cases.show', $referral->case_reference))->assertOk()
            ->assertDontSee('name="follow_up_date"', false)->assertSee('name="shared_with_adviser"', false);
    }
}
