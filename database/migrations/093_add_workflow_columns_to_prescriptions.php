<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 6 (additive): prescription lifecycle (draft -> finalized -> cancelled).
 * Legacy rows were final the moment they were created in the original application, so existing rows are marked
 * 'finalized' (finalized_at = created_at, or the prescription date when created_at is NULL). That is the ONLY data change this migration makes. They carry no
 * content_hash (it did not exist) and are shown as "legacy" by the integrity check. New rows default to 'draft'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->enum('status', ['draft', 'finalized', 'cancelled'])->default('finalized')->after('notes');
            $table->timestamp('finalized_at')->nullable()->after('status');
            $table->integer('finalized_by_user_id')->nullable()->after('finalized_at');
            $table->char('content_hash', 64)->nullable()->after('finalized_by_user_id');
            $table->string('interaction_status', 20)->nullable()->after('content_hash');
            $table->json('interaction_snapshot')->nullable()->after('interaction_status');
            $table->string('interaction_ack_reason', 255)->nullable()->after('interaction_snapshot');
            $table->timestamp('cancelled_at')->nullable()->after('interaction_ack_reason');
            $table->string('cancel_reason', 255)->nullable()->after('cancelled_at');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->index(['patient_id', 'status'], 'idx_rx_patient_status');
        });

        // created_at is nullable in the original schema: fall back to the prescription date rather than leave a finalized row without a timestamp.
        DB::table('prescriptions')->update(['finalized_at' => DB::raw('COALESCE(created_at, CAST(prescription_date AS DATETIME))')]);

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->enum('status', ['draft', 'finalized', 'cancelled'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropIndex('idx_rx_patient_status');
            $table->dropColumn(['status', 'finalized_at', 'finalized_by_user_id', 'content_hash', 'interaction_status',
                'interaction_snapshot', 'interaction_ack_reason', 'cancelled_at', 'cancel_reason', 'updated_at']);
        });
    }
};
