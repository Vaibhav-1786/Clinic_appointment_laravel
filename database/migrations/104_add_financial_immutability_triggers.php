<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Milestone 7: database-level protection for financial records (works even if application code is bypassed).
 *   - payments / invoices / invoice_events can never be DELETEd; invoice_events can never be UPDATEd.
 *   - A payment's amount, invoice, kind, method and number can never change (a mistake is corrected with a REFUND row).
 *   - Once an invoice leaves DRAFT its number, patient, clinic, appointment and money breakdown are frozen.
 *   - invoice_items can only be inserted/changed/deleted while the parent invoice is DRAFT.
 *   - invoices.active_appointment_key (unique) is maintained here: one live invoice per appointment; VOID frees it.
 *     Legacy duplicates (key NULL) stay NULL so they never collide.
 * DEPLOYMENT NOTE: needs the TRIGGER privilege (and log_bin_trust_function_creators=1 on a binary-logged MySQL for non-SUPER users),
 * the same requirement as the existing appointment-slot triggers. Rollback drops all triggers listed in down().
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'trg_invoice_key_insert', 'trg_invoice_key_update', 'trg_invoice_no_delete', 'trg_payment_no_delete', 'trg_payment_immutable',
        'trg_event_no_delete', 'trg_event_no_update', 'trg_item_insert_guard', 'trg_item_update_guard', 'trg_item_delete_guard',
    ];

    public function up(): void
    {
        $this->down();
        $deny = fn (string $msg) => "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$msg'";

        DB::unprepared("CREATE TRIGGER trg_invoice_key_insert BEFORE INSERT ON invoices FOR EACH ROW BEGIN
            IF NEW.status = 'VOID' THEN SET NEW.active_appointment_key = NULL; ELSE SET NEW.active_appointment_key = CONCAT('A', NEW.appointment_id); END IF; END");
        DB::unprepared("CREATE TRIGGER trg_invoice_key_update BEFORE UPDATE ON invoices FOR EACH ROW BEGIN
            IF OLD.status <> 'DRAFT' AND (NOT (NEW.invoice_number <=> OLD.invoice_number) OR NEW.patient_id <> OLD.patient_id OR NEW.clinic_id <> OLD.clinic_id OR NEW.appointment_id <> OLD.appointment_id
                OR NOT (NEW.subtotal <=> OLD.subtotal) OR NOT (NEW.discount <=> OLD.discount) OR NOT (NEW.tax_gst <=> OLD.tax_gst) OR NOT (NEW.total_amount <=> OLD.total_amount)) THEN
                {$deny('Issued invoices are immutable; void and reissue instead')}; END IF;
            IF NEW.status = 'VOID' THEN SET NEW.active_appointment_key = NULL; ELSE SET NEW.active_appointment_key = OLD.active_appointment_key; END IF; END");
        DB::unprepared("CREATE TRIGGER trg_invoice_no_delete BEFORE DELETE ON invoices FOR EACH ROW {$deny('Invoices cannot be deleted; void them')}");
        DB::unprepared("CREATE TRIGGER trg_payment_no_delete BEFORE DELETE ON payments FOR EACH ROW {$deny('Payments are append-only and cannot be deleted')}");
        DB::unprepared("CREATE TRIGGER trg_payment_immutable BEFORE UPDATE ON payments FOR EACH ROW BEGIN
            IF NEW.amount <> OLD.amount OR NEW.invoice_id <> OLD.invoice_id OR NEW.kind <> OLD.kind OR NEW.method <> OLD.method OR NOT (NEW.payment_id <=> OLD.payment_id)
                OR (OLD.receipt_number IS NOT NULL AND NOT (NEW.receipt_number <=> OLD.receipt_number)) THEN {$deny('Payment amounts and identity cannot be changed; record a refund instead')}; END IF; END");
        DB::unprepared("CREATE TRIGGER trg_event_no_delete BEFORE DELETE ON invoice_events FOR EACH ROW {$deny('Financial history is append-only')}");
        DB::unprepared("CREATE TRIGGER trg_event_no_update BEFORE UPDATE ON invoice_events FOR EACH ROW {$deny('Financial history is append-only')}");
        foreach (['insert' => 'NEW', 'update' => 'NEW', 'delete' => 'OLD'] as $op => $row) {
            $when = $op === 'update' ? ' OR (SELECT status FROM invoices WHERE id = OLD.invoice_id) <> \'DRAFT\'' : '';
            DB::unprepared('CREATE TRIGGER trg_item_'.$op.'_guard BEFORE '.strtoupper($op)." ON invoice_items FOR EACH ROW BEGIN
                IF (SELECT status FROM invoices WHERE id = {$row}.invoice_id) <> 'DRAFT'{$when} THEN {$deny('Invoice lines can only change while the invoice is a draft')}; END IF; END");
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $t) {
            DB::unprepared("DROP TRIGGER IF EXISTS $t");
        }
    }
};
