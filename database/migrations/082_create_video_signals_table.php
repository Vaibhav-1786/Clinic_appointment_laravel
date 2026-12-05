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
        Schema::create('video_signals', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('session_id');
            $table->enum('sender_role', ['patient', 'doctor']);
            $table->enum('signal_type', ['offer', 'answer', 'ice-candidate', 'leave']);
            $table->text('payload');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['session_id', 'id'], 'idx_signal_session');
            $table->foreign('session_id', 'video_signals_ibfk_1')->references('id')->on('video_sessions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_signals');
    }
};
