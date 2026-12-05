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
        Schema::create('appointment_waitlist', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->date('preferred_date');
            $table->time('preferred_time_start');
            $table->time('preferred_time_end');
            $table->string('appointment_type', 50)->nullable()->default('General');
            $table->string('reason', 255)->nullable();
            $table->enum('status', ['WAITING', 'NOTIFIED', 'BOOKED', 'CANCELLED', 'EXPIRED'])->nullable()->default('WAITING');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('clinic_id', 'clinic_id');
            $table->index('family_member_id', 'family_member_id');
            $table->index(['doctor_id', 'clinic_id', 'preferred_date', 'status'], 'idx_waitlist_lookup');
            $table->index('patient_id', 'patient_id');
            $table->foreign('patient_id', 'appointment_waitlist_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('family_member_id', 'appointment_waitlist_ibfk_2')->references('id')->on('family_members')->nullOnDelete();
            $table->foreign('doctor_id', 'appointment_waitlist_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'appointment_waitlist_ibfk_4')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_waitlist');
    }
};
