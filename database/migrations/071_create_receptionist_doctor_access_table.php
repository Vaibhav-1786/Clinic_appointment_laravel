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
        Schema::create('receptionist_doctor_access', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('receptionist_id');
            $table->integer('doctor_id');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('doctor_id', 'doctor_id');
            $table->unique(['receptionist_id', 'doctor_id'], 'uq_receptionist_doctor');
            $table->foreign('receptionist_id', 'receptionist_doctor_access_ibfk_1')->references('id')->on('receptionists')->cascadeOnDelete();
            $table->foreign('doctor_id', 'receptionist_doctor_access_ibfk_2')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receptionist_doctor_access');
    }
};
