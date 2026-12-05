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
        Schema::create('receptionist_department_access', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('receptionist_id');
            $table->string('department', 100);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique(['receptionist_id', 'department'], 'uq_receptionist_department');
            $table->foreign('receptionist_id', 'receptionist_department_access_ibfk_1')->references('id')->on('receptionists')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receptionist_department_access');
    }
};
