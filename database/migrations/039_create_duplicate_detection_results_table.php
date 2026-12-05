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
        Schema::create('duplicate_detection_results', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('application_id')->nullable();
            $table->integer('doctor_id')->nullable();
            $table->integer('matched_doctor_id');
            $table->decimal('overall_match_pct', 5, 2);
            $table->decimal('name_match_pct', 5, 2)->nullable();
            $table->decimal('registration_number_match_pct', 5, 2)->nullable();
            $table->decimal('mobile_match_pct', 5, 2)->nullable();
            $table->decimal('email_match_pct', 5, 2)->nullable();
            $table->decimal('dob_match_pct', 5, 2)->nullable();
            $table->enum('admin_decision', ['PENDING', 'VIEWED_EXISTING', 'CONTINUED_ANYWAY', 'MERGED'])->default('PENDING');
            $table->integer('decided_by_admin_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('application_id', 'idx_dup_application');
            $table->index('doctor_id', 'idx_dup_doctor');
            $table->index('matched_doctor_id', 'matched_doctor_id');
            $table->foreign('application_id', 'duplicate_detection_results_ibfk_1')->references('id')->on('doctor_applications')->cascadeOnDelete();
            $table->foreign('doctor_id', 'duplicate_detection_results_ibfk_2')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('matched_doctor_id', 'duplicate_detection_results_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duplicate_detection_results');
    }
};
