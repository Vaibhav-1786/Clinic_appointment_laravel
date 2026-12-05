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
        Schema::create('video_sessions', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->integer('patient_id');
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->enum('status', ['SCHEDULED', 'ACTIVE', 'ENDED'])->default('SCHEDULED');
            $table->timestamp('patient_joined_at')->nullable();
            $table->timestamp('patient_left_at')->nullable();
            $table->timestamp('doctor_joined_at')->nullable();
            $table->timestamp('doctor_left_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique('appointment_id', 'appointment_id');
            $table->index('clinic_id', 'clinic_id');
            $table->index('doctor_id', 'doctor_id');
            $table->index('patient_id', 'patient_id');
            $table->foreign('appointment_id', 'video_sessions_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('patient_id', 'video_sessions_ibfk_2')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('doctor_id', 'video_sessions_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'video_sessions_ibfk_4')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_sessions');
    }
};
