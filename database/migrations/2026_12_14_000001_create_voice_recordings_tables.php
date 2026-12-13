<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voice call recordings (Privacy Notice, Appendix Q): a voice session is recorded with the Seeker's
 * and the Helper's consent. The Helper's browser records both voices and uploads short encrypted
 * pieces; a recording is one unbroken run of pieces (a reload or reconnection starts a new one).
 * Audio lives on the recordings disk, encrypted; these tables hold only where it is and how long it stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_recordings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('call_id')->index();
            $table->unsignedBigInteger('session_id')->index();
            $table->unsignedBigInteger('recorded_by_user_id')->nullable();
            $table->unsignedSmallInteger('segment');
            $table->string('mime', 60);
            $table->string('disk', 40);
            $table->string('directory', 160);
            $table->unsignedInteger('chunk_count')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('status', 20)->default('recording');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_chunk_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('deleted_at')->nullable();
            $table->string('delete_reason', 60)->nullable();
            $table->timestamps();

            $table->unique(['call_id', 'segment']);
        });

        Schema::create('voice_recording_chunks', function (Blueprint $table) {
            $table->id();
            $table->uuid('recording_id');
            $table->unsignedInteger('seq');
            $table->unsignedInteger('bytes');
            $table->timestamp('created_at')->nullable();

            $table->unique(['recording_id', 'seq']);
        });

        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->timestamp('helper_recording_consent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->dropColumn('helper_recording_consent_at');
        });
        Schema::dropIfExists('voice_recording_chunks');
        Schema::dropIfExists('voice_recordings');
    }
};
