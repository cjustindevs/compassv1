<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Professional redesign (Dec 15): weekly hours and a maximum caseload for each Professional,
 * the Seeker's choice to share earlier chat summaries with their Professional, and an "Other"
 * intervention description on Professional notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychology_professionals', function (Blueprint $table) {
            if (! Schema::hasColumn('psychology_professionals', 'weekly_availability')) {
                $table->json('weekly_availability')->nullable();
            }
            if (! Schema::hasColumn('psychology_professionals', 'max_caseload')) {
                $table->unsignedSmallInteger('max_caseload')->nullable();
            }
        });
        Schema::table('referrals', function (Blueprint $table) {
            if (! Schema::hasColumn('referrals', 'seeker_history_shared_at')) {
                $table->timestamp('seeker_history_shared_at')->nullable();
            }
        });
        Schema::table('professional_notes', function (Blueprint $table) {
            if (! Schema::hasColumn('professional_notes', 'intervention_other')) {
                $table->string('intervention_other', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['psychology_professionals' => ['weekly_availability', 'max_caseload'], 'referrals' => ['seeker_history_shared_at'], 'professional_notes' => ['intervention_other']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
