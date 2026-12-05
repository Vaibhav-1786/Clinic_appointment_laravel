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
        Schema::create('id_counters', function (Blueprint $table) {
            $table->string('counter_key', 30);
            $table->integer('next_value')->default(1);
            $table->primary(['counter_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_counters');
    }
};
