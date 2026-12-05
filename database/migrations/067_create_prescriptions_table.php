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
        Schema::create('prescriptions', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->integer('doctor_id');
            $table->integer('patient_id');
            $table->integer('clinic_id');
            $table->text('diagnosis_text')->nullable();
            $table->text('notes')->nullable();
            $table->date('prescription_date');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->index('clinic_id', 'clinic_id');
            $table->index('doctor_id', 'doctor_id');
            $table->index('patient_id', 'patient_id');
            $table->foreign('appointment_id', 'prescriptions_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('doctor_id', 'prescriptions_ibfk_2')->references('id')->on('doctors');
            $table->foreign('patient_id', 'prescriptions_ibfk_3')->references('id')->on('patients');
            $table->foreign('clinic_id', 'prescriptions_ibfk_4')->references('id')->on('clinics');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescriptions');
    }
};
