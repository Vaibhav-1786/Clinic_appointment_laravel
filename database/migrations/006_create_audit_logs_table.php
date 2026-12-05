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
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id')->nullable();
            $table->string('role', 20)->nullable();
            $table->string('action', 150)->nullable();
            $table->string('module', 50)->nullable();
            $table->integer('clinic_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->string('ip_address', 50)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['role', 'module', 'created_at'], 'idx_audit_filters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
