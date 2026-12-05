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
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('payment_id');
            $table->string('gateway_reference', 100)->nullable();
            $table->text('raw_response')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('payment_id', 'payment_id');
            $table->foreign('payment_id', 'payment_transactions_ibfk_1')->references('id')->on('payments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
