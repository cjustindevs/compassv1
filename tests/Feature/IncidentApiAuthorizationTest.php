<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\IncidentReport;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Incident actions are limited to the staff who handle the incident, and only while it is open. */
class IncidentApiAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    private function fixture(): array
    {
        $own = User::factory()->create(['role' => 'adviser']);
        $ownAdviser = Adviser::create(['user_account_id' => $own->id, 'first_name' => 'Own', 'last_name' => 'Adviser', 'email' => $own->email]);
        $outside = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $outside->id, 'first_name' => 'Outside', 'last_name' => 'Adviser', 'email' => $outside->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $ownAdviser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $hu->email]);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'Alias'.$su->id]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_status' => 'completed', 'start_time' => now()->subHour(), 'helper_accepted_at' => now()->subHour()]);
        $incident = IncidentReport::create(['session_id' => $session->id, 'user_account_id' => $hu->id, 'incident_category' => 'inappropriate_user_behavior',
            'description' => 'Synthetic incident report.', 'risk_level' => 'moderate', 'status' => 'open']);
        $moderator = User::factory()->create(['role' => 'moderator']);

        return compact('own', 'outside', 'hu', 'su', 'incident', 'moderator');
    }

    public function test_an_adviser_outside_the_supervision_chain_cannot_act_on_the_incident(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['outside'])->postJson(route('incidents.review', $f['incident']), ['comments' => 'Not mine'])->assertForbidden();
        $this->postJson(route('incidents.resolve', $f['incident']), ['resolution_summary' => 'Not mine'])->assertForbidden();
        $this->postJson(route('incidents.close', $f['incident']), ['closure_notes' => 'Not mine'])->assertForbidden();
        $this->postJson(route('incidents.escalate', $f['incident']), ['escalated_to' => $f['moderator']->id])->assertForbidden();
        $this->assertSame('open', $f['incident']->fresh()->status);

        $this->actingAs($f['own'])->postJson(route('incidents.review', $f['incident']), ['comments' => 'Reviewing'])->assertOk()->assertJsonPath('status', 'under_review');
        $this->actingAs($f['moderator'])->postJson(route('incidents.resolve', $f['incident']), ['resolution_summary' => 'Handled'])->assertOk()->assertJsonPath('status', 'resolved');
    }

    public function test_a_finished_incident_cannot_be_reviewed_resolved_or_closed_again(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['moderator'])->postJson(route('incidents.resolve', $f['incident']), ['resolution_summary' => 'Handled'])->assertOk();

        $this->postJson(route('incidents.resolve', $f['incident']), ['resolution_summary' => 'Again'])->assertStatus(409);
        $this->postJson(route('incidents.review', $f['incident']), ['comments' => 'Again'])->assertStatus(409);
        $this->postJson(route('incidents.close', $f['incident']), ['closure_notes' => 'Closing after resolution'])->assertOk()->assertJsonPath('status', 'closed');
        $this->postJson(route('incidents.close', $f['incident']), ['closure_notes' => 'Again'])->assertStatus(409);
        $this->assertSame('Handled', $f['incident']->fresh()->resolution_summary);
    }

    public function test_incidents_are_escalated_only_to_active_staff(): void
    {
        $f = $this->fixture();

        foreach ([$f['su'], $f['hu']] as $notStaff) {
            $this->actingAs($f['own'])->postJson(route('incidents.escalate', $f['incident']), ['escalated_to' => $notStaff->id, 'reason' => 'Wrong person'])
                ->assertUnprocessable()->assertJsonValidationErrors('escalated_to');
            $this->assertFalse(Notification::where('user_account_id', $notStaff->id)->where('title', 'Incident escalated')->exists());
        }
        $this->assertSame('open', $f['incident']->fresh()->status);

        $this->postJson(route('incidents.escalate', $f['incident']), ['escalated_to' => $f['moderator']->id, 'reason' => 'Needs coordination'])
            ->assertOk()->assertJsonPath('status', 'escalated');
        $this->assertTrue(Notification::where('user_account_id', $f['moderator']->id)->where('title', 'Incident escalated')->exists());
    }

    public function test_an_unknown_category_is_a_validation_error(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['moderator'])->postJson(route('incidents.store'), ['category' => 'made_up', 'description' => 'Synthetic report'])
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->postJson(route('incidents.store'), ['category' => 'inappropriate_user_behavior', 'description' => 'Synthetic report'])->assertCreated();
    }
}
