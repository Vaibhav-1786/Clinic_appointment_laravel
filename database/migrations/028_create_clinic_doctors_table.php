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
        Schema::create('clinic_doctors', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('clinic_id');
            $table->integer('doctor_id');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('doctor_id', 'doctor_id');
            $table->unique(['clinic_id', 'doctor_id'], 'uq_clinic_doctor');
            $table->foreign('clinic_id', 'clinic_doctors_ibfk_1')->references('id')->on('clinics')->cascadeOnDelete();
            $table->foreign('doctor_id', 'clinic_doctors_ibfk_2')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_doctors');
    }
};
