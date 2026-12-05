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
        Schema::create('dashboard_widget_prefs', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('widget_key', 60);
            $table->boolean('visible')->default(1);
            $table->integer('sort_order')->default(0);
            $table->enum('layout', ['compact', 'comfortable'])->default('comfortable');
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique(['user_id', 'widget_key'], 'uq_user_widget');
            $table->foreign('user_id', 'dashboard_widget_prefs_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_widget_prefs');
    }
};
