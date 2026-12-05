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
        Schema::create('recurring_appointment_plans', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->enum('frequency', ['WEEKLY', 'BIWEEKLY', 'MONTHLY']);
            $table->time('preferred_time');
            $table->string('reason', 255)->nullable();
            $table->date('start_date');
            $table->integer('occurrence_count');
            $table->enum('status', ['ACTIVE', 'PAUSED', 'CANCELLED', 'COMPLETED'])->nullable()->default('ACTIVE');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('clinic_id', 'clinic_id');
            $table->index('family_member_id', 'family_member_id');
            $table->index(['doctor_id', 'clinic_id'], 'idx_recurring_doctor');
            $table->index('patient_id', 'idx_recurring_patient');
            $table->foreign('patient_id', 'recurring_appointment_plans_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('family_member_id', 'recurring_appointment_plans_ibfk_2')->references('id')->on('family_members')->nullOnDelete();
            $table->foreign('doctor_id', 'recurring_appointment_plans_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'recurring_appointment_plans_ibfk_4')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_appointment_plans');
    }
};
