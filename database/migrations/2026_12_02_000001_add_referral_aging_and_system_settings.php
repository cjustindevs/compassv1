<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referral Aging (COMPASS paper, Core module): each referral remembers when it entered its current
 * stage and when it was last reminded about; program-wide rules (such as the referral turnaround
 * period) live in a small key/value table that Administrators can change in Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('referrals', function (Blueprint $table) {
            if (! Schema::hasColumn('referrals', 'stage_started_at')) {
                $table->timestamp('stage_started_at')->nullable();
            }
            if (! Schema::hasColumn('referrals', 'aging_reminded_at')) {
                $table->timestamp('aging_reminded_at')->nullable();
            }
            if (! Schema::hasColumn('referrals', 'aging_reminder_stage')) {
                $table->string('aging_reminder_stage', 40)->nullable();
            }
        });

        // Existing referrals: the best known start of their current stage.
        DB::table('referrals')->whereNull('stage_started_at')->where('status', 'pending_professional')
            ->update(['stage_started_at' => DB::raw('COALESCE(professional_notified_at, approved_at, referral_date, created_at)')]);
        DB::table('referrals')->whereNull('stage_started_at')
            ->update(['stage_started_at' => DB::raw('COALESCE(referral_date, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            foreach (['stage_started_at', 'aging_reminded_at', 'aging_reminder_stage'] as $column) {
                if (Schema::hasColumn('referrals', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
        Schema::dropIfExists('system_settings');
    }
};
