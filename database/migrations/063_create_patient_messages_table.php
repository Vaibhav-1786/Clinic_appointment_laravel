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
        Schema::create('patient_messages', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->enum('sender_role', ['patient', 'doctor']);
            $table->integer('sender_id');
            $table->text('message');
            $table->enum('message_type', ['text', 'audio'])->default('text');
            $table->string('audio_path', 255)->nullable();
            $table->boolean('is_read')->nullable()->default(0);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('appointment_id', 'appointment_id');
            $table->foreign('appointment_id', 'patient_messages_ibfk_1')->references('id')->on('appointments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_messages');
    }
};
