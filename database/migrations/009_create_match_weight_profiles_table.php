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
        Schema::create('match_weight_profiles', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('name', 100)->default('default');
            $table->boolean('is_active')->default(1);
            $table->decimal('location_weight', 5, 2)->default(25.00);
            $table->decimal('specialization_weight', 5, 2)->default(25.00);
            $table->decimal('availability_weight', 5, 2)->default(20.00);
            $table->decimal('capacity_weight', 5, 2)->default(15.00);
            $table->decimal('distance_weight', 5, 2)->default(10.00);
            $table->decimal('doctor_distribution_weight', 5, 2)->default(5.00);
            $table->integer('updated_by_admin_id')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_weight_profiles');
    }
};
