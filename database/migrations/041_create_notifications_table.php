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
        Schema::create('notifications', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('type', 50)->nullable();
            $table->string('category', 30)->default('system');
            $table->string('title', 150)->nullable();
            $table->text('message')->nullable();
            $table->boolean('is_read')->nullable()->default(0);
            $table->boolean('archived')->default(0);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['user_id', 'category', 'is_read'], 'idx_notif_user_category');
            $table->foreign('user_id', 'notifications_ibfk_1')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
