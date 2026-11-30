<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mood Journal for Help Seekers: private entries only the Seeker can read. Title and note are
 * encrypted by the model (stored as text); entries are removed with the Seeker's profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('seeker_journal_entries')) {
            return;
        }
        Schema::create('seeker_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seeker_id')->constrained('help_seekers')->cascadeOnDelete();
            $table->text('title')->nullable();
            $table->string('mood', 20)->nullable();
            $table->unsignedTinyInteger('intensity')->nullable();
            $table->text('content');
            $table->timestamps();
            $table->index(['seeker_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seeker_journal_entries');
    }
};
