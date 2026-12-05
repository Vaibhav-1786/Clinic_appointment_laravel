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
        Schema::create('lab_tests', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('test_name', 150);
            $table->string('normal_range', 100)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('price', 10, 2)->nullable()->default(0.00);
            $table->enum('status', ['active', 'inactive'])->nullable()->default('active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_tests');
    }
};
