<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panel, Dec 23 (documentation and evaluation): the Adviser closes the review of a session with a final remark
 * (Satisfactory or Needs improvement) and a closing comment. A closed review can no longer be corrected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_reports', function (Blueprint $table) {
            $table->string('review_result', 20)->nullable();
            $table->text('review_closing_comment')->nullable();
            $table->foreignId('review_closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('review_closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('session_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('review_closed_by');
            $table->dropColumn(['review_result', 'review_closing_comment', 'review_closed_at']);
        });
    }
};
