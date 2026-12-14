<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An optional certificate (image or PDF) the Adviser checked when verifying a Helper. The file itself is
// encrypted and kept on the private document disk; only its location and description are stored here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('helpers', function (Blueprint $table) {
            $table->string('verification_document_path', 255)->nullable();
            $table->string('verification_document_name', 150)->nullable();
            $table->string('verification_document_mime', 100)->nullable();
            $table->timestamp('verification_document_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('helpers', function (Blueprint $table) {
            $table->dropColumn(['verification_document_path', 'verification_document_name', 'verification_document_mime', 'verification_document_uploaded_at']);
        });
    }
};
