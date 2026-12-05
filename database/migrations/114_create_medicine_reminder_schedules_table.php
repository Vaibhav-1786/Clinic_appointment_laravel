<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: the PATIENT's own reminder preferences for a clinician-authored prescription item. Never edits the prescription. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_reminder_schedules', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('prescription_item_id');
            $table->string('times', 120);              // "08:00,20:00" wall-clock in `timezone`
            $table->string('weekdays', 20)->nullable(); // ISO weekdays "1,3,5"; null = every day
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('timezone', 64);
            $table->boolean('is_paused')->default(0);
            $table->boolean('is_active')->default(1);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('prescription_item_id', 'uq_schedule_item');
            $table->index(['is_active', 'is_paused'], 'idx_schedule_active');
            $table->index('patient_id', 'idx_schedule_patient');
            $table->foreign('patient_id', 'fk_schedule_patient')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('prescription_item_id', 'fk_schedule_item')->references('id')->on('prescription_items')->cascadeOnDelete();
            $table->foreign('family_member_id', 'fk_schedule_family')->references('id')->on('family_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_reminder_schedules');
    }
};
