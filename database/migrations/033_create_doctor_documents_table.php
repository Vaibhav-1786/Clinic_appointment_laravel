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
        Schema::create('doctor_documents', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id')->nullable();
            $table->integer('application_id')->nullable();
            $table->enum('doc_type', ['degree_certificate', 'medical_registration_certificate', 'identity_proof', 'additional_certificate', 'profile_photo']);
            $table->string('file_path', 255);
            $table->string('original_name', 255)->nullable();
            $table->timestamp('uploaded_at')->nullable()->useCurrent();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->index('doctor_id', 'doctor_id');
            $table->foreign('doctor_id', 'doctor_documents_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('application_id', 'fk_doc_documents_application')->references('id')->on('doctor_applications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_documents');
    }
};
