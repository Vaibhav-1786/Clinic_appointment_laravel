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
        Schema::create('doctor_availability', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->tinyInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->enum('consultation_type', ['in_person', 'teleconsultation', 'both'])->default('in_person');
            $table->integer('slot_duration_minutes')->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('clinic_id', 'clinic_id');
            $table->index(['doctor_id', 'clinic_id', 'day_of_week'], 'idx_avail');
            $table->index(['doctor_id', 'day_of_week', 'is_active'], 'idx_avail_conflict_check');
            $table->foreign('doctor_id', 'doctor_availability_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'doctor_availability_ibfk_2')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_availability');
    }
};
