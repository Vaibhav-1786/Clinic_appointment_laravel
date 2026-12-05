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
        Schema::create('appointment_forecasts', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('scope_type', ['CITY', 'SPECIALIZATION', 'CLINIC', 'GLOBAL']);
            $table->string('scope_value', 150)->nullable();
            $table->date('forecast_period_start');
            $table->date('forecast_period_end');
            $table->decimal('historical_avg_volume', 10, 2)->nullable();
            $table->decimal('predicted_volume', 10, 2);
            $table->decimal('predicted_change_pct', 6, 2)->nullable();
            $table->decimal('confidence_pct', 5, 2);
            $table->string('recommendation_text', 500)->nullable();
            $table->json('factors')->nullable();
            $table->timestamp('generated_at')->nullable()->useCurrent();
            $table->index(['scope_type', 'scope_value', 'forecast_period_start'], 'idx_forecast_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_forecasts');
    }
};
