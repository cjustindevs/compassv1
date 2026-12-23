<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panel, Dec 23: one urgency scale for referrals (Routine, Priority, Urgent). "Emergency" is a session and
 * emergency-case term, so referrals stored as emergency become urgent (high). An emergency case also records
 * how it ended, and when the whole case (emergency plus its referral) was resolved.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('referrals')->where('priority_level', 'emergency')->update(['priority_level' => 'high']);
        Schema::table('emergency_alerts', function (Blueprint $table) {
            $table->string('resolution_outcome', 40)->nullable();
            $table->timestamp('case_resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('emergency_alerts', fn (Blueprint $table) => $table->dropColumn(['resolution_outcome', 'case_resolved_at']));
    }
};
