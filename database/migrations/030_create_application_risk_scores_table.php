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
        Schema::create('application_risk_scores', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('application_id');
            $table->decimal('risk_score', 5, 2);
            $table->enum('risk_level', ['LOW', 'MODERATE', 'HIGH', 'CRITICAL']);
            $table->json('factors')->nullable();
            $table->timestamp('computed_at')->nullable()->useCurrent();
            $table->index(['application_id', 'computed_at'], 'idx_risk_application');
            $table->foreign('application_id', 'application_risk_scores_ibfk_1')->references('id')->on('doctor_applications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_risk_scores');
    }
};
