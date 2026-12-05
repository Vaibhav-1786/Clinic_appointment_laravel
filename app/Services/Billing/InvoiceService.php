<?php

namespace App\Services\Billing;

use App\Models\Appointment;
use App\Models\BillingApproval;
use App\Models\BillingSetting;
use App\Models\Doctor;
use App\Models\InsuranceProfile;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Clinics\DoctorFeeService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Invoice lifecycle:  DRAFT --finalize--> ISSUED --(payments)--> PARTIALLY_PAID <--> PAID ;  DRAFT/ISSUED --admin-approved void--> VOID.
 * Every mutation locks the invoice row (SELECT … FOR UPDATE), re-reads it, checks the state and an optional expected version (stale-form guard),
 * recalculates through InvoiceCalculator only, and writes an invoice_events row. Issued invoices are never edited: void and re-issue.
 */
class InvoiceService
{
    use RetriesOnDeadlock;

    public const MAX_LINES = 50;
    public const BILLABLE_APPOINTMENT_STATUSES = ['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'];

    public function __construct(private readonly InvoiceCalculator $calc, private readonly BillingNumbers $numbers, private readonly FinancialLog $log) {}

    /** @return array{0: Invoice, 1: bool} [invoice, created]. Repeating the call for the same appointment returns the existing live invoice (no duplicate). */
    public function createDraft(Appointment $appointment, User $actor): array
    {
        return $this->tx(function () use ($appointment, $actor) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $existing = Invoice::query()->where('appointment_id', $appt->id)->where('status', '!=', Invoice::VOID)->orderBy('id')->first();
            if ($existing) {
                return [$existing, false];
            }
            if (! in_array($appt->status, self::BILLABLE_APPOINTMENT_STATUSES, true)) {
                throw new BillingException('An invoice can only be created once the patient has checked in or been seen (current status: '.str_replace('_', ' ', strtolower($appt->status)).').');
            }
            $settings = BillingSetting::forClinic($appt->clinic_id);
            $invoice = new Invoice(['appointment_id' => $appt->id, 'patient_id' => $appt->patient_id, 'clinic_id' => $appt->clinic_id]);
            $invoice->forceFill([
                'invoice_number' => $this->numbers->nextFree('INV', 'invoices', 'invoice_number'), 'status' => Invoice::DRAFT, 'payment_status' => 'Pending',
                'gst_applied' => $settings->gst_enabled, 'created_by_user_id' => $actor->id,
            ])->save();
            $this->log->record($invoice, 'CREATED', $actor, null, null, Invoice::DRAFT, 'Draft created');

            return [$invoice->refresh(), true];
        });
    }

    /** Suggests the doctor's listed fee as an editable line. Never automatic: the receptionist confirms what was actually performed. Repeating it adds nothing (unique source_ref). */
    public function addConsultationFee(Invoice $invoice, User $actor, ?int $expectedVersion = null): InvoiceItem
    {
        $appt = Appointment::query()->findOrFail($invoice->appointment_id);
        // Latest fee the doctor saved, for exactly this doctor at exactly this clinic (read fresh from the database; never a copy kept on the invoice).
        $fee = $this->suggestedConsultationFee($appt);
        if ($fee === null) {
            throw new BillingException('This doctor has no consultation fee set for this clinic. Add a charge with the agreed amount instead.');
        }

        return $this->addItem($invoice, $actor, ['item_type' => 'consultation', 'description' => 'Consultation fee', 'quantity' => 1, 'unit_price' => $fee, 'source_ref' => 'consultation:'.$appt->id], $expectedVersion);
    }

    /** The consultation fee to suggest for this appointment ("800.00"), or null when the doctor has none for the appointment's clinic. Read-only. */
    public function suggestedConsultationFee(Appointment $appointment): ?string
    {
        return app(DoctorFeeService::class)->feeAtClinic((int) $appointment->doctor_id, (int) $appointment->clinic_id);
    }

    /** @param array{item_type:string, description:string, quantity:int|string, unit_price:string, tax_category_id?:int|null, source_ref?:string|null} $d */
    public function addItem(Invoice $invoice, User $actor, array $d, ?int $expectedVersion = null): InvoiceItem
    {
        return $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($d, $actor) {
            if ($inv->invoiceItems()->count() >= self::MAX_LINES) {
                throw new BillingException('An invoice can have at most '.self::MAX_LINES.' lines.');
            }
            if (! empty($d['source_ref']) && $inv->invoiceItems()->where('source_ref', $d['source_ref'])->exists()) {
                throw new BillingException('That charge is already on this invoice.');
            }
            $item = new InvoiceItem(['invoice_id' => $inv->id, 'item_type' => $d['item_type'], 'description' => $d['description'], 'quantity' => (int) $d['quantity'], 'unit_price' => $this->price($d['unit_price'])]);
            $item->forceFill(['line_total' => '0.00', 'sort_order' => (int) $inv->invoiceItems()->max('sort_order') + 1, 'source_ref' => $d['source_ref'] ?? null] + $this->taxSnapshot($d['tax_category_id'] ?? null))->save();
            $this->recalculate($inv);
            $this->log->record($inv, 'ITEM_ADDED', $actor, $item->fresh()->line_total, null, null, 'Line: '.$item->description);

            return $item->fresh();
        });
    }

    public function updateItem(Invoice $invoice, InvoiceItem $item, User $actor, array $d, ?int $expectedVersion = null): InvoiceItem
    {
        return $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($item, $d, $actor) {
            $row = InvoiceItem::query()->where('invoice_id', $inv->id)->whereKey($item->id)->first() ?? throw new BillingException('That line is not on this invoice.', BillingException::NOT_FOUND);
            $row->forceFill(['item_type' => $d['item_type'], 'description' => $d['description'], 'quantity' => (int) $d['quantity'], 'unit_price' => $this->price($d['unit_price'])] + $this->taxSnapshot($d['tax_category_id'] ?? null))->save();
            $this->recalculate($inv);
            $this->log->record($inv, 'ITEM_UPDATED', $actor, $row->fresh()->line_total, null, null, 'Line: '.$row->description);

            return $row->fresh();
        });
    }

    public function removeItem(Invoice $invoice, InvoiceItem $item, User $actor, ?int $expectedVersion = null): void
    {
        $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($item, $actor) {
            $row = InvoiceItem::query()->where('invoice_id', $inv->id)->whereKey($item->id)->first() ?? throw new BillingException('That line is not on this invoice.', BillingException::NOT_FOUND);
            $desc = $row->description;
            $row->delete();
            $this->recalculate($inv);
            $this->log->record($inv, 'ITEM_REMOVED', $actor, null, null, null, 'Line: '.$desc);
        });
    }

    /**
     * Discount rules: value > 0 and a reason (>= 5 chars); never above the invoice amount; a receptionist may apply it only up to the clinic's
     * configured percentage AND amount limits - anything larger waits for administrator approval and does NOT reduce the total until approved.
     */
    public function setDiscount(Invoice $invoice, User $actor, string $type, ?string $value, ?string $reason, ?int $expectedVersion = null): Invoice
    {
        return $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($actor, $type, $value, $reason) {
            $this->cancelPendingApproval($inv, 'DISCOUNT', $actor, 'Replaced by a new discount entry');
            if ($type === 'NONE') {
                $inv->forceFill(['discount_type' => 'NONE', 'discount_value' => '0.00', 'discount_reason' => null, 'discount_approval' => 'NOT_REQUIRED', 'discount_authorized_by_user_id' => null, 'discount_authorized_at' => null]);
                $this->recalculate($inv);
                $this->log->record($inv, 'DISCOUNT_REMOVED', $actor);

                return $inv;
            }
            $reason = trim((string) $reason);
            if (mb_strlen($reason) < 5) {
                throw new BillingException('Give a reason of at least 5 characters for the discount.');
            }
            try {
                $v = $type === 'PERCENT' ? Money::fromPaise(Money::percentToBp((string) $value)) : Money::fromPaise(Money::toPaise($value));
            } catch (\InvalidArgumentException) {
                throw new BillingException('Enter a valid discount value (at most 2 decimals).');
            }
            if (Money::toPaise($v) <= 0) {
                throw new BillingException('A discount must be greater than zero.');
            }
            // Validate against the current lines (throws if above the invoice amount) and learn the rupee value.
            $preview = $this->calc->calculate($this->lineInputs($inv), $type, $v, $inv->supply_type, (bool) $inv->gst_applied);
            $amount = Money::toPaise($preview['totals']['discount']);
            $subtotal = Money::toPaise($preview['totals']['subtotal']);
            $needsApproval = false;
            // Receptionist discounts above the clinic limits need approval. A doctor running a doctor-managed desk is the clinic's own authority.
            if ($actor->role === User::ROLE_RECEPTIONIST) {
                $s = BillingSetting::forClinic($inv->clinic_id);
                $pctBp = $subtotal > 0 ? intdiv($amount * 10000 + $subtotal - 1, $subtotal) : 0;   // ceil: never under-state the percentage
                $needsApproval = $pctBp > Money::percentToBp($s->receptionist_discount_max_percent) || $amount > Money::toPaise($s->receptionist_discount_max_amount);
            }
            $inv->forceFill(['discount_type' => $type, 'discount_value' => $v, 'discount_reason' => mb_substr($reason, 0, 255),
                'discount_approval' => $needsApproval ? 'PENDING' : ($actor->role === User::ROLE_ADMIN ? 'APPROVED' : 'NOT_REQUIRED'),
                'discount_authorized_by_user_id' => $needsApproval ? null : $actor->id, 'discount_authorized_at' => $needsApproval ? null : now()]);
            if ($needsApproval) {
                $this->openApproval($inv, 'DISCOUNT', $actor, $reason, Money::fromPaise($amount));
            }
            $this->recalculate($inv);
            $this->log->record($inv, $needsApproval ? 'DISCOUNT_REQUESTED' : 'DISCOUNT_APPLIED', $actor, Money::fromPaise($amount), null, null, ($type === 'PERCENT' ? $v.'%' : 'fixed').' - '.$reason);

            return $inv;
        });
    }

    /** INTRA = CGST + SGST, INTER = IGST (place of supply). Draft only; the receptionist states it, nothing is inferred. */
    public function setSupplyType(Invoice $invoice, User $actor, string $supplyType, ?int $expectedVersion = null): Invoice
    {
        if (! in_array($supplyType, ['INTRA', 'INTER'], true)) {
            throw new BillingException('Choose a valid supply type.');
        }

        return $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($actor, $supplyType) {
            $inv->forceFill(['supply_type' => $supplyType]);
            $this->recalculate($inv);
            $this->log->record($inv, 'SUPPLY_TYPE_SET', $actor, null, null, null, $supplyType === 'INTER' ? 'Inter-state (IGST)' : 'Intra-state (CGST + SGST)');

            return $inv;
        });
    }

    public function finalize(Invoice $invoice, User $actor, ?int $expectedVersion = null): Invoice
    {
        $issued = $this->finalizeNow($invoice, $actor, $expectedVersion);
        try {                                           // Milestone 8: tell the patient (in-app, no amounts). Never blocks billing.
            app(\App\Services\Notifications\StaffNotifier::class)->invoiceIssued((int) $issued->patient_id, (int) $issued->clinic_id, (string) $issued->invoice_number, (int) $issued->id);
        } catch (\Throwable) {
        }

        return $issued;
    }

    private function finalizeNow(Invoice $invoice, User $actor, ?int $expectedVersion = null): Invoice
    {
        return $this->mutateDraft($invoice, $expectedVersion, function (Invoice $inv) use ($actor) {
            if ($inv->invoiceItems()->count() === 0) {
                throw new BillingException('Add at least one line before issuing the invoice.');
            }
            if ($inv->discount_approval === 'PENDING') {
                throw new BillingException('The discount is waiting for administrator approval. Issue the invoice after it is decided, or remove the discount.');
            }
            $this->recalculate($inv);
            $inv->refresh();
            if (Money::toPaise($inv->total_amount) <= 0) {
                throw new BillingException('An invoice must have a total above zero to be issued.');
            }
            $inv->forceFill(['status' => Invoice::ISSUED, 'payment_status' => 'Pending', 'finalized_at' => now(), 'finalized_by_user_id' => $actor->id, 'balance_due' => $inv->total_amount])->save();
            $this->log->record($inv, 'ISSUED', $actor, $inv->total_amount, Invoice::DRAFT, Invoice::ISSUED, 'Totals frozen');

            return $inv->refresh();
        });
    }

    /** Receptionist: opens an approval request. Admin: voids immediately (still recorded as an approved decision). */
    public function requestVoid(Invoice $invoice, User $actor, string $reason): ?BillingApproval
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new BillingException('Give a reason of at least 5 characters.');
        }

        return $this->tx(function () use ($invoice, $actor, $reason) {
            $inv = $this->lock($invoice);
            $this->assertVoidable($inv);
            $approval = $this->openApproval($inv, 'VOID', $actor, $reason, null);
            $this->log->record($inv, 'VOID_REQUESTED', $actor, null, null, null, $reason);
            if ($actor->role === User::ROLE_ADMIN) {
                app(ApprovalService::class)->decideLocked($approval, $inv, $actor, true, 'Voided by administrator');
            }

            return $approval->refresh();
        });
    }

    /** Called by ApprovalService with the invoice already locked. */
    public function applyVoid(Invoice $inv, User $decider, string $reason): void
    {
        $this->assertVoidable($inv);
        $from = $inv->status;
        $inv->forceFill(['status' => Invoice::VOID, 'payment_status' => 'Cancelled', 'voided_at' => now(), 'voided_by_user_id' => $decider->id, 'void_reason' => mb_substr($reason, 0, 255), 'balance_due' => '0.00', 'version' => $inv->version + 1])->save();
        $this->log->record($inv, 'VOIDED', $decider, null, $from, Invoice::VOID, $reason);
    }

    public function linkInsurance(Invoice $invoice, User $actor, ?int $profileId, ?string $claimReference): Invoice
    {
        return $this->tx(function () use ($invoice, $actor, $profileId, $claimReference) {
            $inv = $this->lock($invoice);
            if (in_array($inv->status, [Invoice::VOID, Invoice::REFUNDED], true)) {
                throw new BillingException('Insurance cannot be attached to this invoice.');
            }
            $snapshot = null;
            if ($profileId) {
                $p = InsuranceProfile::query()->whereKey($profileId)->where('patient_id', $inv->patient_id)->where('is_active', 1)->first()
                    ?? throw new BillingException('That insurance policy does not belong to this patient or is inactive.');
                $snapshot = mb_substr($p->provider, 0, 150);
            }
            $claim = $claimReference !== null && trim($claimReference) !== '' ? mb_substr(trim($claimReference), 0, 100) : null;
            if ($claim !== null && ! preg_match('/^[\p{L}\p{N} ._\/#-]+$/u', $claim)) {
                throw new BillingException('The claim reference contains characters that are not allowed.');
            }
            $inv->forceFill(['insurance_profile_id' => $profileId, 'insurance_provider_snapshot' => $snapshot, 'insurance_claim_reference' => $claim, 'version' => $inv->version + 1])->save();
            $this->log->record($inv, 'INSURANCE_LINKED', $actor, null, null, null, $profileId ? 'Policy attached; claim reference '.($claim ? 'recorded' : 'none') : 'Policy detached');

            return $inv->refresh();
        });
    }

    // ------------------------------------------------------------------------------------------------ internals

    public function lock(Invoice $invoice): Invoice
    {
        return Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    /** @template T @param callable(Invoice): T $fn @return T */
    private function mutateDraft(Invoice $invoice, ?int $expectedVersion, callable $fn): mixed
    {
        return $this->tx(function () use ($invoice, $expectedVersion, $fn) {
            $inv = $this->lock($invoice);
            if ($inv->status !== Invoice::DRAFT) {
                throw new BillingException('This invoice has been issued and can no longer be edited. Void it and create a corrected invoice if needed.', BillingException::CONFLICT);
            }
            if ($expectedVersion !== null && $expectedVersion !== (int) $inv->version) {
                throw new BillingException('This invoice was changed by someone else. Reload the page and try again.', BillingException::CONFLICT);
            }
            $out = $fn($inv);
            Invoice::query()->whereKey($inv->id)->increment('version');

            return $out;
        });
    }

    private function assertVoidable(Invoice $inv): void
    {
        if (! in_array(Invoice::VOID, Invoice::TRANSITIONS[$inv->status] ?? [], true)) {
            throw new BillingException('An invoice in status '.str_replace('_', ' ', strtolower($inv->status)).' cannot be voided. Refund any payments first.', BillingException::CONFLICT);
        }
        if (Money::toPaise($inv->amount_paid) !== Money::toPaise($inv->amount_refunded)) {
            throw new BillingException('This invoice has recorded payments. Refund them before voiding.', BillingException::CONFLICT);
        }
        if ($inv->needs_review) {
            throw new BillingException('This legacy invoice is flagged for review. An administrator must clear the flag first.', BillingException::CONFLICT);
        }
    }

    private function openApproval(Invoice $inv, string $type, User $actor, string $reason, ?string $amount, ?int $paymentId = null): BillingApproval
    {
        $key = substr($type, 0, 1).'-'.($type === 'REFUND' ? 'p'.$paymentId : 'i'.$inv->id);
        if (BillingApproval::query()->where('pending_key', $key)->exists()) {
            throw new BillingException('There is already a pending '.strtolower($type).' request for this record.', BillingException::CONFLICT);
        }
        $a = new BillingApproval;
        $a->forceFill(['invoice_id' => $inv->id, 'clinic_id' => $inv->clinic_id, 'type' => $type, 'status' => 'PENDING', 'amount' => $amount, 'payment_id' => $paymentId,
            'request_reason' => mb_substr($reason, 0, 255), 'requested_by_user_id' => $actor->id, 'pending_key' => $key])->save();

        return $a;
    }

    public function openApprovalFor(Invoice $inv, string $type, User $actor, string $reason, ?string $amount, ?int $paymentId = null): BillingApproval
    {
        return $this->openApproval($inv, $type, $actor, $reason, $amount, $paymentId);
    }

    private function cancelPendingApproval(Invoice $inv, string $type, User $actor, string $why): void
    {
        $a = BillingApproval::query()->where('invoice_id', $inv->id)->where('type', $type)->where('status', 'PENDING')->lockForUpdate()->first();
        if ($a) {
            $a->forceFill(['status' => 'CANCELLED', 'pending_key' => null, 'decided_by_user_id' => $actor->id, 'decided_at' => now(), 'decision_reason' => $why])->save();
        }
    }

    private function price(string|int|null $v): string
    {
        try {
            $p = Money::toPaise($v);
        } catch (\InvalidArgumentException) {
            throw new BillingException('Enter a valid price with at most 2 decimals.');
        }
        if ($p < 0) {
            throw new BillingException('A price cannot be negative.');
        }

        return Money::fromPaise($p);
    }

    /** @return array<string,mixed> */
    private function taxSnapshot(?int $categoryId): array
    {
        $cat = $categoryId ? TaxCategory::query()->where('is_active', 1)->find($categoryId) : TaxCategory::query()->where('code', 'EXEMPT')->first();
        if ($categoryId && ! $cat) {
            throw new BillingException('That tax category is not available.');
        }

        return $cat
            ? ['tax_category_id' => $cat->id, 'tax_category_name' => $cat->name, 'tax_rate_percent' => $cat->rate_percent, 'is_exempt' => $cat->is_exempt]
            : ['tax_category_id' => null, 'tax_category_name' => 'Exempt', 'tax_rate_percent' => '0.00', 'is_exempt' => true];
    }

    /** @return array<int, array{quantity:int, unit_price:string, is_exempt:bool, rate_percent:string}> */
    private function lineInputs(Invoice $inv): array
    {
        $out = [];
        foreach ($inv->invoiceItems()->get() as $i) {
            $out[$i->id] = ['quantity' => $i->quantity, 'unit_price' => (string) $i->unit_price, 'is_exempt' => (bool) $i->is_exempt, 'rate_percent' => (string) $i->tax_rate_percent];
        }

        return $out;
    }

    /** Rewrites every line and the invoice header from the single calculator. Only for DRAFT invoices (the database refuses anything else). */
    public function recalculate(Invoice $inv): void
    {
        $counts = in_array($inv->discount_approval, ['NOT_REQUIRED', 'APPROVED'], true) && $inv->discount_type !== 'NONE';
        $r = $this->calc->calculate($this->lineInputs($inv), $counts ? $inv->discount_type : 'NONE', $counts ? (string) $inv->discount_value : '0', $inv->supply_type, (bool) $inv->gst_applied);
        foreach ($inv->invoiceItems()->get() as $item) {
            $l = $r['lines'][$item->id];
            $item->forceFill(['line_total' => $l['line_total'], 'discount_allocated' => $l['discount_allocated'], 'taxable_amount' => $l['taxable_amount'],
                'tax_cgst' => $l['tax_cgst'], 'tax_sgst' => $l['tax_sgst'], 'tax_igst' => $l['tax_igst']])->saveQuietly();
        }
        $t = $r['totals'];
        $inv->forceFill(['subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'exempt_amount' => $t['exempt_amount'], 'taxable_amount' => $t['taxable_amount'],
            'tax_cgst' => $t['tax_cgst'], 'tax_sgst' => $t['tax_sgst'], 'tax_igst' => $t['tax_igst'], 'tax_gst' => $t['tax_gst'], 'total_amount' => $t['total_amount'], 'balance_due' => '0.00'])->save();
    }
}
