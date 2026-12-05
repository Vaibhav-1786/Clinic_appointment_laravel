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
        Schema::create('lab_orders', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->integer('doctor_id');
            $table->integer('patient_id');
            $table->integer('lab_test_id');
            $table->string('instructions', 255)->nullable();
            $table->enum('status', ['ordered', 'sample_collected', 'completed', 'cancelled'])->nullable()->default('ordered');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->index('lab_test_id', 'lab_test_id');
            $table->foreign('appointment_id', 'lab_orders_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('lab_test_id', 'lab_orders_ibfk_2')->references('id')->on('lab_tests');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_orders');
    }
};
