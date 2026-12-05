<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): invoice lifecycle, totals breakdown, discount metadata, insurance link.
 *
 * LEGACY DATA STRATEGY (nothing is deleted or renumbered; ids and invoice_number are untouched):
 *   - legacy_payment_status keeps the ORIGINAL payment_status text for every existing row.
 *   - Pending -> ISSUED, Partially Paid -> PARTIALLY_PAID, Paid -> PAID, Cancelled -> VOID.
 *   - Refunded is NOT converted to PAID or VOID: it becomes REFUNDED (legacy refund state) with needs_review = 1.
 *   - Rows are also flagged needs_review = 1 when the data is ambiguous: any refunded legacy payment, payments that
 *     exceed the total, status/amount disagreements, or several live invoices for one appointment.
 *   - amount_paid / amount_refunded / balance_due are derived from existing payments rows; legacy payment rows with
 *     status 'Refunded' are never counted as money received.
 *   - active_appointment_key (unique) is filled only for the lowest-id live invoice per appointment; later legacy
 *     duplicates get NULL and are flagged, so the unique key can be added without touching any row's identity.
 * ROLLBACK drops every column added here. The original columns are unchanged, so no information is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->enum('status', ['DRAFT', 'ISSUED', 'PARTIALLY_PAID', 'PAID', 'VOID', 'REFUNDED'])->default('DRAFT')->after('payment_status');
            $t->string('legacy_payment_status', 20)->nullable()->after('status');
            $t->boolean('needs_review')->default(false)->after('legacy_payment_status');
            $t->string('review_note', 500)->nullable()->after('needs_review');
            $t->decimal('exempt_amount', 10, 2)->default(0.00)->after('discount');
            $t->decimal('taxable_amount', 10, 2)->default(0.00)->after('exempt_amount');
            $t->decimal('tax_cgst', 10, 2)->default(0.00)->after('tax_gst');
            $t->decimal('tax_sgst', 10, 2)->default(0.00)->after('tax_cgst');
            $t->decimal('tax_igst', 10, 2)->default(0.00)->after('tax_sgst');
            $t->enum('supply_type', ['INTRA', 'INTER'])->default('INTRA')->after('tax_igst');
            $t->boolean('gst_applied')->default(false)->after('supply_type');
            $t->decimal('amount_paid', 10, 2)->default(0.00)->after('total_amount');
            $t->decimal('amount_refunded', 10, 2)->default(0.00)->after('amount_paid');
            $t->decimal('balance_due', 10, 2)->default(0.00)->after('amount_refunded');
            $t->enum('discount_type', ['NONE', 'FIXED', 'PERCENT'])->default('NONE')->after('balance_due');
            $t->decimal('discount_value', 10, 2)->default(0.00)->after('discount_type');
            $t->string('discount_reason', 255)->nullable()->after('discount_value');
            $t->enum('discount_approval', ['NOT_REQUIRED', 'PENDING', 'APPROVED', 'REJECTED'])->default('NOT_REQUIRED')->after('discount_reason');
            $t->integer('discount_authorized_by_user_id')->nullable()->after('discount_approval');
            $t->timestamp('discount_authorized_at')->nullable()->after('discount_authorized_by_user_id');
            $t->integer('created_by_user_id')->nullable()->after('discount_authorized_at');
            $t->timestamp('finalized_at')->nullable()->after('created_by_user_id');
            $t->integer('finalized_by_user_id')->nullable()->after('finalized_at');
            $t->timestamp('voided_at')->nullable()->after('finalized_by_user_id');
            $t->integer('voided_by_user_id')->nullable()->after('voided_at');
            $t->string('void_reason', 255)->nullable()->after('voided_by_user_id');
            $t->integer('insurance_profile_id')->nullable()->after('void_reason');
            $t->string('insurance_provider_snapshot', 150)->nullable()->after('insurance_profile_id');
            $t->string('insurance_claim_reference', 100)->nullable()->after('insurance_provider_snapshot');
            $t->unsignedInteger('version')->default(0)->after('insurance_claim_reference');
            $t->string('active_appointment_key', 24)->nullable()->after('version');
            $t->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate()->after('created_at');
            $t->index(['clinic_id', 'status'], 'idx_invoice_clinic_status');
            $t->index(['patient_id', 'status'], 'idx_invoice_patient_status');
            $t->index('needs_review', 'idx_invoice_review');
            $t->foreign('insurance_profile_id', 'invoices_insurance_fk')->references('id')->on('insurance_profiles')->nullOnDelete();
        });

        // ---- legacy backfill -------------------------------------------------------------------------------
        DB::statement("UPDATE invoices SET legacy_payment_status = payment_status, status = CASE payment_status
            WHEN 'Paid' THEN 'PAID' WHEN 'Partially Paid' THEN 'PARTIALLY_PAID' WHEN 'Cancelled' THEN 'VOID' WHEN 'Refunded' THEN 'REFUNDED' ELSE 'ISSUED' END");
        DB::statement("UPDATE invoices i SET
            i.amount_paid = COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id AND p.status IN ('Paid','Partially Paid')), 0),
            i.amount_refunded = COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id AND p.status = 'Refunded'), 0)");
        DB::statement('UPDATE invoices SET balance_due = GREATEST(COALESCE(total_amount,0) - amount_paid, 0)');
        DB::statement("UPDATE invoices SET discount_type = 'FIXED', discount_value = discount, discount_reason = 'Legacy discount (imported)' WHERE COALESCE(discount,0) > 0");
        DB::statement('UPDATE invoices SET gst_applied = 1 WHERE COALESCE(tax_gst,0) > 0');
        DB::statement('UPDATE invoices SET finalized_at = created_at WHERE status <> \'DRAFT\'');
        DB::statement("UPDATE invoices SET balance_due = 0 WHERE status IN ('VOID','REFUNDED')");

        $flag = fn (string $where, string $note) => DB::statement("UPDATE invoices SET needs_review = 1, review_note = LEFT(CONCAT_WS('; ', review_note, ?), 500) WHERE $where", [$note]);
        $flag("legacy_payment_status = 'Refunded'", 'Legacy status was Refunded: refund details preserved, not converted to PAID or VOID');
        $flag("EXISTS (SELECT 1 FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'Refunded')", 'Has legacy payment rows marked Refunded');
        $flag('amount_paid > COALESCE(total_amount,0) AND amount_paid > 0', 'Payments exceed the invoice total');
        $flag("legacy_payment_status = 'Paid' AND amount_paid <> COALESCE(total_amount,0)", 'Marked Paid but payments do not equal the total');
        $flag("legacy_payment_status = 'Partially Paid' AND (amount_paid <= 0 OR amount_paid >= COALESCE(total_amount,0))", 'Marked Partially Paid but payments disagree');
        $flag("legacy_payment_status = 'Pending' AND amount_paid > 0", 'Marked Pending but has recorded payments');

        DB::statement("UPDATE invoices i JOIN (SELECT MIN(id) AS keep_id FROM invoices WHERE status <> 'VOID' GROUP BY appointment_id) k ON i.id = k.keep_id
            SET i.active_appointment_key = CONCAT('A', i.appointment_id)");
        $flag("status <> 'VOID' AND active_appointment_key IS NULL", 'Several live legacy invoices exist for this appointment');

        Schema::table('invoices', function (Blueprint $t) {
            $t->unique('active_appointment_key', 'uq_invoice_active_appointment');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropUnique('uq_invoice_active_appointment');
            $t->dropForeign('invoices_insurance_fk');
            $t->dropIndex('idx_invoice_clinic_status');
            $t->dropIndex('idx_invoice_patient_status');
            $t->dropIndex('idx_invoice_review');
            $t->dropColumn(['status', 'legacy_payment_status', 'needs_review', 'review_note', 'exempt_amount', 'taxable_amount', 'tax_cgst', 'tax_sgst', 'tax_igst',
                'supply_type', 'gst_applied', 'amount_paid', 'amount_refunded', 'balance_due', 'discount_type', 'discount_value', 'discount_reason', 'discount_approval',
                'discount_authorized_by_user_id', 'discount_authorized_at', 'created_by_user_id', 'finalized_at', 'finalized_by_user_id', 'voided_at', 'voided_by_user_id',
                'void_reason', 'insurance_profile_id', 'insurance_provider_snapshot', 'insurance_claim_reference', 'version', 'active_appointment_key', 'updated_at']);
        });
    }
};
