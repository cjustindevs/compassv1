<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every accept or decline of the staff confidentiality agreement is kept as history, and a password
 * reset can ask a staff member to accept the agreement again (users.staff_agreement_due_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_agreement_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_account_id')->constrained('users')->cascadeOnDelete();
            $table->string('version', 64);
            // accepted | declined (plain strings: no database CHECK constraint to keep in step).
            $table->string('decision', 16);
            // new | password_reset | updated | declined_before
            $table->string('reason', 32)->nullable();
            $table->timestamp('decided_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->index(['user_account_id', 'decided_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('staff_agreement_due_at')->nullable();
            $table->string('staff_agreement_due_reason', 32)->nullable();
        });

        // Acceptances recorded before this history existed become its first entries.
        DB::table('staff_agreement_acceptances')->orderBy('id')->chunkById(500, function ($rows) {
            DB::table('staff_agreement_decisions')->insert($rows->map(fn ($row) => [
                'user_account_id' => $row->user_account_id, 'version' => $row->version, 'decision' => 'accepted',
                'reason' => 'new', 'decided_at' => $row->accepted_at, 'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['staff_agreement_due_at', 'staff_agreement_due_reason']);
        });
        Schema::dropIfExists('staff_agreement_decisions');
    }
};
