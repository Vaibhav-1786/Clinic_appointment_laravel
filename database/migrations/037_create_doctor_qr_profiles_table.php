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
        Schema::create('doctor_qr_profiles', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->string('public_token', 64);
            $table->boolean('is_active')->default(1);
            $table->integer('regenerated_count')->default(0);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('doctor_id', 'doctor_id');
            $table->unique('public_token', 'public_token');
            $table->foreign('doctor_id', 'doctor_qr_profiles_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_qr_profiles');
    }
};
