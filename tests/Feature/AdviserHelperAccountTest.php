<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA round 2: Advisers create their own Helpers with recorded proof of eligibility. */
class AdviserHelperAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.helper_documents_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    private function adviser(): User
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ana', 'last_name' => 'Adviser', 'email' => $user->email]);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'New', 'last_name' => 'Helper', 'email' => 'new.helper@school.edu', 'student_id' => '2023-0001',
            'currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1',
            'qualification_evidence' => 'Student ID 2023-0001 checked with the registrar; training certificate PS-18.',
            'verification_document' => \Illuminate\Http\UploadedFile::fake()->image('certificate.png'),
        ], $overrides);
    }

    public function test_add_a_helper_marks_required_fields_and_waits_for_a_complete_form(): void
    {
        $html = $this->actingAs($this->adviser())->get(route('adviser.helpers'))->assertOk()->getContent();
        $dialog = substr($html, strpos($html, 'id="addHelperDialog"'));
        $dialog = substr($dialog, 0, strpos($dialog, '</dialog>'));
        // QA wording: the evidence box is "Verification Details".
        $this->assertStringContainsString('Verification Details', $dialog);
        $this->assertStringNotContainsString('What did you check?', $dialog);
        // Every required field is marked, and the main button starts disabled until the form is complete.
        $this->assertSame(6, substr_count($dialog, 'class="people-required"'));
        $this->assertMatchesRegularExpression('/<button type="submit" class="btn-primary" data-people-submit disabled>Create Helper account<\/button>/', $dialog);
        $this->assertStringContainsString('data-people-form', $dialog);
        // The body scrolls and the footer stays in place.
        $this->assertStringContainsString('class="workflow-dialog__body people-dialog__body"', $dialog);
    }

    public function test_adviser_creates_a_verified_helper_linked_to_them_and_the_helper_is_notified(): void
    {
        $adviserUser = $this->adviser();
        // The form is a dialog on Manage Helpers; the old link opens it there.
        $this->actingAs($adviserUser)->get(route('adviser.helpers.create'))->assertRedirect(route('adviser.helpers', ['add' => 'helper']));
        $this->get(route('adviser.helpers'))->assertOk()->assertSee('id="addHelperDialog"', false)->assertSee('Proof of eligibility');

        $response = $this->post(route('adviser.helpers.store'), $this->payload());
        $response->assertSessionHasNoErrors();
        $helper = Helper::where('email', 'new.helper@school.edu')->firstOrFail();
        $response->assertRedirect(route('adviser.helper.show', $helper->id));

        $this->assertSame($adviserUser->adviser->id, $helper->adviser_id);
        $this->assertSame('verified', $helper->verification_status);
        $this->assertTrue((bool) $helper->training_verified);
        $this->assertSame($adviserUser->id, (int) $helper->verified_by);
        $this->assertSame('helper', $helper->user->role);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'Welcome to COMPASS']);
        $this->get(route('adviser.helper.show', $helper->id))->assertOk()->assertSee('Eligibility check')->assertSee('Verified and training approved');
    }

    public function test_every_proof_item_is_required(): void
    {
        $this->actingAs($this->adviser())
            ->post(route('adviser.helpers.store'), $this->payload(['training_completed' => null, 'qualification_evidence' => '']))
            ->assertSessionHasErrors(['training_completed', 'qualification_evidence']);
        $this->assertDatabaseMissing('helpers', ['email' => 'new.helper@school.edu']);
    }

    public function test_existing_emails_are_rejected_and_other_roles_cannot_create_helpers(): void
    {
        User::factory()->create(['email' => 'taken@school.edu']);
        $this->actingAs($this->adviser())->post(route('adviser.helpers.store'), $this->payload(['email' => 'taken@school.edu']))->assertSessionHasErrors('email');

        $helperUser = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $this->actingAs($helperUser)->get(route('adviser.helpers.create'))->assertRoleBlocked();
    }

    public function test_a_helper_with_the_same_name_is_refused(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload(['first_name' => 'new', 'last_name' => ' Helper ',
            'email' => 'other.helper@school.edu', 'student_id' => '2023-0002', 'verification_document' => \Illuminate\Http\UploadedFile::fake()->image('c2.png')]))
            ->assertSessionHasErrors(['first_name' => 'A Helper named New Helper already exists. Check your Helpers before adding them again.']);
        $this->assertSame(1, \App\Models\Helper::count());
    }
}
