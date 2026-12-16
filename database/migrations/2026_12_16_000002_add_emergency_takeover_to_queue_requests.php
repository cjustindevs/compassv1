<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a not-yet-accepted Helper offer was moved to an emergency request; a request is moved at most once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_requests', function (Blueprint $table) {
            $table->timestamp('bumped_for_emergency_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('queue_requests', function (Blueprint $table) {
            $table->dropColumn('bumped_for_emergency_at');
        });
    }
};
