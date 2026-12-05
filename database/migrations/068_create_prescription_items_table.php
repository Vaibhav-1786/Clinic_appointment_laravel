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
        Schema::create('prescription_items', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('prescription_id');
            $table->integer('medicine_id')->nullable();
            $table->string('medicine_name', 150);
            $table->string('dosage', 50)->nullable();
            $table->string('frequency', 50)->nullable();
            $table->string('duration', 50)->nullable();
            $table->enum('before_after_food', ['before', 'after', 'anytime'])->nullable()->default('after');
            $table->integer('quantity')->nullable()->default(1);
            $table->string('instructions', 255)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('reminder_times', 255)->nullable();
            $table->index('medicine_id', 'medicine_id');
            $table->index('prescription_id', 'prescription_id');
            $table->foreign('prescription_id', 'prescription_items_ibfk_1')->references('id')->on('prescriptions')->cascadeOnDelete();
            $table->foreign('medicine_id', 'prescription_items_ibfk_2')->references('id')->on('medicines');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
    }
};
