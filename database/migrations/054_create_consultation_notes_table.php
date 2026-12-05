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
        Schema::create('consultation_notes', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->integer('doctor_id');
            $table->integer('patient_id');
            $table->text('chief_complaint')->nullable();
            $table->text('examination')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->text('follow_up')->nullable();
            $table->enum('source', ['typed', 'voice', 'template'])->default('typed');
            $table->integer('template_id')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('appointment_id', 'appointment_id');
            $table->index('doctor_id', 'doctor_id');
            $table->index('patient_id', 'idx_consult_patient');
            $table->index('template_id', 'template_id');
            $table->foreign('appointment_id', 'consultation_notes_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('doctor_id', 'consultation_notes_ibfk_2')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('patient_id', 'consultation_notes_ibfk_3')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('template_id', 'consultation_notes_ibfk_4')->references('id')->on('doctor_note_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_notes');
    }
};
