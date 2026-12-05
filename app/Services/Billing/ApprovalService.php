<?php

namespace App\Services\Billing;

use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Administrator decisions on discounts above the receptionist limit, invoice voids and refunds. Each decision stores who, why and when. */
class ApprovalService
{
    use RetriesOnDeadlock;

    public function __construct(private readonly InvoiceService $invoices, private readonly PaymentService $payments, private readonly FinancialLog $log) {}

    public function decide(BillingApproval $approval, User $admin, bool $approve, ?string $reason): BillingApproval
    {
        if ($admin->role !== User::ROLE_ADMIN) {
            throw new BillingException('Only an administrator can decide this request.', BillingException::FORBIDDEN);
        }
        $reason = trim((string) $reason);
        if (! $approve && mb_strlen($reason) < 5) {
            throw new BillingException('Give a reason of at least 5 characters when rejecting a request.');
        }

        return $this->tx(function () use ($approval, $admin, $approve, $reason) {
            $inv = Invoice::query()->whereKey($approval->invoice_id)->lockForUpdate()->firstOrFail();

            return $this->decideLocked($approval, $inv, $admin, $approve, $reason !== '' ? $reason : 'Approved');
        });
    }

    /** Invoice row must already be locked by the caller. */
    public function decideLocked(BillingApproval $approval, Invoice $inv, User $admin, bool $approve, string $reason): BillingApproval
    {
        $a = BillingApproval::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail();
        if ($a->status !== 'PENDING') {
            throw new BillingException('This request has already been decided.', BillingException::CONFLICT);
        }
        if ($approve) {
            match ($a->type) {
                'VOID' => $this->invoices->applyVoid($inv, $admin, $a->request_reason),
                'REFUND' => $this->payments->executeRefund($inv, (int) $a->payment_id, (string) $a->amount, $admin, $a->id, $a->request_reason),
                'DISCOUNT' => $this->approveDiscount($inv, $admin),
            };
        } elseif ($a->type === 'DISCOUNT') {
            if ($inv->status === Invoice::DRAFT && $inv->discount_approval === 'PENDING') {
                $inv->forceFill(['discount_type' => 'NONE', 'discount_value' => '0.00', 'discount_approval' => 'REJECTED', 'discount_authorized_by_user_id' => null, 'discount_authorized_at' => null])->save();
                $this->invoices->recalculate($inv);
            }
        }
        $a->forceFill(['status' => $approve ? 'APPROVED' : 'REJECTED', 'pending_key' => null, 'decided_by_user_id' => $admin->id, 'decided_at' => now(), 'decision_reason' => mb_substr($reason, 0, 255)])->save();
        $this->log->record($inv, 'APPROVAL_'.($approve ? 'APPROVED' : 'REJECTED'), $admin, $a->amount !== null ? (string) $a->amount : null, null, null, $a->type.': '.$reason);

        return $a;
    }

    private function approveDiscount(Invoice $inv, User $admin): void
    {
        if ($inv->status !== Invoice::DRAFT || $inv->discount_approval !== 'PENDING') {
            throw new BillingException('The invoice changed after the discount was requested. Reject this request and ask for it again.', BillingException::CONFLICT);
        }
        $inv->forceFill(['discount_approval' => 'APPROVED', 'discount_authorized_by_user_id' => $admin->id, 'discount_authorized_at' => now()]);
        $this->invoices->recalculate($inv);
    }

    /** Admin clears the "needs review" flag on a legacy invoice after checking it against the original records. */
    public function clearReview(Invoice $invoice, User $admin, string $note): void
    {
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new BillingException('Describe what was checked (at least 5 characters).');
        }
        $this->tx(function () use ($invoice, $admin, $note) {
            $inv = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $inv->needs_review) {
                throw new BillingException('This invoice is not flagged for review.', BillingException::CONFLICT);
            }
            $inv->forceFill(['needs_review' => false, 'review_note' => mb_substr('Reviewed: '.$note.' | '.$inv->review_note, 0, 500)])->save();
            $this->log->record($inv, 'REVIEW_CLEARED', $admin, null, null, null, $note);
        });
    }
}
