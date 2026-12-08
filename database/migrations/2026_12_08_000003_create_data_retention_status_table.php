<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per cleanup rule: when it last ran and how much it removed (Admin > Data Retention). */
    public function up(): void
    {
        Schema::create('data_retention_status', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 40)->unique();
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedInteger('last_removed')->default(0);
            $table->string('last_trigger', 12)->nullable();
            $table->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_removed_at')->nullable();
            $table->unsignedBigInteger('total_removed')->default(0);
            $table->string('last_failure', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_retention_status');
    }
};
