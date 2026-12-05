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
        Schema::create('sos_alerts', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('clinic_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->enum('status', ['SENT', 'ACKNOWLEDGED', 'RESOLVED'])->default('SENT');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('clinic_id', 'clinic_id');
            $table->index('patient_id', 'idx_sos_patient');
            $table->foreign('patient_id', 'sos_alerts_ibfk_1')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('clinic_id', 'sos_alerts_ibfk_2')->references('id')->on('clinics')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sos_alerts');
    }
};
