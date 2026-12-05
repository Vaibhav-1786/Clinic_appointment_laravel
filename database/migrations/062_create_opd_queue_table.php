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
        Schema::create('opd_queue', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id')->nullable();
            $table->integer('patient_id')->nullable();
            $table->string('walk_in_name', 150)->nullable();
            $table->string('walk_in_phone', 20)->nullable();
            $table->integer('clinic_id');
            $table->integer('doctor_id');
            $table->enum('visit_type', ['APPOINTMENT', 'WALK-IN'])->default('APPOINTMENT');
            $table->integer('token_number');
            $table->timestamp('check_in_time')->nullable()->useCurrent();
            $table->enum('status', ['Waiting', 'Called', 'In Consultation', 'Completed', 'Cancelled', 'No Show', 'Skipped'])->nullable()->default('Waiting');
            $table->enum('priority', ['normal', 'priority', 'urgent'])->default('normal');
            $table->timestamp('consultation_started_at')->nullable();
            $table->timestamp('consultation_completed_at')->nullable();
            $table->index('appointment_id', 'appointment_id');
            $table->index(['doctor_id', 'check_in_time'], 'idx_opd_doctor_date');
            $table->foreign('patient_id', 'fk_opd_patient')->references('id')->on('patients')->nullOnDelete();
            $table->foreign('appointment_id', 'opd_queue_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opd_queue');
    }
};
