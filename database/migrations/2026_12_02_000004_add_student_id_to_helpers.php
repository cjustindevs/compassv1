<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Duplicate Registration Validation (COMPASS paper): every Helper has a unique Student ID. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('helpers', 'student_id')) {
            Schema::table('helpers', function (Blueprint $table) {
                // Nullable so Helpers created before this rule stay valid until their Adviser adds it.
                $table->string('student_id', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('helpers', 'student_id')) {
            Schema::table('helpers', function (Blueprint $table) {
                $table->dropUnique(['student_id']);
                $table->dropColumn('student_id');
            });
        }
    }
};
