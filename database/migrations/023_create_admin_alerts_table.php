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
        Schema::create('admin_alerts', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('severity', ['URGENT', 'ATTENTION', 'INFORMATION']);
            $table->string('alert_type', 60);
            $table->string('title', 200);
            $table->string('description', 500)->nullable();
            $table->string('entity_type', 40)->nullable();
            $table->integer('entity_id')->nullable();
            $table->string('action_label', 60)->nullable();
            $table->string('action_url', 255)->nullable();
            $table->boolean('is_read')->default(0);
            $table->boolean('is_resolved')->default(0);
            $table->integer('resolved_by_admin_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['entity_type', 'entity_id'], 'idx_alert_entity');
            $table->index(['is_resolved', 'is_read', 'severity'], 'idx_alert_state');
            $table->index('resolved_by_admin_id', 'resolved_by_admin_id');
            $table->foreign('resolved_by_admin_id', 'admin_alerts_ibfk_1')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alerts');
    }
};
