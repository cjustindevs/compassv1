<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the Seeker's page last reported that they were still there, so a Helper can tell when a Seeker has left. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('counseling_sessions', 'seeker_heartbeat_at')) {
            return;
        }
        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->timestamp('seeker_heartbeat_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('counseling_sessions', 'seeker_heartbeat_at')) {
            return;
        }
        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->dropColumn('seeker_heartbeat_at');
        });
    }
};
