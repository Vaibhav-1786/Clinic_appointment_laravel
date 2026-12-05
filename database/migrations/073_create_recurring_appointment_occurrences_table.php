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
        Schema::create('recurring_appointment_occurrences', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('plan_id');
            $table->date('occurrence_date');
            $table->time('occurrence_time');
            $table->enum('status', ['SCHEDULED', 'BOOKED', 'SKIPPED', 'FAILED', 'CANCELLED'])->nullable()->default('SCHEDULED');
            $table->integer('appointment_request_id')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_request_id', 'appointment_request_id');
            $table->index('occurrence_date', 'idx_occurrence_date');
            $table->unique(['plan_id', 'occurrence_date'], 'uq_plan_occurrence');
            $table->foreign('plan_id', 'recurring_appointment_occurrences_ibfk_1')->references('id')->on('recurring_appointment_plans')->cascadeOnDelete();
            $table->foreign('appointment_request_id', 'recurring_appointment_occurrences_ibfk_2')->references('id')->on('appointment_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_appointment_occurrences');
    }
};
