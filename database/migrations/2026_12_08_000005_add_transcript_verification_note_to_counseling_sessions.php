<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('counseling_sessions', 'transcript_verification_note')) {
            Schema::table('counseling_sessions', function (Blueprint $table) {
                $table->text('transcript_verification_note')->nullable()->after('transcript_verified_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('counseling_sessions', 'transcript_verification_note')) {
            Schema::table('counseling_sessions', function (Blueprint $table) {
                $table->dropColumn('transcript_verification_note');
            });
        }
    }
};
