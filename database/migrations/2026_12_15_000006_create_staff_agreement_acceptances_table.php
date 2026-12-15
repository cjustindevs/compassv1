<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row each time a staff member accepts a version of the confidentiality agreement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_agreement_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_account_id')->constrained('users')->cascadeOnDelete();
            $table->string('version', 64);
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->unique(['user_account_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_agreement_acceptances');
    }
};
