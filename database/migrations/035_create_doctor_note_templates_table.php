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
        Schema::create('doctor_note_templates', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->integer('clinic_id')->nullable();
            $table->string('title', 150);
            $table->text('chief_complaint')->nullable();
            $table->text('examination')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->text('follow_up')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index('clinic_id', 'clinic_id');
            $table->index('doctor_id', 'idx_template_doctor');
            $table->foreign('doctor_id', 'doctor_note_templates_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'doctor_note_templates_ibfk_2')->references('id')->on('clinics')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_note_templates');
    }
};
