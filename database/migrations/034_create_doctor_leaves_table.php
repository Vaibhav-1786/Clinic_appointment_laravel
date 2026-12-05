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
        Schema::create('doctor_leaves', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->date('leave_date');
            $table->string('reason', 255)->nullable();
            $table->unique(['doctor_id', 'leave_date'], 'uq_leave');
            $table->foreign('doctor_id', 'doctor_leaves_ibfk_1')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_leaves');
    }
};
