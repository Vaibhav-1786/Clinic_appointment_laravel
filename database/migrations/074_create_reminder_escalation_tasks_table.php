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
        Schema::create('reminder_escalation_tasks', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('reminder_log_id');
            $table->integer('patient_id');
            $table->integer('clinic_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->enum('status', ['OPEN', 'CALLED', 'RESOLVED'])->default('OPEN');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->index(['clinic_id', 'status'], 'idx_escalation_status');
            $table->index('patient_id', 'patient_id');
            $table->index('reminder_log_id', 'reminder_log_id');
            $table->foreign('reminder_log_id', 'reminder_escalation_tasks_ibfk_1')->references('id')->on('medicine_reminder_logs')->cascadeOnDelete();
            $table->foreign('patient_id', 'reminder_escalation_tasks_ibfk_2')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('clinic_id', 'reminder_escalation_tasks_ibfk_3')->references('id')->on('clinics')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_escalation_tasks');
    }
};
