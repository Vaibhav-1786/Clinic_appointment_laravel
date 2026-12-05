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
        Schema::create('staff_members', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('staff_type', ['nurse', 'pharmacist', 'lab_technician']);
            $table->string('full_name', 150);
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->integer('clinic_id');
            $table->string('department', 100)->nullable();
            $table->string('specialization', 150)->nullable();
            $table->string('working_hours', 100)->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['clinic_id', 'staff_type'], 'idx_staff_clinic_type');
            $table->foreign('clinic_id', 'staff_members_ibfk_1')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
    }
};
