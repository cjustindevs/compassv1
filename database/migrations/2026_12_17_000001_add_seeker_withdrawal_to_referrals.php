<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Seeker's withdrawal becomes its own status: "withdrawn" (Withdrawn by Seeker), or "withdrawal_review" while an
 * emergency referral waits for a safety review. Referrals already withdrawn (stored as closed) are converted.
 */
return new class extends Migration
{
    private const PREVIOUS = ['pending_adviser', 'pending_adviser_assignment', 'pending_consent', 'consent_requested', 'pending_professional', 'accepted', 'in_progress', 'declined', 'completed', 'closed', 'no_professional_available'];

    private const ALL = [...self::PREVIOUS, 'withdrawal_review', 'withdrawn'];

    public function up(): void
    {
        $this->statuses(self::ALL);
        Schema::table('referrals', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('withdrawal_reviewed_at')->nullable();
            $table->foreignId('withdrawal_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdrawal_review_outcome', 30)->nullable();
            $table->text('withdrawal_review_notes')->nullable();
            $table->timestamp('withdrawal_reminded_at')->nullable();
        });
        DB::table('referrals')->where('status', 'closed')->where('help_seeker_consent', false)
            ->where('closure_notes', 'like', '%withdrew%')
            ->update(['status' => 'withdrawn', 'withdrawn_at' => DB::raw('COALESCE(closed_date, updated_at)')]);
    }

    public function down(): void
    {
        DB::table('referrals')->whereIn('status', ['withdrawn', 'withdrawal_review'])
            ->update(['status' => 'closed', 'closed_date' => DB::raw('COALESCE(closed_date, withdrawn_at, updated_at)')]);
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('withdrawal_reviewed_by');
            $table->dropColumn(['withdrawn_at', 'withdrawal_reviewed_at', 'withdrawal_review_outcome', 'withdrawal_review_notes', 'withdrawal_reminded_at']);
        });
        $this->statuses(self::PREVIOUS);
    }

    private function statuses(array $statuses): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['sqlite', 'mysql', 'mariadb'], true)) {
            Schema::table('referrals', fn (Blueprint $table) => $table->enum('status', $statuses)->default('pending_adviser')->change());

            return;
        }
        DB::statement('ALTER TABLE referrals DROP CONSTRAINT IF EXISTS referrals_status_check');
        DB::statement("ALTER TABLE referrals ADD CONSTRAINT referrals_status_check CHECK (status IN ('".implode("','", $statuses)."'))");
    }
};
