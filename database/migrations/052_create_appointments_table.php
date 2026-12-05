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
        Schema::create('appointments', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('request_id')->nullable();
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->date('appointment_date');
            $table->time('appointment_time');
            $table->enum('status', ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED', 'CANCELLED', 'NO_SHOW'])->nullable()->default('CONFIRMED');
            $table->text('reason')->nullable();
            $table->enum('consultation_mode', ['IN_PERSON', 'ONLINE'])->default('IN_PERSON');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->string('active_slot_key', 60)->nullable();
            $table->index('clinic_id', 'clinic_id');
            $table->index(['doctor_id', 'appointment_date'], 'idx_appt_doctor_date');
            $table->index('patient_id', 'patient_id');
            $table->index('request_id', 'request_id');
            $table->unique('active_slot_key', 'uq_active_slot');
            $table->foreign('request_id', 'appointments_ibfk_1')->references('id')->on('appointment_requests');
            $table->foreign('patient_id', 'appointments_ibfk_2')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('doctor_id', 'appointments_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'appointments_ibfk_4')->references('id')->on('clinics')->cascadeOnDelete();
            $table->foreign('family_member_id', 'fk_appt_family')->references('id')->on('family_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
