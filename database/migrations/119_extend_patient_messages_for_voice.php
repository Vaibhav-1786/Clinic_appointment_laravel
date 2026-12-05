<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: voice-message metadata on the existing patient_messages table (message_type 'audio' + audio_path already exist). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_messages', function (Blueprint $t) {
            $t->string('audio_mime', 60)->nullable();
            $t->integer('audio_size')->nullable();
            $t->unsignedSmallInteger('audio_duration_seconds')->nullable();
            $t->timestamp('audio_deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patient_messages', function (Blueprint $t) {
            $t->dropColumn(['audio_mime', 'audio_size', 'audio_duration_seconds', 'audio_deleted_at']);
        });
    }
};
