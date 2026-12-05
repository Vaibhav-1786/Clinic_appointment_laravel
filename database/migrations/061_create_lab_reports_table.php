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
        Schema::create('lab_reports', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('lab_order_id');
            $table->string('result_value', 150)->nullable();
            $table->string('result_file_path', 255)->nullable();
            $table->timestamp('reported_at')->nullable()->useCurrent();
            $table->index('lab_order_id', 'lab_order_id');
            $table->foreign('lab_order_id', 'lab_reports_ibfk_1')->references('id')->on('lab_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_reports');
    }
};
