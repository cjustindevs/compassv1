<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panel, Dec 23 (after the referral): Seekers request a time from the Professional's weekly hours and the
 * Professional approves it; Professional and Seeker messages; last seen; notes shared with the Adviser;
 * and a Seeker who does not answer goes back to the Adviser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained('referrals')->cascadeOnDelete();
            $table->foreignId('professional_id')->constrained('psychology_professionals')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('pending');
            $table->string('seeker_note', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->foreignId('appointment_id')->nullable()->constrained('referral_appointments')->nullOnDelete();
            // One waiting request per referral, and one per Professional time (both cleared once decided).
            $table->unsignedBigInteger('active_referral_id')->nullable()->unique();
            $table->string('active_slot_key', 80)->nullable()->unique();
            $table->timestamps();
            $table->index(['professional_id', 'status', 'starts_at']);
        });

        Schema::create('referral_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained('referrals')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_role', 20);
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['referral_id', 'id']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->timestamp('last_seen_at')->nullable());
        Schema::table('professional_notes', fn (Blueprint $table) => $table->boolean('shared_with_adviser')->default(false));
        Schema::table('referrals', function (Blueprint $table) {
            $table->timestamp('seeker_reminded_at')->nullable();
            $table->timestamp('seeker_no_answer_at')->nullable();
            $table->timestamp('seeker_wait_reset_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referrals', fn (Blueprint $table) => $table->dropColumn(['seeker_reminded_at', 'seeker_no_answer_at', 'seeker_wait_reset_at']));
        Schema::table('professional_notes', fn (Blueprint $table) => $table->dropColumn('shared_with_adviser'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_seen_at'));
        Schema::dropIfExists('referral_messages');
        Schema::dropIfExists('appointment_requests');
    }
};
