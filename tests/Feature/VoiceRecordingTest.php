<?php

namespace Tests\Feature;

use App\Events\{SessionEnded, VoiceSignal};
use App\Models\{Adviser, HelpSeeker, Helper, Session, User, VoiceRecording, VoiceTurnCredential};
use App\Services\{ConsentService, DataRetention, SystemHealthMonitor, VoiceRecordingCipher, VoiceRecordingService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Event, Storage};
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Voice calls are recorded (Privacy Notice, Appendix Q): consent, encrypted pieces, Adviser review, retention. */
class VoiceRecordingTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIO = "\x1A\x45\xDF\xA3 webm opus audio piece";

    /** @return array{0: User, 1: User, 2: Session, 3: User} seeker, helper, session, adviser */
    private function room(bool $seekerRecording = true, bool $helperAgreed = true): array
    {
        $this->withoutVite();
        Storage::fake('local');
        config(['voice.enabled' => true, 'voice.metered_domain' => 'compass-test.metered.live', 'voice.metered_secret' => 'private-master-secret',
            'voice.recording.disk' => 'local', 'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'public-app-key',
            'broadcasting.connections.reverb.secret' => 'private-app-secret', 'broadcasting.connections.reverb.app_id' => 'compass-test']);
        Event::fake([VoiceSignal::class, SessionEnded::class]);
        $adviserUser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $adviserUser->email]);
        $seeker = User::factory()->create(['role' => 'seeker']);
        $profile = HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'QuietOwl7']);
        $helperUser = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'adviser_id' => $adviser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $helperUser->email, 'status' => 'busy']);
        $session = Session::create(['seeker_id' => $profile->id, 'helper_id' => $helper->id, 'session_type' => 'voice', 'session_status' => 'active',
            'workflow_state' => 'session_active', 'helper_accepted_at' => now()->subMinute(), 'start_time' => now()->subMinute(),
            'reference_number' => 'CMP-REC-0001', 'helper_recording_consent_at' => $helperAgreed ? now() : null]);
        $this->actingAs($seeker);
        $purposes = ['privacy_policy', 'informed_consent', 'voice_participation', 'voice_supervision'];
        if ($seekerRecording) $purposes[] = 'voice_recording';
        foreach ($purposes as $purpose) {
            app(ConsentService::class)->decide($seeker, $purpose, 'accepted', in_array($purpose, ['privacy_policy', 'informed_consent'], true) ? null : $session->id);
        }
        VoiceTurnCredential::create(['payload' => [['urls' => 'turn:relay.metered.ca:443?transport=tcp', 'username' => 'temporary-user', 'credential' => 'temporary-password']],
            'ready_at' => now()->subMinute(), 'expires_at' => now()->addHours(2)]);

        return [$seeker, $helperUser, $session, $adviserUser];
    }

    private function connectedCall(User $seeker, User $helper, Session $session): string
    {
        $call = $this->actingAs($seeker)->postJson(route('voice.start', $session))->assertOk()->json('call.id');
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'accept'])->assertOk();
        $this->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'connected'])->assertOk();

        return $call;
    }

    private function upload(User $user, Session $session, string $recording, int $seq, string $bytes = self::AUDIO): TestResponse
    {
        $this->actingAs($user);

        return $this->call('POST', route('voice.recording.chunk', [$session, $recording, $seq]), [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes);
    }

    private function recordedCall(): array
    {
        [$seeker, $helper, $session, $adviser] = $this->room();
        $call = $this->connectedCall($seeker, $helper, $session);
        $id = $this->actingAs($helper)->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'mime' => 'audio/webm;codecs=opus'])
            ->assertOk()->assertJsonPath('segment', 1)->assertJsonPath('chunk_seconds', 10)->json('recording_id');
        $this->upload($helper, $session, $id, 0, 'first-piece|')->assertOk();
        $this->upload($helper, $session, $id, 1, 'second-piece')->assertOk();

        return [$seeker, $helper, $session, $adviser, $call, $id];
    }

    public function test_voice_needs_the_seekers_recording_consent(): void
    {
        [$seeker, $helper, $session] = $this->room(false);
        $this->actingAs($seeker)->postJson(route('voice.start', $session))->assertStatus(409)
            ->assertJsonPath('message', 'Voice calls are recorded, so recording consent is required.');
        $this->getJson(route('voice.state', $session))->assertOk()->assertJsonPath('voice_consent_required', true);
        $this->postJson(route('voice.consent', $session), ['voice_participation' => true])->assertUnprocessable()->assertJsonValidationErrors('voice_recording');
        $this->postJson(route('voice.consent', $session), ['voice_participation' => true, 'voice_recording' => true])->assertOk();
        $this->assertDatabaseHas('consent_records', ['session_id' => $session->id, 'purpose' => 'voice_recording', 'decision' => 'accepted']);
        $this->assertTrue($session->fresh()->voice_recording_consent);
        $this->postJson(route('voice.start', $session))->assertOk();
    }

    public function test_the_consent_scope_fits_its_database_column(): void
    {
        // consent_records.scope is varchar(100); PostgreSQL rejects longer text (SQLite does not check).
        $this->assertLessThanOrEqual(100, mb_strlen(VoiceRecordingService::SEEKER_SCOPE));
        $this->assertLessThanOrEqual(100, mb_strlen(\App\Services\VoiceSupervisionService::SCOPE));
    }

    public function test_the_helper_agrees_once_before_calling_or_answering(): void
    {
        [$seeker, $helper, $session] = $this->room(true, false);
        $this->actingAs($helper)->getJson(route('voice.state', $session))->assertOk()
            ->assertJsonPath('recording.required', true)->assertJsonPath('recording.agreement_required', true)->assertJsonPath('recording.record', false);
        $this->postJson(route('voice.start', $session))->assertStatus(409)->assertJsonPath('message', 'Agree that this call is recorded before you call.');
        $call = $this->actingAs($seeker)->postJson(route('voice.start', $session))->assertOk()->json('call.id');
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'accept'])->assertStatus(409);

        $this->actingAs($seeker)->postJson(route('voice.recording.consent', $session), ['agree' => true])->assertForbidden();
        $this->actingAs($helper)->postJson(route('voice.recording.consent', $session), [])->assertUnprocessable();
        $this->postJson(route('voice.recording.consent', $session), ['agree' => true])->assertOk();
        $this->postJson(route('voice.recording.consent', $session), ['agree' => true])->assertOk();
        $this->assertNotNull($session->fresh()->helper_recording_consent_at);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'helper_recording_consent')->count());
        $this->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'accept'])->assertOk();
        $this->getJson(route('voice.state', $session))->assertJsonPath('recording.agreement_required', false)->assertJsonPath('recording.record', true);
        // The Seeker's state never asks them to record.
        $this->actingAs($seeker)->getJson(route('voice.state', $session))->assertJsonPath('recording.record', false);
    }

    public function test_the_helpers_pieces_are_stored_encrypted_in_order_and_only_once(): void
    {
        [$seeker, $helper, $session, , $call, $id] = $this->recordedCall();
        $recording = VoiceRecording::findOrFail($id);
        $this->assertSame('recording', $recording->status);
        $this->assertSame(2, $recording->chunk_count);
        $stored = Storage::disk('local')->get($recording->chunkPath(0));
        $this->assertStringStartsWith('CVR1', $stored);
        $this->assertStringNotContainsString('first-piece', $stored);
        $this->assertSame('first-piece|', app(VoiceRecordingCipher::class)->decrypt($stored, $id.':0'));
        // A piece cannot be moved to another place in the recording.
        $this->expectExceptionOnDecrypt($stored, $id.':1');

        $this->upload($helper, $session, $id, 1, 'second-piece')->assertOk();
        $this->assertSame(2, $recording->fresh()->chunk_count);
        $this->assertSame('first-piece|second-piece', implode('', iterator_to_array(app(VoiceRecordingService::class)->stream($recording->fresh()), false)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'voice_recording_started', 'target_id' => $session->id]);

        // Only the Helper who started it uploads; empty or oversized pieces are refused.
        $this->upload($seeker, $session, $id, 2)->assertForbidden();
        $this->upload($helper, $session, $id, 2, '')->assertUnprocessable();
        config(['voice.recording.max_chunk_kb' => 1]);
        $this->upload($helper, $session, $id, 2, str_repeat('a', 1025))->assertUnprocessable();
        $this->actingAs($seeker)->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'mime' => 'audio/webm'])->assertForbidden();
        $this->actingAs($helper)->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'mime' => 'video/mp4'])->assertUnprocessable();
    }

    public function test_late_pieces_are_accepted_briefly_after_the_call_ends(): void
    {
        [, $helper, $session, , $call, $id] = $this->recordedCall();
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'leave'])->assertOk();
        $this->assertSame('complete', VoiceRecording::findOrFail($id)->status);
        $this->upload($helper, $session, $id, 2, 'last-piece')->assertOk();
        $this->actingAs($helper)->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'mime' => 'audio/webm'])->assertStatus(409);
        $this->travel(3)->minutes();
        $this->upload($helper, $session, $id, 3, 'too-late')->assertStatus(409);
        $this->assertSame(3, VoiceRecording::findOrFail($id)->chunk_count);
    }

    public function test_no_recording_without_both_consents_and_failures_are_logged(): void
    {
        [$seeker, $helper, $session] = $this->room();
        $call = $this->connectedCall($seeker, $helper, $session);
        $this->actingAs($helper)->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'unavailable' => 'MediaRecorder is not supported'])
            ->assertOk()->assertJsonPath('recorded', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'voice_recording_unavailable', 'target_id' => $session->id]);
        $session->update(['helper_recording_consent_at' => null]);
        $this->postJson(route('voice.recording.start', $session), ['call_id' => $call, 'mime' => 'audio/webm'])->assertStatus(409);
        $this->assertDatabaseCount('voice_recordings', 0);
    }

    public function test_the_supervising_adviser_plays_recordings_of_completed_sessions_with_a_purpose(): void
    {
        [, $helper, $session, $adviser, $call, $id] = $this->recordedCall();
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'leave'])->assertOk();
        $form = ['purpose' => 'competency_assessment', 'reason' => 'Reviewing how the Helper opened the call.'];

        // Not while the session is still active.
        $this->actingAs($adviser)->post(route('adviser.recording.access', $session->id), $form)->assertForbidden();
        $session->update(['session_status' => Session::STATUS_COMPLETED]);
        $this->get(route('adviser.recording.audio', [$session->id, $id]))->assertForbidden();
        $this->post(route('adviser.recording.access', $session->id), ['purpose' => 'curiosity', 'reason' => 'short'])->assertSessionHasErrors(['purpose', 'reason']);

        $page = $this->post(route('adviser.recording.access', $session->id), $form)->assertOk()->getContent();
        $this->assertStringContainsString(route('adviser.recording.audio', [$session->id, $id]), $page);
        $this->assertStringContainsString('controlsList="nodownload"', $page);
        $this->assertDatabaseHas('audit_logs', ['action' => 'voice_recording_access_authorized', 'target_id' => $session->id]);

        $audio = $this->get(route('adviser.recording.audio', [$session->id, $id]))->assertOk()
            ->assertHeader('Content-Type', 'audio/webm')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $audio->headers->get('Cache-Control'));
        $this->assertSame('first-piece|second-piece', $audio->streamedContent());
        $this->get(route('adviser.recording.audio', [$session->id, $id]))->assertOk();
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'voice_recording_played')->count());

        // Access lasts ten minutes; other Advisers and other roles never get in.
        $this->travel(11)->minutes();
        $this->get(route('adviser.recording.audio', [$session->id, $id]))->assertForbidden();
        $other = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $other->id, 'first_name' => 'Other', 'last_name' => 'Adviser', 'email' => $other->email]);
        $this->actingAs($other)->post(route('adviser.recording.access', $session->id), $form)->assertForbidden();
        $this->actingAs($helper)->post(route('adviser.recording.access', $session->id), $form)->assertForbidden();
    }

    public function test_transcript_access_lists_the_call_recording(): void
    {
        [, $helper, $session, $adviser, $call] = $this->recordedCall();
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'leave'])->assertOk();
        $session->update(['session_status' => Session::STATUS_COMPLETED, 'end_time' => now()]);
        $page = $this->actingAs($adviser)->get(route('adviser.transcripts'))->assertOk()->getContent();
        $this->assertStringContainsString('Call recording', $page);
        $this->assertStringContainsString(route('adviser.recording.access', $session->id), $page);
    }

    public function test_the_helper_evaluation_reviews_the_chat_and_the_call_after_one_logged_reason(): void
    {
        [$seeker, $helper, $session, $adviser, $call, $id] = $this->recordedCall();
        $this->actingAs($helper)->postJson(route('voice.action', $session), ['call_id' => $call, 'action' => 'leave'])->assertOk();
        $session->update(['session_status' => Session::STATUS_COMPLETED, 'end_time' => now()]);
        \App\Models\Message::create(['session_id' => $session->id, 'sender_id' => $seeker->id, 'sender' => 'seeker', 'message_text' => 'Thanks for listening today.', 'sent_datetime' => now()]);
        $report = \App\Models\SessionReport::create(['session_id' => $session->id, 'session_summary' => 'Voice support.', 'observations' => 'Calm.', 'actions_taken' => 'Listened.', 'session_result' => 'stable']);
        $audio = route('adviser.recording.audio', [$session->id, $id]);

        // Before access: both buttons ask for a reason; nothing is shown yet.
        $page = $this->actingAs($adviser)->get(route('adviser.evaluate', $report->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-review-open="chat"', $page);
        $this->assertStringContainsString('data-review-open="call"', $page);
        $this->assertStringNotContainsString($audio, $page);
        $this->assertStringNotContainsString('Thanks for listening today.', $page);

        $this->post(route('adviser.evaluate.review-access', $report->id), ['reason' => 'short', 'open' => 'call'])->assertSessionHasErrors('reason');
        $this->post(route('adviser.evaluate.review-access', $report->id), ['reason' => 'Rating how the Helper handled the call.', 'open' => 'call'])
            ->assertRedirect(route('adviser.evaluate', $report->id))->assertSessionHas('review_open', 'call');
        $this->assertDatabaseHas('audit_logs', ['action' => 'transcript_access_authorized', 'target_id' => $session->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'voice_recording_access_authorized', 'target_id' => $session->id]);

        // After: the chat and the recording are on the page, and the call opens by itself.
        $page = $this->get(route('adviser.evaluate', $report->id))->assertOk()->getContent();
        $this->assertStringContainsString($audio, $page);
        $this->assertStringContainsString('Thanks for listening today.', $page);
        $this->assertMatchesRegularExpression('/<dialog id="review-call-dialog"[^>]*data-open-on-load/', $page);
        $this->assertSame('first-piece|second-piece', $this->get($audio)->assertOk()->streamedContent());

        // Another Adviser cannot open it.
        $other = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $other->id, 'first_name' => 'Other', 'last_name' => 'Adviser', 'email' => $other->email]);
        $this->actingAs($other)->post(route('adviser.evaluate.review-access', $report->id), ['reason' => 'Rating how the Helper handled the call.', 'open' => 'chat'])->assertForbidden();
    }

    public function test_recordings_are_deleted_after_the_retention_period(): void
    {
        [, , $session, , , $id] = $this->recordedCall();
        $recording = VoiceRecording::findOrFail($id);
        $this->assertTrue(Storage::disk('local')->exists($recording->chunkPath(0)));
        $retention = app(DataRetention::class);
        $this->assertArrayHasKey('voice_recordings', $retention->definitions());
        $this->assertSame(0, $retention->due('voice_recordings'));

        $this->travel(366)->days();
        $this->assertSame(1, $retention->due('voice_recordings'));
        $this->assertSame(1, $retention->run('voice_recordings', null, false));
        $recording->refresh();
        $this->assertSame('deleted', $recording->status);
        $this->assertNotNull($recording->deleted_at);
        $this->assertSame('retention_period', $recording->delete_reason);
        $this->assertFalse(Storage::disk('local')->exists($recording->chunkPath(0)));
        $this->assertDatabaseCount('voice_recording_chunks', 0);
        $this->assertSame(0, $retention->due('voice_recordings'));
    }

    public function test_system_health_says_where_recordings_are_kept(): void
    {
        $this->room();
        $this->assertSame(['ok' => true, 'text' => 'Saved encrypted on this server'], app(VoiceRecordingService::class)->storageStatus());
        config(['filesystems.disks.r2test' => ['driver' => 's3', 'bucket' => 'compass-recordings']]);
        config(['voice.recording.disk' => 'r2test']);
        $this->assertSame('Saved encrypted in private cloud storage', app(VoiceRecordingService::class)->storageStatus()['text']);
        config(['voice.recording.disk' => 'missing']);
        $this->assertFalse(app(VoiceRecordingService::class)->storageStatus()['ok']);
        $this->app->detectEnvironment(fn () => 'production');
        config(['voice.recording.disk' => 'local']);
        $state = app(VoiceRecordingService::class)->storageStatus();
        $this->assertFalse($state['ok']);
        $this->assertStringContainsString('RECORDING_DISK=s3', $state['text']);
    }

    private function expectExceptionOnDecrypt(string $blob, string $context): void
    {
        $decrypted = true;
        try {
            app(VoiceRecordingCipher::class)->decrypt($blob, $context);
        } catch (\Throwable) {
            $decrypted = false;
        }
        $this->assertFalse($decrypted, 'A piece must not decrypt under another position.');
    }
}
