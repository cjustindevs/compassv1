<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Training Record Management (COMPASS paper, Important module): Helpers log training, Advisers verify. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('helper_id')->constrained('helpers')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 160);
            $table->string('provider', 160)->nullable();
            $table->date('completed_on');
            $table->decimal('hours', 5, 1);
            $table->text('proof_note');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['helper_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_records');
    }
};
