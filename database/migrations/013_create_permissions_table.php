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
        Schema::create('permissions', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('permission_key', 80);
            $table->string('description', 255);
            $table->string('category', 50);
            $table->unique('permission_key', 'permission_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
