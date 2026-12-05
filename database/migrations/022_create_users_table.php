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
        Schema::create('users', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('role', ['patient', 'receptionist', 'doctor', 'admin']);
            $table->string('email', 150);
            $table->string('phone', 20)->nullable();
            $table->string('google_id', 255)->nullable();
            $table->string('password_hash', 255);
            $table->timestamp('password_changed_at')->nullable();
            $table->boolean('is_active')->nullable()->default(1);
            $table->string('reset_token', 255)->nullable();
            $table->dateTime('reset_token_expires')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->enum('preferred_language', ['en', 'hi', 'gu'])->default('en');
            $table->unique('email', 'email');
            $table->unique('google_id', 'google_id');
            $table->index('reset_token', 'idx_users_reset_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
