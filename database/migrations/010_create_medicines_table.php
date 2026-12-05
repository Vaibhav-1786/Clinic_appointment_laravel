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
        Schema::create('medicines', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('name', 150);
            $table->string('category', 100)->nullable();
            $table->string('allergen_tags', 255)->nullable();
            $table->decimal('price', 10, 2)->nullable()->default(0.00);
            $table->integer('stock')->nullable()->default(0);
            $table->date('expiry_date')->nullable();
            $table->string('supplier', 150)->nullable();
            $table->string('batch_number', 60)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicines');
    }
};
