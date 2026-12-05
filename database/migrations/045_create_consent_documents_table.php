<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generated from the original ClinicConnect MySQL schema (schema.sql + migrations 001-018).
 * Column names, types, defaults, named indexes and foreign keys are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_documents', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->enum('doc_type', ['consent_form', 'insurance', 'id_proof', 'other'])->default('other');
            $table->string('title', 200);
            $table->text('notes')->nullable();
            $table->boolean('is_signed')->default(0);
            $table->string('signature_name', 150)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('patient_id', 'idx_consent_patient');
            $table->foreign('patient_id', 'consent_documents_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_documents');
    }
};
