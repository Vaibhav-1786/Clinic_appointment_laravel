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
        Schema::create('second_opinion_requests', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('prescription_id')->nullable();
            $table->integer('appointment_id')->nullable();
            $table->integer('original_doctor_id');
            $table->integer('target_doctor_id');
            $table->text('patient_note')->nullable();
            $table->boolean('consent_given')->default(0);
            $table->enum('status', ['PENDING', 'ACCEPTED', 'DECLINED', 'REVIEWED'])->default('PENDING');
            $table->text('opinion_text')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->index('patient_id', 'idx_secopinion_patient');
            $table->index(['target_doctor_id', 'status'], 'idx_secopinion_target');
            $table->index('original_doctor_id', 'original_doctor_id');
            $table->index('prescription_id', 'prescription_id');
            $table->foreign('patient_id', 'second_opinion_requests_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('prescription_id', 'second_opinion_requests_ibfk_2')->references('id')->on('prescriptions')->nullOnDelete();
            $table->foreign('appointment_id', 'second_opinion_requests_ibfk_3')->references('id')->on('appointments')->nullOnDelete();
            $table->foreign('original_doctor_id', 'second_opinion_requests_ibfk_4')->references('id')->on('doctors');
            $table->foreign('target_doctor_id', 'second_opinion_requests_ibfk_5')->references('id')->on('doctors');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('second_opinion_requests');
    }
};
