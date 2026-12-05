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
        Schema::create('patient_triage', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id')->nullable();
            $table->integer('queue_id')->nullable();
            $table->integer('patient_id');
            $table->integer('clinic_id');
            $table->integer('recorded_by_user_id');
            $table->string('recorded_by_role', 20);
            $table->text('chief_complaint')->nullable();
            $table->text('symptoms')->nullable();
            $table->decimal('temperature_f', 4, 1)->nullable();
            $table->string('blood_pressure', 15)->nullable();
            $table->integer('pulse')->nullable();
            $table->integer('spo2')->nullable();
            $table->decimal('weight_kg', 5, 1)->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->tinyInteger('pain_level')->nullable();
            $table->boolean('emergency_indicator')->nullable()->default(0);
            $table->enum('category', ['normal', 'priority', 'urgent'])->nullable()->default('normal');
            $table->string('category_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->integer('updated_by_user_id')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'idx_triage_appt');
            $table->index(['clinic_id', 'created_at'], 'idx_triage_clinic_date');
            $table->index('queue_id', 'idx_triage_queue');
            $table->index('patient_id', 'patient_id');
            $table->foreign('appointment_id', 'patient_triage_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('queue_id', 'patient_triage_ibfk_2')->references('id')->on('opd_queue')->nullOnDelete();
            $table->foreign('patient_id', 'patient_triage_ibfk_3')->references('id')->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_triage');
    }
};
