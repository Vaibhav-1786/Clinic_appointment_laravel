<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8 (additive). Appointment reminders deliberately do NOT reuse medicine_reminder_logs / reminder_escalation_tasks
 * (those belong to the future medicine-reminder feature).
 *
 *  appointment_reminders          one row per appointment, kind (CONFIRMATION / UPCOMING / ESCALATION) and cycle - UNIQUE, so a reminder can never be duplicated
 *                                 (a reschedule starts a new cycle, which is how a moved appointment is legitimately reminded again).
 *                                 ESCALATION rows double as the receptionist follow-up task (task_status).
 *  notification_deliveries        one row per message and channel (in_app / email). UNIQUE (subject_type, subject_id, channel) prevents duplicate
 *                                 delivery of the same reminder/campaign recipient. Holds the content so a failed e-mail can be retried.
 *                                 Status: PENDING (waiting, e.g. quiet hours / retry) -> QUEUED (handed to the mail queue; NOT delivered)
 *                                 -> SENT (the mail transport accepted it / the in-app row exists) | FAILED | SKIPPED | CANCELLED.
 *                                 "Delivered to the inbox" is never recorded: SMTP gives no such evidence.
 *  notification_delivery_attempts every try, with its outcome.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reminders', function (Blueprint $t) {
            $t->integer('id', true);
            $t->integer('appointment_id');
            $t->integer('clinic_id');
            $t->integer('patient_id');
            $t->enum('kind', ['CONFIRMATION', 'UPCOMING', 'ESCALATION']);
            $t->unsignedSmallInteger('cycle')->default(1);               // 1 + number of reschedulings: a moved appointment gets a fresh reminder cycle
            $t->enum('status', ['PENDING', 'QUEUED', 'SENT', 'FAILED', 'SKIPPED', 'CANCELLED'])->default('PENDING');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('skip_reason', 80)->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->string('risk_level', 10)->nullable();
            $t->enum('task_status', ['OPEN', 'CALLED', 'RESOLVED'])->nullable();
            $t->string('task_note', 255)->nullable();
            $t->integer('resolved_by_user_id')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->unique(['appointment_id', 'kind', 'cycle'], 'uq_reminder_appt_kind');
            $t->index(['clinic_id', 'kind', 'task_status'], 'idx_reminder_task');
            $t->index(['clinic_id', 'status'], 'idx_reminder_status');
            $t->foreign('appointment_id', 'fk_reminder_appointment')->references('id')->on('appointments')->cascadeOnDelete();
            $t->foreign('clinic_id', 'fk_reminder_clinic')->references('id')->on('clinics')->cascadeOnDelete();
            $t->foreign('patient_id', 'fk_reminder_patient')->references('id')->on('patients')->cascadeOnDelete();
            $t->foreign('resolved_by_user_id', 'fk_reminder_resolver')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('notification_deliveries', function (Blueprint $t) {
            $t->bigInteger('id', true);
            $t->integer('user_id');
            $t->integer('clinic_id')->nullable();
            $t->string('subject_type', 30)->nullable();
            $t->integer('subject_id')->nullable();
            $t->enum('channel', ['in_app', 'email']);
            $t->string('category', 30);
            $t->string('type', 50)->nullable();
            $t->string('title', 150);
            $t->text('body');
            $t->enum('status', ['PENDING', 'QUEUED', 'SENT', 'FAILED', 'SKIPPED', 'CANCELLED'])->default('PENDING');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->unsignedTinyInteger('max_attempts')->default(3);
            $t->timestamp('next_attempt_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->string('skip_reason', 80)->nullable();
            $t->integer('notification_id')->nullable();
            $t->timestamp('queued_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
            $t->unique(['subject_type', 'subject_id', 'channel'], 'uq_delivery_subject');
            $t->index(['status', 'next_attempt_at'], 'idx_delivery_due');
            $t->index(['user_id', 'created_at'], 'idx_delivery_user');
            $t->index(['clinic_id', 'status'], 'idx_delivery_clinic');
            $t->foreign('user_id', 'fk_delivery_user')->references('id')->on('users')->cascadeOnDelete();
            $t->foreign('clinic_id', 'fk_delivery_clinic')->references('id')->on('clinics')->nullOnDelete();
        });

        Schema::create('notification_delivery_attempts', function (Blueprint $t) {
            $t->bigInteger('id', true);
            $t->bigInteger('delivery_id');
            $t->unsignedTinyInteger('attempt_no');
            $t->enum('outcome', ['QUEUED', 'SENT', 'FAILED', 'SKIPPED']);
            $t->string('error', 255)->nullable();
            $t->timestamp('attempted_at')->useCurrent();
            $t->index(['delivery_id', 'id'], 'idx_attempt_delivery');
            $t->foreign('delivery_id', 'fk_attempt_delivery')->references('id')->on('notification_deliveries')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('appointment_reminders');
    }
};
