<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff self sign-up: Advisers, Psychology Professionals and Administrators may request their own
 * account, which stays "pending" (and inactive) until an Administrator approves it.
 * Existing accounts keep a null status, which means approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'approval_status')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('approval_status', 20)->nullable()->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'approval_status')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approved_at', 'approval_note']);
        });
    }
};
