<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8 (additive). `notifications` keeps every legacy column. New:
 *  clinic_id            clinic isolation for staff notifications (NULL = not clinic specific, e.g. a patient's own)
 *  priority             normal | high | urgent (display only)
 *  related_type/id      WHAT the notification is about. The link is resolved and authorised at view time, never stored as a URL.
 *  read_at              when it was marked read.
 * notification_user_settings: channel + timing preferences (the per-category toggles stay in notification_preferences).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $t) {
            $t->integer('clinic_id')->nullable()->after('user_id');
            $t->string('priority', 10)->default('normal')->after('category');
            $t->string('related_type', 30)->nullable()->after('message');
            $t->integer('related_id')->nullable()->after('related_type');
            $t->timestamp('read_at')->nullable()->after('archived');
            $t->index(['user_id', 'archived', 'created_at'], 'idx_notif_feed');
            $t->index(['user_id', 'archived', 'is_read'], 'idx_notif_unread');
            $t->foreign('clinic_id', 'fk_notif_clinic')->references('id')->on('clinics')->nullOnDelete();
        });

        Schema::create('notification_user_settings', function (Blueprint $t) {
            $t->integer('id', true);
            $t->integer('user_id');
            $t->boolean('email_enabled')->default(1);
            $t->time('quiet_start')->nullable();
            $t->time('quiet_end')->nullable();
            $t->unsignedSmallInteger('reminder_lead_hours')->nullable();
            $t->timestamp('updated_at')->nullable();
            $t->unique('user_id', 'uq_notif_settings_user');
            $t->foreign('user_id', 'fk_notif_settings_user')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_user_settings');
        Schema::table('notifications', function (Blueprint $t) {
            $t->dropForeign('fk_notif_clinic');
            $t->dropIndex('idx_notif_unread');
            $t->dropIndex('idx_notif_feed');
            $t->dropColumn(['clinic_id', 'priority', 'related_type', 'related_id', 'read_at']);
        });
    }
};
