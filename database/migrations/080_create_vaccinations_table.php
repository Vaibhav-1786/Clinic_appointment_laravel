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
        Schema::create('vaccinations', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->string('vaccine_name', 150)->nullable();
            $table->integer('dose_number')->nullable();
            $table->date('date_given')->nullable();
            $table->date('next_due_date')->nullable();
            $table->string('given_by', 150)->nullable();
            $table->string('notes', 255)->nullable();
            $table->index('patient_id', 'patient_id');
            $table->foreign('family_member_id', 'fk_vacc_family')->references('id')->on('family_members')->nullOnDelete();
            $table->foreign('patient_id', 'vaccinations_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vaccinations');
    }
};
