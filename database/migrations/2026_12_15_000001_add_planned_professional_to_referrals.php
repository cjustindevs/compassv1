<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Adviser now chooses the Professional when approving a referral. The choice waits here
 * until the Seeker agrees and shares contact details; then the referral is sent automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('referrals', 'planned_professional_id')) {
            return;
        }
        Schema::table('referrals', function (Blueprint $table) {
            $table->foreignId('planned_professional_id')->nullable()->after('professional_id')
                ->constrained('psychology_professionals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('referrals', 'planned_professional_id')) {
            return;
        }
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('planned_professional_id');
        });
    }
};
