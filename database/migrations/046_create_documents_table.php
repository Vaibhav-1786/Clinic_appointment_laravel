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
        Schema::create('documents', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('parent_document_id')->nullable();
            $table->integer('version_number')->default(1);
            $table->boolean('is_latest')->default(1);
            $table->enum('status', ['active', 'archived'])->default('active');
            $table->integer('uploaded_by');
            $table->string('doc_type', 100)->nullable();
            $table->string('file_path', 255);
            $table->string('original_name', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['parent_document_id', 'is_latest'], 'idx_documents_lineage');
            $table->index('patient_id', 'patient_id');
            $table->foreign('patient_id', 'documents_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('parent_document_id', 'fk_documents_parent')->references('id')->on('documents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
