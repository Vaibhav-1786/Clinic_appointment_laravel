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
        Schema::create('doctor_applications', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('status', ['PENDING', 'UNDER_REVIEW', 'APPROVED', 'REJECTED'])->default('PENDING');
            $table->string('full_name', 150);
            $table->string('first_name', 80)->nullable();
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->date('dob')->nullable();
            $table->enum('gender', ['Male', 'Female', 'Other'])->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->integer('state_id')->nullable();
            $table->integer('city_id')->nullable();
            $table->integer('area_id')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->string('specialization', 150)->nullable();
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
            $table->integer('existing_clinic_id')->nullable();
            $table->string('clinic_name', 200)->nullable();
            $table->enum('org_type', ['clinic', 'hospital', 'diagnostic_center', 'multi_speciality_hospital', 'other'])->nullable();
            $table->integer('clinic_state_id')->nullable();
            $table->integer('clinic_city_id')->nullable();
            $table->integer('clinic_area_id')->nullable();
            $table->string('clinic_address', 255)->nullable();
            $table->string('clinic_pincode', 12)->nullable();
            $table->string('map_location', 255)->nullable();
            $table->string('clinic_phone', 20)->nullable();
            $table->string('clinic_email', 150)->nullable();
            $table->string('clinic_emergency_contact', 20)->nullable();
            $table->string('clinic_website', 255)->nullable();
            $table->time('opening_time')->nullable();
            $table->time('closing_time')->nullable();
            $table->string('working_days', 100)->nullable();
            $table->boolean('emergency_service')->nullable()->default(0);
            $table->integer('consultation_rooms')->nullable();
            $table->integer('beds')->nullable();
            $table->text('facilities')->nullable();
            $table->text('about')->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->integer('created_by_admin_id')->nullable();
            $table->integer('reviewed_by_admin_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->integer('resulting_doctor_id')->nullable();
            $table->integer('resulting_clinic_id')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('existing_clinic_id', 'existing_clinic_id');
            $table->index('status', 'idx_app_status');
            $table->index('resulting_clinic_id', 'resulting_clinic_id');
            $table->index('resulting_doctor_id', 'resulting_doctor_id');
            $table->foreign('existing_clinic_id', 'doctor_applications_ibfk_1')->references('id')->on('clinics');
            $table->foreign('resulting_doctor_id', 'doctor_applications_ibfk_2')->references('id')->on('doctors');
            $table->foreign('resulting_clinic_id', 'doctor_applications_ibfk_3')->references('id')->on('clinics');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_applications');
    }
};
