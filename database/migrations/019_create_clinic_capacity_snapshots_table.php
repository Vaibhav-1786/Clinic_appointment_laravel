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
        Schema::create('clinic_capacity_snapshots', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('clinic_id');
            $table->date('snapshot_date');
            $table->integer('doctor_count')->default(0);
            $table->integer('department_count')->default(0);
            $table->integer('appointments_count')->default(0);
            $table->integer('available_slots')->default(0);
            $table->decimal('utilization_pct', 5, 2)->default(0.00);
            $table->enum('capacity_level', ['LOW', 'NORMAL', 'HIGH', 'CRITICAL'])->default('LOW');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['clinic_id', 'snapshot_date'], 'idx_capacity_clinic_date');
            $table->unique(['clinic_id', 'snapshot_date'], 'uq_clinic_snapshot_date');
            $table->foreign('clinic_id', 'clinic_capacity_snapshots_ibfk_1')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_capacity_snapshots');
    }
};
