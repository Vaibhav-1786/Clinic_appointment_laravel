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
        Schema::create('invoices', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('invoice_number', 30);
            $table->integer('appointment_id');
            $table->integer('patient_id');
            $table->integer('clinic_id');
            $table->decimal('subtotal', 10, 2)->nullable()->default(0.00);
            $table->decimal('discount', 10, 2)->nullable()->default(0.00);
            $table->decimal('tax_gst', 10, 2)->nullable()->default(0.00);
            $table->decimal('total_amount', 10, 2)->nullable()->default(0.00);
            $table->enum('payment_status', ['Pending', 'Paid', 'Partially Paid', 'Refunded', 'Cancelled'])->nullable()->default('Pending');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->index('clinic_id', 'clinic_id');
            $table->unique('invoice_number', 'invoice_number');
            $table->index('patient_id', 'patient_id');
            $table->foreign('appointment_id', 'invoices_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('patient_id', 'invoices_ibfk_2')->references('id')->on('patients');
            $table->foreign('clinic_id', 'invoices_ibfk_3')->references('id')->on('clinics');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
