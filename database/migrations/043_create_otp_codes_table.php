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
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('role', 20);
            $table->string('pending_token', 64);
            $table->string('otp_hash', 255);
            $table->text('extra_claims')->nullable();
            $table->text('response_payload')->nullable();
            $table->string('purpose', 20)->default('login');
            $table->integer('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('pending_token', 'idx_otp_pending');
            $table->unique('pending_token', 'pending_token');
            $table->index('user_id', 'user_id');
            $table->foreign('user_id', 'otp_codes_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
