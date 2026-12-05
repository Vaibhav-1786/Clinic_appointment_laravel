<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: link generated slots to the schedule. The existing unique key uq_reminder_slot keeps slot generation idempotent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicine_reminder_logs', function (Blueprint $t) {
            $t->integer('schedule_id')->nullable();
            $t->dateTime('scheduled_at')->nullable();      // UTC instant of the slot
            $t->timestamp('notified_at')->nullable();
            $t->index(['status', 'scheduled_at'], 'idx_reminder_status_due');
            $t->foreign('schedule_id', 'fk_reminderlog_schedule')->references('id')->on('medicine_reminder_schedules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('medicine_reminder_logs', function (Blueprint $t) {
            $t->dropForeign('fk_reminderlog_schedule');
            $t->dropIndex('idx_reminder_status_due');
            $t->dropColumn(['schedule_id', 'scheduled_at', 'notified_at']);
        });
    }
};
