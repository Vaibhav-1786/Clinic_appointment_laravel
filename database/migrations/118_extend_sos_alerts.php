<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: in-app assistance request tracking. latitude/longitude stay in the table and stay UNUSED (no location collection). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE sos_alerts MODIFY status ENUM('SENT','ACKNOWLEDGED','RESOLVED','CANCELLED') NOT NULL DEFAULT 'SENT'");
        Schema::table('sos_alerts', function (Blueprint $t) {
            $t->integer('acknowledged_by_user_id')->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->integer('resolved_by_user_id')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('note', 255)->nullable();
            $t->string('open_key', 30)->nullable();     // "p<id>" while SENT/ACKNOWLEDGED => one open request per patient
            $t->unique('open_key', 'uq_sos_open');
        });
        Schema::create('sos_alert_events', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('sos_alert_id');
            $table->string('event', 20);                  // CREATED | ACKNOWLEDGED | RESOLVED | CANCELLED
            $table->integer('actor_user_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['sos_alert_id', 'id'], 'idx_sos_events');
            $table->foreign('sos_alert_id', 'fk_sosevent_alert')->references('id')->on('sos_alerts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sos_alert_events');
        Schema::table('sos_alerts', function (Blueprint $t) {
            $t->dropUnique('uq_sos_open');
            $t->dropColumn(['acknowledged_by_user_id', 'acknowledged_at', 'resolved_by_user_id', 'resolved_at', 'cancelled_at', 'note', 'open_key']);
        });
        DB::statement("UPDATE sos_alerts SET status = 'RESOLVED' WHERE status = 'CANCELLED'");
        DB::statement("ALTER TABLE sos_alerts MODIFY status ENUM('SENT','ACKNOWLEDGED','RESOLVED') NOT NULL DEFAULT 'SENT'");
    }
};
