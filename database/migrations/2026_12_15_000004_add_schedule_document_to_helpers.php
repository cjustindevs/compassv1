<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An optional class schedule (image or PDF) an Adviser can add for a Helper, to plan duty days around it.
// Kept like the certificate: the file is encrypted on the private document disk; only its location is stored here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('helpers', function (Blueprint $table) {
            $table->string('schedule_document_path', 255)->nullable();
            $table->string('schedule_document_name', 150)->nullable();
            $table->string('schedule_document_mime', 100)->nullable();
            $table->timestamp('schedule_document_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('helpers', function (Blueprint $table) {
            $table->dropColumn(['schedule_document_path', 'schedule_document_name', 'schedule_document_mime', 'schedule_document_uploaded_at']);
        });
    }
};
