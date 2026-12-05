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
        Schema::create('user_permission_overrides', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('permission_key', 80);
            $table->boolean('granted');
            $table->integer('granted_by_user_id')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('permission_key', 'permission_key');
            $table->unique(['user_id', 'permission_key'], 'uq_user_permission');
            $table->foreign('user_id', 'user_permission_overrides_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('permission_key', 'user_permission_overrides_ibfk_2')->references('permission_key')->on('permissions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permission_overrides');
    }
};
