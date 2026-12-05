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
        Schema::create('insurance_profiles', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->string('provider', 150);
            $table->string('policy_number', 100);
            $table->string('member_id', 100)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->enum('policy_type', ['Individual', 'Family Floater', 'Group/Employer', 'Government Scheme', 'Other'])->nullable()->default('Individual');
            $table->text('coverage_details')->nullable();
            $table->boolean('is_primary')->nullable()->default(0);
            $table->boolean('is_active')->nullable()->default(1);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('patient_id', 'idx_insurance_patient');
            $table->foreign('patient_id', 'insurance_profiles_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_profiles');
    }
};
