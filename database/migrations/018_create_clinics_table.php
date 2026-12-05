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
        Schema::create('clinics', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('clinic_code', 20)->nullable();
            $table->string('name', 200);
            $table->enum('type', ['clinic', 'hospital', 'diagnostic_center'])->nullable()->default('clinic');
            $table->enum('org_type', ['clinic', 'hospital', 'diagnostic_center', 'multi_speciality_hospital', 'other'])->default('clinic');
            $table->string('address', 255)->nullable();
            $table->string('pincode', 12)->nullable();
            $table->string('map_location', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('state_id');
            $table->integer('city_id');
            $table->integer('area_id');
            $table->string('contact_number', 20)->nullable();
            $table->string('emergency_contact', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 255)->nullable();
            $table->time('opening_time')->nullable();
            $table->time('closing_time')->nullable();
            $table->string('working_days', 100)->nullable()->default('Mon-Sat');
            $table->boolean('emergency_service')->default(0);
            $table->integer('consultation_rooms')->nullable();
            $table->integer('beds')->nullable();
            $table->text('facilities')->nullable();
            $table->text('about')->nullable();
            $table->enum('status', ['active', 'inactive'])->nullable()->default('active');
            $table->enum('approval_status', ['PENDING', 'APPROVED', 'REJECTED'])->default('APPROVED');
            $table->integer('created_by_admin_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('area_id', 'area_id');
            $table->index('city_id', 'city_id');
            $table->unique('clinic_code', 'clinic_code');
            $table->index(['latitude', 'longitude'], 'idx_clinic_geo');
            $table->index(['state_id', 'city_id', 'area_id'], 'idx_clinic_location');
            $table->foreign('state_id', 'clinics_ibfk_1')->references('id')->on('states');
            $table->foreign('city_id', 'clinics_ibfk_2')->references('id')->on('cities');
            $table->foreign('area_id', 'clinics_ibfk_3')->references('id')->on('areas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinics');
    }
};
