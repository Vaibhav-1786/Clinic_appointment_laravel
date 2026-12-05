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
        Schema::create('organization_recommendations', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id')->nullable();
            $table->integer('application_id')->nullable();
            $table->integer('clinic_id');
            $table->decimal('match_score', 5, 2);
            $table->decimal('location_score', 5, 2)->default(0.00);
            $table->decimal('specialization_score', 5, 2)->default(0.00);
            $table->decimal('availability_score', 5, 2)->default(0.00);
            $table->decimal('capacity_score', 5, 2)->default(0.00);
            $table->decimal('distance_score', 5, 2)->default(0.00);
            $table->decimal('distribution_score', 5, 2)->default(0.00);
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->json('reasons')->nullable();
            $table->integer('weight_profile_id')->nullable();
            $table->timestamp('generated_at')->nullable()->useCurrent();
            $table->index('clinic_id', 'clinic_id');
            $table->index(['application_id', 'match_score'], 'idx_reco_application');
            $table->index(['doctor_id', 'match_score'], 'idx_reco_doctor');
            $table->index('weight_profile_id', 'weight_profile_id');
            $table->foreign('doctor_id', 'organization_recommendations_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('application_id', 'organization_recommendations_ibfk_2')->references('id')->on('doctor_applications')->cascadeOnDelete();
            $table->foreign('clinic_id', 'organization_recommendations_ibfk_3')->references('id')->on('clinics')->cascadeOnDelete();
            $table->foreign('weight_profile_id', 'organization_recommendations_ibfk_4')->references('id')->on('match_weight_profiles');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_recommendations');
    }
};
