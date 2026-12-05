<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7: financial records must never disappear because a parent row was deleted.
 *   invoices.appointment_id          CASCADE -> RESTRICT   (deleting an appointment used to delete its invoices)
 *   invoice_items.invoice_id         CASCADE -> RESTRICT
 *   payments.invoice_id              CASCADE -> RESTRICT   (deleting an invoice used to delete its payments)
 *   payment_transactions.payment_id  CASCADE -> RESTRICT
 * No data changes. A delete that would have cascaded now fails with a foreign-key error instead.
 * ROLLBACK restores the original CASCADE behaviour (the original constraint names are kept).
 */
return new class extends Migration
{
    private const FKS = [
        ['invoices', 'invoices_ibfk_1', 'appointment_id', 'appointments'],
        ['invoice_items', 'invoice_items_ibfk_1', 'invoice_id', 'invoices'],
        ['payments', 'payments_ibfk_1', 'invoice_id', 'invoices'],
        ['payment_transactions', 'payment_transactions_ibfk_1', 'payment_id', 'payments'],
    ];

    public function up(): void
    {
        $this->swap(false);
    }

    public function down(): void
    {
        $this->swap(true);
    }

    private function swap(bool $cascade): void
    {
        foreach (self::FKS as [$table, $name, $col, $ref]) {
            Schema::table($table, function (Blueprint $t) use ($name, $col, $ref, $cascade) {
                $t->dropForeign($name);
                $fk = $t->foreign($col, $name)->references('id')->on($ref);
                $cascade ? $fk->cascadeOnDelete() : $fk->restrictOnDelete();
            });
        }
    }
};
