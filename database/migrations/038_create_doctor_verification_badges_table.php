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
        Schema::create('doctor_verification_badges', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->enum('badge_type', ['VERIFIED_DOCTOR', 'DOCUMENTS_VERIFIED', 'ORGANIZATION_VERIFIED', 'PROFILE_VERIFIED']);
            $table->boolean('is_granted')->default(1);
            $table->integer('granted_by_admin_id')->nullable();
            $table->timestamp('granted_at')->nullable()->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->index('granted_by_admin_id', 'granted_by_admin_id');
            $table->unique(['doctor_id', 'badge_type'], 'uq_doctor_badge');
            $table->foreign('doctor_id', 'doctor_verification_badges_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('granted_by_admin_id', 'doctor_verification_badges_ibfk_2')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_verification_badges');
    }
};
