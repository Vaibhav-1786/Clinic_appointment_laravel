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
        Schema::create('drug_interactions', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('medicine_a_id');
            $table->integer('medicine_b_id');
            $table->enum('severity', ['mild', 'moderate', 'severe'])->nullable()->default('moderate');
            $table->string('description', 255)->nullable();
            $table->index('medicine_b_id', 'medicine_b_id');
            $table->unique(['medicine_a_id', 'medicine_b_id'], 'uq_pair');
            $table->foreign('medicine_a_id', 'drug_interactions_ibfk_1')->references('id')->on('medicines')->cascadeOnDelete();
            $table->foreign('medicine_b_id', 'drug_interactions_ibfk_2')->references('id')->on('medicines')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drug_interactions');
    }
};
