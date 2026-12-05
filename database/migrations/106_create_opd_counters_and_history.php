<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8 (additive).
 *  opd_token_counters  one row per clinic/doctor/day holding the last issued number. A token is issued by
 *                      INSERT IGNORE + SELECT ... FOR UPDATE + UPDATE inside the issuing transaction, never MAX()+1.
 *                      Rows are tiny and may be pruned for past dates.
 *  opd_queue_history   append-only record of every queue status/priority change with actor and reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opd_token_counters', function (Blueprint $t) {
            $t->integer('clinic_id');
            $t->integer('doctor_id');
            $t->date('queue_date');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamp('updated_at')->nullable();
            $t->primary(['clinic_id', 'doctor_id', 'queue_date'], 'pk_opd_counter');
        });

        Schema::create('opd_queue_history', function (Blueprint $t) {
            $t->integer('id', true);
            $t->integer('queue_id');
            $t->string('event', 20);                       // ISSUED, STATUS_CHANGE, PRIORITY_CHANGE, LINKED
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->string('from_priority', 20)->nullable();
            $t->string('to_priority', 20)->nullable();
            $t->string('reason', 255)->nullable();
            $t->integer('actor_user_id')->nullable();
            $t->string('actor_role', 20)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['queue_id', 'id'], 'idx_opd_hist_queue');
            $t->foreign('queue_id', 'fk_opd_hist_queue')->references('id')->on('opd_queue')->cascadeOnDelete();
            $t->foreign('actor_user_id', 'fk_opd_hist_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opd_queue_history');
        Schema::dropIfExists('opd_token_counters');
    }
};
