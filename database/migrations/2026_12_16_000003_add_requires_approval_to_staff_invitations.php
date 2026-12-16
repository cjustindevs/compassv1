<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advisers may invite Psychology Professionals. Those accounts wait for an Administrator to
 * check the license and approve them, so the invitation remembers that it needs approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->boolean('requires_approval')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->dropColumn('requires_approval');
        });
    }
};
