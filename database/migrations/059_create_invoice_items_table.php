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
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('invoice_id');
            $table->enum('item_type', ['consultation', 'medicine', 'lab', 'other']);
            $table->string('description', 255)->nullable();
            $table->integer('quantity')->nullable()->default(1);
            $table->decimal('unit_price', 10, 2)->nullable()->default(0.00);
            $table->decimal('line_total', 10, 2)->nullable()->default(0.00);
            $table->index('invoice_id', 'invoice_id');
            $table->foreign('invoice_id', 'invoice_items_ibfk_1')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
