<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Receipts are views of recorded ledger rows. Viewing one never creates money; the only write is a one-time receipt number for legacy payments that never had one. */
class ReceiptService
{
    use RetriesOnDeadlock;

    public function __construct(private readonly BillingNumbers $numbers) {}

    /** Idempotent and race-safe: repeated or simultaneous calls always yield the same number. */
    public function ensureNumber(Payment $payment): Payment
    {
        if ($payment->receipt_number !== null) {
            return $payment;
        }

        return $this->tx(function () use ($payment) {
            $p = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->receipt_number === null) {
                $p->forceFill(['receipt_number' => $this->numbers->nextFree($p->kind === 'REFUND' ? 'RFD' : 'RCT', 'payments', 'receipt_number')])->save();
            }

            return $p;
        });
    }

    /** @return array<string,mixed> everything the receipt view needs, computed from the ledger as of this entry. */
    public function data(Payment $payment): array
    {
        $payment = $this->ensureNumber($payment);
        $inv = Invoice::query()->with(['clinic', 'patient', 'appointment.doctor', 'appointment.familyMember'])->findOrFail($payment->invoice_id);
        $net = 0;
        foreach (Payment::query()->where('invoice_id', $inv->id)->where('id', '<=', $payment->id)->orderBy('id')->get() as $p) {
            if ($p->kind === 'REFUND') {
                $net -= Money::toPaise($p->amount);
            } elseif ($p->countsAsReceived()) {
                $net += Money::toPaise($p->amount);
            }
        }
        $balanceAfter = max(Money::toPaise($inv->total_amount) - $net, 0);

        return [
            'payment' => $payment, 'invoice' => $inv, 'settings' => \App\Models\BillingSetting::forClinic($inv->clinic_id),
            'paidToDate' => Money::fromPaise($net), 'balanceAfter' => Money::fromPaise($balanceAfter), 'fullySettledAtThisPoint' => $balanceAfter === 0 && $net > 0,
        ];
    }
}
