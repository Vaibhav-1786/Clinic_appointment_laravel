<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Payments are an APPEND-ONLY ledger. Recording is manual: a person states that money was received. Nothing here talks to a payment provider,
 * and a UPI/Card entry is only ever labelled MANUAL (never "verified"). Raw card numbers/CVV are never stored (references that look like card numbers are rejected).
 *
 * Concurrency: every operation locks the invoice row first (SELECT … FOR UPDATE), recomputes totals from the ledger (never increments), and a
 * unique (invoice_id, idempotency_key) index makes a repeated submission return the original payment instead of creating a second one.
 */
class PaymentService
{
    use RetriesOnDeadlock;

    public function __construct(private readonly BillingNumbers $numbers, private readonly FinancialLog $log) {}

    /**
     * @param  array{amount:string, method:string, payer_type?:string, reference?:?string, notes?:?string, idempotency_key:string}  $d
     * @return array{0: Payment, 1: bool} [payment, wasDuplicate]
     */
    public function record(Invoice $invoice, User $actor, array $d): array
    {
        $key = trim((string) ($d['idempotency_key'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9-]{16,64}$/', $key)) {
            throw new BillingException('This form is missing its security token. Reload the page and try again.');
        }
        $method = (string) ($d['method'] ?? '');
        if (! in_array($method, Payment::NEW_METHODS, true)) {
            throw new BillingException('Choose a valid payment method.');
        }
        $payer = ($d['payer_type'] ?? 'PATIENT') === 'INSURER' ? 'INSURER' : 'PATIENT';
        try {
            $paise = Money::toPaise($d['amount'] ?? null);
        } catch (\InvalidArgumentException) {
            throw new BillingException('Enter a valid amount with at most 2 decimals.');
        }
        if ($paise <= 0) {
            throw new BillingException('The payment amount must be greater than zero.');
        }
        $reference = $this->cleanReference($d['reference'] ?? null);
        $notes = isset($d['notes']) && trim($d['notes']) !== '' ? mb_substr(trim($d['notes']), 0, 255) : null;

        $result = $this->tx(function () use ($invoice, $actor, $key, $method, $payer, $paise, $reference, $notes) {
            $inv = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $dup = Payment::query()->where('invoice_id', $inv->id)->where('idempotency_key', $key)->first();
            if ($dup) {
                if (Money::toPaise($dup->amount) !== $paise || $dup->method !== $method) {
                    throw new BillingException('That submission token was already used for a different payment. Reload the page.', BillingException::CONFLICT);
                }

                return [$dup, true];
            }
            if (! in_array($inv->status, [Invoice::ISSUED, Invoice::PARTIALLY_PAID], true)) {
                throw new BillingException('Payments can only be recorded on an issued invoice that still has a balance (status: '.str_replace('_', ' ', strtolower($inv->status)).').', BillingException::CONFLICT);
            }
            if ($inv->needs_review) {
                throw new BillingException('This legacy invoice is flagged for review. An administrator must clear the flag before payments are recorded.', BillingException::CONFLICT);
            }
            $balance = Money::toPaise($inv->total_amount) - $this->net($inv);
            if ($paise > $balance) {
                throw new BillingException('That amount is more than the outstanding balance of '.Money::format(Money::fromPaise($balance)).'.', BillingException::CONFLICT);
            }
            $p = new Payment;
            $p->forceFill([
                'payment_id' => $this->numbers->nextFree('PAY', 'payments', 'payment_id'), 'receipt_number' => $this->numbers->nextFree('RCT', 'payments', 'receipt_number'),
                'invoice_id' => $inv->id, 'amount' => Money::fromPaise($paise), 'method' => $method, 'status' => 'Paid', 'kind' => 'PAYMENT', 'payer_type' => $payer,
                'verification' => 'MANUAL', 'reference' => $reference, 'notes' => $notes, 'idempotency_key' => $key, 'recorded_by_user_id' => $actor->id, 'transaction_date' => now(),
            ])->save();
            $this->settle($inv, $actor, 'PAYMENT_RECORDED', Money::fromPaise($paise), $p->id, 'Manual entry: '.$method.($reference ? ' ref recorded' : ''));

            return [$p->refresh(), false];
        });
        if (! $result[1]) {                             // Milestone 8: tell the patient (in-app, no amounts). Never blocks billing.
            try {
                app(\App\Services\Notifications\StaffNotifier::class)->paymentRecorded((int) $invoice->patient_id, (int) $invoice->clinic_id, (string) $invoice->invoice_number, (int) $invoice->id);
            } catch (\Throwable) {
            }
        }

        return $result;
    }

    /** Receptionist: opens an approval request (the refund executes only after an administrator approves). Admin: executes immediately. */
    public function requestRefund(Payment $payment, User $actor, string $amount, string $reason): \App\Models\BillingApproval
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new BillingException('Give a reason of at least 5 characters for the refund.');
        }
        try {
            $paise = Money::toPaise($amount);
        } catch (\InvalidArgumentException) {
            throw new BillingException('Enter a valid refund amount.');
        }

