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
        Schema::create('appointment_requests', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->date('requested_date');
            $table->time('requested_time');
            $table->text('reason')->nullable();
            $table->enum('consultation_mode', ['IN_PERSON', 'ONLINE'])->default('IN_PERSON');
            $table->enum('status', ['PENDING', 'UNDER_REVIEW', 'APPROVED', 'REJECTED', 'RESCHEDULED', 'CANCELLED'])->nullable()->default('PENDING');
            $table->integer('receptionist_id')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('clinic_id', 'clinic_id');
            $table->index('doctor_id', 'doctor_id');
            $table->index('status', 'idx_req_status');
            $table->index('patient_id', 'patient_id');
            $table->index('receptionist_id', 'receptionist_id');
            $table->foreign('patient_id', 'appointment_requests_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('doctor_id', 'appointment_requests_ibfk_2')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'appointment_requests_ibfk_3')->references('id')->on('clinics')->cascadeOnDelete();
            $table->foreign('receptionist_id', 'appointment_requests_ibfk_4')->references('id')->on('receptionists');
            $table->foreign('family_member_id', 'fk_ar_family')->references('id')->on('family_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_requests');
    }
};
