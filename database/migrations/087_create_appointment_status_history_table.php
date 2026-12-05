<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Append-only history of everything that happens to an appointment (who, when, from/to). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_status_history', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('appointment_id');
            $table->enum('event', ['BOOKED', 'STATUS_CHANGE', 'RESCHEDULED', 'CANCELLED', 'REMINDER_SENT']);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->integer('changed_by_user_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('note', 255)->nullable();
            $table->date('old_date')->nullable();
            $table->time('old_time')->nullable();
            $table->date('new_date')->nullable();
            $table->time('new_time')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['appointment_id', 'created_at'], 'idx_ash_appointment');
            $table->foreign('appointment_id', 'fk_ash_appointment')->references('id')->on('appointments')->cascadeOnDelete();
            $table->foreign('changed_by_user_id', 'fk_ash_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_history');
    }
};