        return $this->tx(function () use ($payment, $actor, $paise, $reason) {
            $inv = Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $orig = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->assertRefundable($orig, $paise);
            $approval = app(InvoiceService::class)->openApprovalFor($inv, 'REFUND', $actor, $reason, Money::fromPaise($paise), $orig->id);
            $this->log->record($inv, 'REFUND_REQUESTED', $actor, Money::fromPaise($paise), null, null, $reason, $orig->id);
            if ($actor->role === User::ROLE_ADMIN) {
                app(ApprovalService::class)->decideLocked($approval, $inv, $actor, true, 'Refund approved by administrator');
            }

            return $approval->refresh();
        });
    }

    /** Called with the invoice locked (by ApprovalService). Creates the REFUND ledger row exactly once per approval. */
    public function executeRefund(Invoice $inv, int $paymentId, string $amount, User $decider, int $approvalId, string $reason): Payment
    {
        $orig = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
        $paise = Money::toPaise($amount);
        $this->assertRefundable($orig, $paise);
        $key = 'refund-approval-'.$approvalId;
        $r = new Payment;
        $r->forceFill([
            'payment_id' => $this->numbers->nextFree('REF', 'payments', 'payment_id'), 'receipt_number' => $this->numbers->nextFree('RFD', 'payments', 'receipt_number'),
            'invoice_id' => $inv->id, 'amount' => Money::fromPaise($paise), 'method' => $orig->method, 'status' => 'Paid', 'kind' => 'REFUND', 'refund_of_payment_id' => $orig->id,
            'payer_type' => $orig->payer_type, 'verification' => 'MANUAL', 'notes' => mb_substr($reason, 0, 255), 'idempotency_key' => $key, 'recorded_by_user_id' => $decider->id, 'transaction_date' => now(),
        ])->save();
        $this->settle($inv, $decider, 'REFUND_RECORDED', Money::fromPaise($paise), $r->id, $reason);

        return $r;
    }

    private function assertRefundable(Payment $orig, int $paise): void
    {
        if ($orig->kind !== 'PAYMENT' || ! in_array($orig->status, ['Paid', 'Partially Paid'], true)) {
            throw new BillingException('Only a recorded payment can be refunded.', BillingException::CONFLICT);
        }
        if ($paise <= 0) {
            throw new BillingException('The refund amount must be greater than zero.');
        }
        $already = (int) Payment::query()->where('refund_of_payment_id', $orig->id)->where('kind', 'REFUND')->get()->sum(fn ($r) => Money::toPaise($r->amount));
        $left = Money::toPaise($orig->amount) - $already;
        if ($paise > $left) {
            throw new BillingException('That is more than can still be refunded for this payment ('.Money::format(Money::fromPaise($left)).').', BillingException::CONFLICT);
        }
    }

    /** Net money held for the invoice, computed from the ledger (paise). */
    private function net(Invoice $inv): int
    {
        $paid = 0;
        $refunded = 0;
        foreach (Payment::query()->where('invoice_id', $inv->id)->get() as $p) {
            if ($p->kind === 'REFUND') {
                $refunded += Money::toPaise($p->amount);
            } elseif ($p->countsAsReceived()) {
                $paid += Money::toPaise($p->amount);
            }
        }

        return $paid - $refunded;
    }

    /** Recompute paid / refunded / balance / status from the ledger. Call with the invoice row locked. */
    public function settle(Invoice $inv, User $actor, string $eventType, ?string $amount, ?int $paymentId, ?string $detail): void
    {
        $paid = 0;
        $refunded = 0;
        foreach (Payment::query()->where('invoice_id', $inv->id)->get() as $p) {
            if ($p->kind === 'REFUND') {
                $refunded += Money::toPaise($p->amount);
            } elseif ($p->countsAsReceived()) {
                $paid += Money::toPaise($p->amount);
            }
        }
        $net = $paid - $refunded;
        $total = Money::toPaise($inv->total_amount);
        $from = $inv->status;
        $to = $net >= $total ? Invoice::PAID : ($net > 0 ? Invoice::PARTIALLY_PAID : Invoice::ISSUED);
        $legacy = ['PAID' => 'Paid', 'PARTIALLY_PAID' => 'Partially Paid', 'ISSUED' => 'Pending'][$to];
        $inv->forceFill(['amount_paid' => Money::fromPaise($paid), 'amount_refunded' => Money::fromPaise($refunded), 'balance_due' => Money::fromPaise(max($total - $net, 0)),
            'status' => $to, 'payment_status' => $legacy, 'version' => $inv->version + 1])->save();
        $this->log->record($inv, $eventType, $actor, $amount, null, null, $detail, $paymentId);
        if ($from !== $to) {
            $this->log->record($inv, 'STATUS_CHANGED', $actor, null, $from, $to, 'Recalculated from the payment ledger');
        }
    }

    private function cleanReference(?string $ref): ?string
    {
        $ref = $ref === null ? '' : trim($ref);
        if ($ref === '') {
            return null;
        }
        if (mb_strlen($ref) > 100 || ! preg_match('/^[\p{L}\p{N} ._\/#@-]+$/u', $ref)) {
            throw new BillingException('The reference may contain letters, numbers and . _ / # @ - only (max 100 characters).');
        }
        if (preg_match('/(?:\d[ -]?){13,19}/', $ref)) {
            throw new BillingException('Do not enter card numbers. Enter a transaction/reference number instead.');
        }

        return $ref;
    }
}
