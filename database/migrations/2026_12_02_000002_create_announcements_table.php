<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Program announcements (COMPASS paper, Notification System). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_role', 30);
            $table->string('title', 120);
            $table->text('message');
            $table->json('audience');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->timestamps();
            $table->index(['author_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
