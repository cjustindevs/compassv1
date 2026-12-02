<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mood Journal check-ins: the Home "Daily check-in" can save just a mood to the journal, so an
 * entry may have a mood without written text. `source` tells a written entry from a check-in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seeker_journal_entries', function (Blueprint $table) {
            $table->text('content')->nullable()->change();
            if (! Schema::hasColumn('seeker_journal_entries', 'source')) {
                $table->string('source', 20)->default('entry');
            }
        });
    }

    public function down(): void
    {
        Schema::table('seeker_journal_entries', function (Blueprint $table) {
            if (Schema::hasColumn('seeker_journal_entries', 'source')) {
                $table->dropColumn('source');
            }
        });
    }
};
