<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel, Dec 23: Helper time in and time out per duty, with remarks, and Moderator verification. One row per duty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('helper_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('helper_id')->constrained('helpers')->cascadeOnDelete();
            $table->foreignId('helper_schedule_id')->unique()->constrained('helper_schedules')->cascadeOnDelete();
            $table->timestamp('time_in')->nullable();
            $table->timestamp('time_out')->nullable();
            $table->unsignedSmallInteger('minutes_late')->default(0);
            $table->boolean('left_early')->default(false);
            $table->boolean('auto_timed_out')->default(false);
            $table->boolean('absent')->default(false);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedInteger('verified_minutes')->nullable();
            $table->string('verification_note', 300)->nullable();
            $table->timestamps();
            $table->index(['helper_id', 'time_in']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('helper_attendance');
    }
};
