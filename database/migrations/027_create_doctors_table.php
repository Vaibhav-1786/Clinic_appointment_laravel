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
        Schema::create('doctors', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('doctor_code', 20);
            $table->string('full_name', 150);
            $table->string('first_name', 80)->nullable();
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->date('dob')->nullable();
            $table->enum('gender', ['Male', 'Female', 'Other'])->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->integer('state_id')->nullable();
            $table->integer('city_id')->nullable();
            $table->integer('area_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('specialization', 150)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('qualification', 150)->nullable();
            $table->string('university', 200)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('registration_authority', 150)->nullable();
            $table->year('registration_year')->nullable();
            $table->integer('experience_years')->nullable()->default(0);
            $table->decimal('consultation_fee', 10, 2)->nullable()->default(0.00);
            $table->integer('appointment_duration_minutes')->nullable()->default(15);
            $table->text('bio')->nullable();
            $table->string('languages_known', 255)->nullable();
            $table->enum('verification_status', ['PENDING', 'UNDER_REVIEW', 'APPROVED', 'REJECTED'])->default('APPROVED');
            $table->boolean('is_active')->default(1);
            $table->string('verification_note', 500)->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->integer('created_by_admin_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique('doctor_code', 'doctor_code');
            $table->unique('user_id', 'user_id');
            $table->foreign('user_id', 'doctors_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
