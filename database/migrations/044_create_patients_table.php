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
        Schema::create('patients', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('patient_code', 20);
            $table->string('full_name', 150);
            $table->date('dob')->nullable();
            $table->enum('gender', ['Male', 'Female', 'Other'])->nullable();
            $table->string('address', 255)->nullable();
            $table->integer('state_id')->nullable();
            $table->integer('city_id')->nullable();
            $table->integer('area_id')->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->text('allergies')->nullable();
            $table->string('emergency_contact', 20)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('area_id', 'area_id');
            $table->index('city_id', 'city_id');
            $table->unique('patient_code', 'patient_code');
            $table->index('state_id', 'state_id');
            $table->unique('user_id', 'user_id');
            $table->foreign('user_id', 'patients_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('state_id', 'patients_ibfk_2')->references('id')->on('states');
            $table->foreign('city_id', 'patients_ibfk_3')->references('id')->on('cities');
            $table->foreign('area_id', 'patients_ibfk_4')->references('id')->on('areas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
