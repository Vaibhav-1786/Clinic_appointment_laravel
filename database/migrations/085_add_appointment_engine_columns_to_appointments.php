<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 4 (ADDITIVE): columns the original schema lacks.
 *  - end_time:            end of the reserved interval. Needed for interval-overlap protection
 *                         (the original only stored the start time).
 *  - booking_code:        human-friendly unique booking ID printed on the slip.
 *  - cancellation_reason: why it was cancelled (shown in history and to the patient).
 *  - reminder_sent_at:    set once by the reminder job so a reminder is never sent twice.
 * All columns are NULLable so existing rows stay valid; a separate backfill migration fills them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->time('end_time')->nullable();
            $table->string('booking_code', 20)->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->unique('booking_code', 'uq_appointments_booking_code');
            $table->index(['doctor_id', 'appointment_date', 'status'], 'idx_appt_doctor_day_status');
            $table->index(['clinic_id', 'appointment_date'], 'idx_appt_clinic_day');
            $table->index(['patient_id', 'appointment_date'], 'idx_appt_patient_day');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('idx_appt_patient_day');
            $table->dropIndex('idx_appt_clinic_day');
            $table->dropIndex('idx_appt_doctor_day_status');
            $table->dropUnique('uq_appointments_booking_code');
            $table->dropColumn(['reminder_sent_at', 'cancellation_reason', 'booking_code', 'end_time']);
        });
    }
};
