<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\User;
use App\Services\AuditLogger;

/** Writes the append-only invoice history AND the general audit log. Never put patient details, policy numbers or card data in $detail. */
class FinancialLog
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function record(Invoice $invoice, string $type, ?User $actor, ?string $amount = null, ?string $from = null, ?string $to = null, ?string $detail = null, ?int $paymentId = null): void
    {
        (new InvoiceEvent)->forceFill([
            'invoice_id' => $invoice->id, 'payment_id' => $paymentId, 'event_type' => $type, 'from_status' => $from, 'to_status' => $to, 'amount' => $amount,
            'actor_user_id' => $actor?->id, 'actor_role' => $actor?->role, 'detail' => $detail !== null ? mb_substr($detail, 0, 500) : null,
        ])->save();
        $this->audit->log($actor?->id, $actor?->role ?? 'system', 'INVOICE_'.$type, "invoice_id={$invoice->id}".($paymentId ? " payment_id=$paymentId" : '').($amount !== null ? " amount=$amount" : ''), $invoice->clinic_id);
    }
}
