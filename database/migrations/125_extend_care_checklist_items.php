<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M6 completion — care checklist (additive): pending/completed/skipped status, responsible user, and an append-only history table. is_done/done_at stay in sync for old code. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('care_checklist_items', function (Blueprint $table) {
            $table->string('status', 10)->default('pending')->after('category');
            $table->integer('clinic_id')->nullable()->after('doctor_id');
            $table->integer('created_by_user_id')->nullable()->after('clinic_id');
            $table->integer('status_changed_by_user_id')->nullable()->after('done_at');
            $table->timestamp('status_changed_at')->nullable()->after('status_changed_by_user_id');
            $table->string('skipped_reason', 250)->nullable()->after('status_changed_at');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->index(['appointment_id', 'status'], 'idx_checklist_appt_status');
            $table->index(['patient_id', 'status'], 'idx_checklist_patient_status');
        });
        // Additive enum extension: the original five values are kept; 'administrative' is added for front-desk items.
        DB::statement("ALTER TABLE care_checklist_items MODIFY category ENUM('lifestyle','follow_up','medication','warning_sign','other','administrative') NULL DEFAULT 'other'");
        DB::table('care_checklist_items')->where('is_done', 1)->update(['status' => 'completed', 'status_changed_at' => DB::raw('COALESCE(done_at, created_at)')]);
        DB::statement('UPDATE care_checklist_items c JOIN appointments a ON a.id = c.appointment_id SET c.clinic_id = a.clinic_id WHERE c.clinic_id IS NULL');

        Schema::create('care_checklist_events', function (Blueprint $table) {
            $table->id();
            $table->integer('item_id');
            $table->string('event', 20);                       // created | status_changed | edited | removed
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10)->nullable();
            $table->integer('actor_user_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('note', 250)->nullable();           // never clinical free text beyond the user's own skip reason
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('item_id', 'fk_checklist_events_item')->references('id')->on('care_checklist_items')->restrictOnDelete();
            $table->index(['item_id', 'id'], 'idx_checklist_events_item');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_checklist_events');
        DB::table('care_checklist_items')->where('category', 'administrative')->update(['category' => 'other']);   // keep the rows, fold the new value back
        DB::statement("ALTER TABLE care_checklist_items MODIFY category ENUM('lifestyle','follow_up','medication','warning_sign','other') NULL DEFAULT 'other'");
        Schema::table('care_checklist_items', function (Blueprint $table) {
            $table->dropIndex('idx_checklist_appt_status');
            $table->dropIndex('idx_checklist_patient_status');
            $table->dropColumn(['status', 'clinic_id', 'created_by_user_id', 'status_changed_by_user_id', 'status_changed_at', 'skipped_reason', 'updated_at']);
        });
    }
};
