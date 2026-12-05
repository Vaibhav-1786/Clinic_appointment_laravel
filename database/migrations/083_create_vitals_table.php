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
        Schema::create('vitals', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('appointment_id')->nullable();
            $table->integer('recorded_by');
            $table->string('blood_pressure', 20)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('blood_sugar', 6, 2)->nullable();
            $table->decimal('temperature_f', 5, 2)->nullable();
            $table->integer('pulse')->nullable();
            $table->integer('spo2')->nullable();
            $table->timestamp('recorded_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->index('patient_id', 'patient_id');
            $table->foreign('patient_id', 'vitals_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('appointment_id', 'vitals_ibfk_2')->references('id')->on('appointments');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vitals');
    }
};
