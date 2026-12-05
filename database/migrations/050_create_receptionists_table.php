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
        Schema::create('receptionists', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('receptionist_code', 20)->nullable();
            $table->string('full_name', 150);
            $table->integer('clinic_id')->nullable();
            $table->enum('access_type', ['ALL', 'DEPARTMENT', 'SPECIFIC'])->default('ALL');
            $table->integer('added_by_doctor_id')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->enum('gender', ['Male', 'Female', 'Other'])->nullable();
            $table->date('dob')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('emergency_contact', 20)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique('receptionist_code', 'receptionist_code');
            $table->unique('user_id', 'user_id');
            $table->foreign('user_id', 'receptionists_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receptionists');
    }
};
