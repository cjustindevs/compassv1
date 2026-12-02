<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Self-help checklists (for example Sleep Hygiene) remember which items the person ticked. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_resource_progress', 'checklist')) {
            Schema::table('user_resource_progress', fn (Blueprint $table) => $table->json('checklist')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_resource_progress', 'checklist')) {
            Schema::table('user_resource_progress', fn (Blueprint $table) => $table->dropColumn('checklist'));
        }
    }
};
