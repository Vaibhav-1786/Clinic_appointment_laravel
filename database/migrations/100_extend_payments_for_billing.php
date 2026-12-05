<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): payment kind (payment/refund), references, idempotency, verification source, receipt number.
 * Existing methods Cash/UPI/Card/Online Payment are kept; BANK_TRANSFER and OTHER are added.
 * EVERY existing payment row is marked verification = LEGACY_UNVERIFIED: nobody can show that the original application
 * verified it with a provider, so we never label it provider-verified. New rows are MANUAL unless a real provider
 * integration (none exists) marks them PROVIDER_VERIFIED.
 * ROLLBACK refuses while rows use BANK_TRANSFER/OTHER or REFUND kind (data would be lost).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payments MODIFY method ENUM('Cash','UPI','Card','Online Payment','BANK_TRANSFER','OTHER') NOT NULL");
        Schema::table('payments', function (Blueprint $t) {
            $t->enum('kind', ['PAYMENT', 'REFUND'])->default('PAYMENT')->after('status');
            $t->integer('refund_of_payment_id')->nullable()->after('kind');
            $t->enum('payer_type', ['PATIENT', 'INSURER'])->default('PATIENT')->after('refund_of_payment_id');
            $t->enum('verification', ['MANUAL', 'PROVIDER_VERIFIED', 'LEGACY_UNVERIFIED'])->default('MANUAL')->after('payer_type');
            $t->string('reference', 100)->nullable()->after('verification');
            $t->string('notes', 255)->nullable()->after('reference');
            $t->string('idempotency_key', 64)->nullable()->after('notes');
            $t->string('receipt_number', 30)->nullable()->after('idempotency_key');
            $t->integer('recorded_by_user_id')->nullable()->after('receipt_number');
            $t->unique(['invoice_id', 'idempotency_key'], 'uq_payment_idempotency');
            $t->unique('receipt_number', 'uq_payment_receipt');
            $t->index(['invoice_id', 'kind'], 'idx_payment_invoice_kind');
            $t->index('transaction_date', 'idx_payment_date');
            $t->foreign('refund_of_payment_id', 'payments_refund_fk')->references('id')->on('payments')->restrictOnDelete();
        });
        DB::table('payments')->update(['verification' => 'LEGACY_UNVERIFIED']);
    }

    public function down(): void
    {
        if (DB::table('payments')->whereIn('method', ['BANK_TRANSFER', 'OTHER'])->orWhere('kind', 'REFUND')->exists()) {
            throw new RuntimeException('Cannot roll back: payments contain BANK_TRANSFER/OTHER methods or REFUND rows created after Milestone 7.');
        }
        Schema::table('payments', function (Blueprint $t) {
            $t->dropForeign('payments_refund_fk');
            $t->dropUnique('uq_payment_idempotency');
            $t->dropUnique('uq_payment_receipt');
            $t->dropIndex('idx_payment_invoice_kind');
            $t->dropIndex('idx_payment_date');
            $t->dropColumn(['kind', 'refund_of_payment_id', 'payer_type', 'verification', 'reference', 'notes', 'idempotency_key', 'receipt_number', 'recorded_by_user_id']);
        });
        DB::statement("ALTER TABLE payments MODIFY method ENUM('Cash','UPI','Card','Online Payment') NOT NULL");
    }
};
