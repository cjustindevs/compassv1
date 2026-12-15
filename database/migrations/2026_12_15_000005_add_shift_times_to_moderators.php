<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A Moderator's shift is now a start and end time. assigned_shift keeps a readable form ("6:00 PM to 11:00 PM")
// for the pages and messages that already show it. Existing Moderators keep their text until they set times.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderators', function (Blueprint $table) {
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('moderators', function (Blueprint $table) {
            $table->dropColumn(['shift_start', 'shift_end']);
        });
    }
};
