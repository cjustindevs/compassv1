<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What Advisers and Moderators did on an emergency (called 911, guided the Helper, ...), shared on the
// coordination page so everyone sees the same log. Operational only: no clinical notes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_coordination_actions', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->unsignedBigInteger('incident_id');
            $table->foreignId('user_account_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 20);
            $table->string('action', 40);
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->index(['source', 'incident_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_coordination_actions');
    }
};
