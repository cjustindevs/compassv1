<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A Seeker can ask to talk with their previous Helper again; matching tries that Helper first. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('counseling_sessions', 'preferred_helper_id')) {
            return;
        }
        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->foreignId('preferred_helper_id')->nullable()->constrained('helpers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('counseling_sessions', 'preferred_helper_id')) {
            return;
        }
        Schema::table('counseling_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('preferred_helper_id');
        });
    }
};
