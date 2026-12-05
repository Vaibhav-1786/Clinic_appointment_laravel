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
        Schema::create('payments', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('payment_id', 30);
            $table->integer('invoice_id');
            $table->decimal('amount', 10, 2);
            $table->enum('method', ['Cash', 'UPI', 'Card', 'Online Payment']);
            $table->enum('status', ['Pending', 'Paid', 'Partially Paid', 'Refunded', 'Cancelled'])->nullable()->default('Paid');
            $table->timestamp('transaction_date')->nullable()->useCurrent();
            $table->index('invoice_id', 'invoice_id');
            $table->unique('payment_id', 'payment_id');
            $table->foreign('invoice_id', 'payments_ibfk_1')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
