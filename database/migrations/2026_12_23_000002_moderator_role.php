<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panel, Dec 23: the Moderator's role in live sessions.
 * - Moderators get dated duty days (like Helpers); an absent Moderator can name a cover.
 * - Each Helper is paired with one Moderator for the semester (a Moderator has at most 10).
 * - Moderators keep private guidance notes about their Helpers.
 * - A Moderator can take over a live chat and hand it back; a Helper can ask their Moderator for help.
 * - The paired Moderator can evaluate the session (P-DAF); the record keeps who evaluated.
 * "active_*" columns are set only while a row is current, so a unique index allows one at a time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderator_duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderator_id')->constrained('moderators')->cascadeOnDelete();
            $table->date('date');
            $table->time('shift_start');
            $table->time('shift_end');
            $table->string('status', 20)->default('scheduled');
            $table->foreignId('cover_moderator_id')->nullable()->constrained('moderators')->nullOnDelete();
            $table->string('absence_note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['moderator_id', 'date']);
            $table->index(['date', 'status']);
        });

        Schema::create('moderator_pairings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderator_id')->constrained('moderators')->cascadeOnDelete();
            $table->foreignId('helper_id')->constrained('helpers')->cascadeOnDelete();
            $table->string('semester', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 200)->nullable();
            $table->unsignedBigInteger('active_helper_id')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['moderator_id', 'ended_at']);
        });

        Schema::create('moderator_guidance_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderator_id')->constrained('moderators')->cascadeOnDelete();
            $table->foreignId('helper_id')->constrained('helpers')->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('counseling_sessions')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['moderator_id', 'helper_id']);
        });

        Schema::create('session_takeovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('counseling_sessions')->cascadeOnDelete();
            $table->foreignId('moderator_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 300);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedBigInteger('active_session_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('helper_help_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('counseling_sessions')->cascadeOnDelete();
            $table->foreignId('helper_id')->constrained('helpers')->cascadeOnDelete();
            $table->string('message', 300)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->unsignedBigInteger('active_session_id')->nullable()->unique();
            $table->timestamps();
        });

        // A Moderator can guide the Helper during a session too (calls are listen-and-guide).
        Schema::table('session_coach_notes', function (Blueprint $table) {
            $table->foreignId('adviser_id')->nullable()->change();
            $table->foreignId('moderator_id')->nullable()->constrained('moderators')->nullOnDelete();
        });

        foreach (['helper_competency_history', 'adviser_feedback'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('evaluator_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('evaluator_role', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['helper_competency_history', 'adviser_feedback'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('evaluator_user_id');
                $table->dropColumn('evaluator_role');
            });
        }
        Schema::table('session_coach_notes', fn (Blueprint $table) => $table->dropConstrainedForeignId('moderator_id'));
        Schema::dropIfExists('helper_help_requests');
        Schema::dropIfExists('session_takeovers');
        Schema::dropIfExists('moderator_guidance_notes');
        Schema::dropIfExists('moderator_pairings');
        Schema::dropIfExists('moderator_duties');
    }
};
