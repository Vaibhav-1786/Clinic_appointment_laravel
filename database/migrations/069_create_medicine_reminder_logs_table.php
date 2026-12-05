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
        Schema::create('medicine_reminder_logs', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('prescription_item_id');
            $table->integer('patient_id');
            $table->date('reminder_date');
            $table->time('reminder_time');
            $table->enum('status', ['PENDING', 'TAKEN', 'MISSED', 'SKIPPED'])->nullable()->default('PENDING');
            $table->timestamp('taken_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->boolean('escalated')->default(0);
            $table->timestamp('escalated_at')->nullable();
            $table->index(['patient_id', 'reminder_date'], 'idx_reminder_patient_date');
            $table->unique(['prescription_item_id', 'reminder_date', 'reminder_time'], 'uq_reminder_slot');
            $table->foreign('prescription_item_id', 'medicine_reminder_logs_ibfk_1')->references('id')->on('prescription_items')->cascadeOnDelete();
            $table->foreign('patient_id', 'medicine_reminder_logs_ibfk_2')->references('id')->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_reminder_logs');
    }
};
