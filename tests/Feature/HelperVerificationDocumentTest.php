<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** An Adviser can attach the Helper's certificate (image or PDF); it is stored encrypted and opened only by the supervising Adviser. */
class HelperVerificationDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.helper_documents_disk' => 'local']);
        Storage::fake('local');
    }

    private function adviser(string $first = 'Ana'): User
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Adviser', 'email' => $user->email]);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'New', 'last_name' => 'Helper', 'email' => 'cert.helper@school.edu', 'student_id' => '2023-0042',
            'currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1',
            'qualification_evidence' => 'Training certificate PS-18 checked against the attendance sheet.',
        ], $overrides);
    }

    public function test_certificate_is_stored_encrypted_and_only_the_supervising_adviser_can_open_it(): void
    {
        $adviser = $this->adviser();
        $image = UploadedFile::fake()->image('training certificate.png', 400, 300);
        $raw = file_get_contents($image->getRealPath());

        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload(['verification_document' => $image]))->assertSessionHasNoErrors();
        $helper = Helper::where('email', 'cert.helper@school.edu')->firstOrFail();
        $this->assertSame('training certificate.png', $helper->verification_document_name);
        $this->assertSame('image/png', $helper->verification_document_mime);
        // What is on disk is not the image itself.
        $this->assertStringNotContainsString(substr($raw, 0, 16), Storage::disk('local')->get($helper->verification_document_path));

        $this->get(route('adviser.helper.show', $helper->id))->assertOk()->assertSee('Certificate on file:')->assertSee(route('adviser.helper.verification-document', $helper->id), false);
        $view = $this->get(route('adviser.helper.verification-document', $helper->id))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($raw, $view->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_verification_document_viewed', 'target_id' => $helper->id]);

        // Another Adviser, a Moderator and the Helper cannot open it.
        $this->actingAs($this->adviser('Other'))->get(route('adviser.helper.verification-document', $helper->id))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'moderator', 'is_active' => true]))->get(route('adviser.helper.verification-document', $helper->id))->assertRoleBlocked();
        $this->actingAs($helper->user)->get(route('adviser.helper.verification-document', $helper->id))->assertRoleBlocked();
    }

    public function test_the_certificate_is_required_and_wrong_or_large_files_are_refused(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload())
            ->assertSessionHasErrors(['verification_document' => 'Upload the Helper\'s certificate.']);
        $this->post(route('adviser.helpers.store'), $this->payload(['verification_document' => UploadedFile::fake()->create('setup.exe', 20, 'application/x-msdownload')]))
            ->assertSessionHasErrors(['verification_document' => 'Upload a JPG, PNG or WebP image, or a PDF.']);
        $this->post(route('adviser.helpers.store'), $this->payload(['verification_document' => UploadedFile::fake()->create('scan.pdf', 6000, 'application/pdf')]))
            ->assertSessionHasErrors(['verification_document' => 'The certificate must be 5 MB or smaller.']);
        $this->assertSame(0, Helper::count());

        // The class schedule is optional.
        $this->post(route('adviser.helpers.store'), $this->payload(['verification_document' => UploadedFile::fake()->image('cert.png')]))->assertSessionHasNoErrors();
        $helper = Helper::firstOrFail();
        $this->assertNull($helper->schedule_document_path);
        $this->get(route('adviser.helper.schedule-document', $helper->id))->assertNotFound();
        $this->get(route('adviser.helpers'))->assertSee('name="verification_document" required', false)->assertSee('name="schedule_document"', false)
            ->assertSee('enctype="multipart/form-data"', false);
    }

    public function test_a_class_schedule_can_be_added_and_only_the_supervising_adviser_can_open_it(): void
    {
        $adviser = $this->adviser();
        $schedule = UploadedFile::fake()->image('class schedule.png', 400, 300);
        $raw = file_get_contents($schedule->getRealPath());
        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload(['verification_document' => UploadedFile::fake()->image('cert.png'),
            'schedule_document' => $schedule]))->assertSessionHasNoErrors();
        $helper = Helper::firstOrFail();
        $this->assertSame('class schedule.png', $helper->schedule_document_name);
        $this->assertNotSame($helper->verification_document_path, $helper->schedule_document_path);

        $this->get(route('adviser.helper.show', $helper->id))->assertOk()->assertSee('Class schedule on file:');
        $this->assertSame($raw, $this->get(route('adviser.helper.schedule-document', $helper->id))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_schedule_document_viewed', 'target_id' => $helper->id]);
        $this->actingAs($this->adviser('Other'))->get(route('adviser.helper.schedule-document', $helper->id))->assertForbidden();

        // Re-verifying does not ask for the certificate again once one is on file.
        $this->actingAs($adviser)->post(route('adviser.helper.verify', $helper->id), ['currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1',
            'qualification_evidence' => 'Checked again for the new term.'])->assertSessionHasNoErrors();
    }

    public function test_updating_verification_replaces_the_certificate_and_removes_the_old_file(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.helpers.store'), $this->payload(['verification_document' => UploadedFile::fake()->image('first.jpg')]))->assertSessionHasNoErrors();
        $helper = Helper::firstOrFail();
        $old = $helper->verification_document_path;

        $this->post(route('adviser.helper.verify', $helper->id), ['currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1',
            'qualification_evidence' => 'Renewed certificate for this term.', 'verification_document' => UploadedFile::fake()->createWithContent('renewed.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")])
            ->assertSessionHasNoErrors();
        $helper->refresh();
        $this->assertSame('renewed.pdf', $helper->verification_document_name);
        $this->assertNotSame($old, $helper->verification_document_path);
        Storage::disk('local')->assertMissing($old);
        $this->get(route('adviser.helper.verification-document', $helper->id))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_certificates_go_to_the_cloudflare_r2_bucket_whenever_it_is_configured(): void
    {
        // Nothing set and no bucket: the recordings disk (local in development).
        config(['filesystems.helper_documents_disk' => null, 'filesystems.disks.s3.bucket' => null, 'filesystems.disks.s3.key' => null, 'voice.recording.disk' => 'local']);
        $this->assertSame('local', \App\Services\HelperVerificationDocuments::diskName());

        // The R2 bucket is configured (as on Render): certificates go there even if RECORDING_DISK was left as local.
        config(['filesystems.disks.s3.bucket' => 'compass-private', 'filesystems.disks.s3.key' => 'test-key']);
        $this->assertSame('s3', \App\Services\HelperVerificationDocuments::diskName());

        // An explicit HELPER_DOCUMENT_DISK still wins.
        config(['filesystems.helper_documents_disk' => 'local']);
        $this->assertSame('local', \App\Services\HelperVerificationDocuments::diskName());
    }
}
