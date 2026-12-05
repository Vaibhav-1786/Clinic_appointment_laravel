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
        Schema::create('care_checklist_items', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->integer('patient_id');
            $table->integer('doctor_id');
            $table->string('item_text', 255);
            $table->enum('category', ['lifestyle', 'follow_up', 'medication', 'warning_sign', 'other'])->nullable()->default('other');
            $table->date('due_date')->nullable();
            $table->boolean('is_done')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('doctor_id', 'doctor_id');
            $table->index('appointment_id', 'idx_checklist_appointment');
            $table->index('patient_id', 'idx_checklist_patient');
            $table->foreign('appointment_id', 'care_checklist_items_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('patient_id', 'care_checklist_items_ibfk_2')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('doctor_id', 'care_checklist_items_ibfk_3')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_checklist_items');
    }
};
