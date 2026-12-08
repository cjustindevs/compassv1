<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A check every 5 minutes for the availability figures on System Health. No personal data. */
    public function up(): void
    {
        Schema::create('health_samples', function (Blueprint $table) {
            $table->id();
            $table->timestamp('sampled_at')->index();
            $table->string('status', 12);
            $table->unsignedInteger('database_ms')->nullable();
            $table->json('problems')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_samples');
    }
};
