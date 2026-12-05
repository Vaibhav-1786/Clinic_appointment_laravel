<?php

namespace Tests\Feature\Billing;

use App\Exceptions\FinancialIntegrityException;
use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\Payment;
use App\Services\Billing\ApprovalService;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BillingFixtures as B;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $pay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pay = app(PaymentService::class);
    }

    private function data(string $amount, string $method = 'Cash', ?string $key = null, array $extra = []): array
    {
        return ['amount' => $amount, 'method' => $method, 'idempotency_key' => $key ?? B::key()] + $extra;
    }

    public function test_a_full_payment_marks_the_invoice_paid_and_zeroes_the_balance(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        [$p, $dup] = $this->pay->record($inv, $w['rec']->user, $this->data('600.00', 'UPI', null, ['reference' => 'UTR123456']));
        $this->assertFalse($dup);
        $inv->refresh();
        $this->assertSame('PAID', $inv->status);
        $this->assertSame('Paid', $inv->payment_status);
        $this->assertSame('600.00', $inv->amount_paid);
        $this->assertSame('0.00', $inv->balance_due);
        $this->assertSame('MANUAL', $p->verification, 'a UPI entry typed by staff is never "provider verified"');
        $this->assertMatchesRegularExpression('/^PAY-\d{4}-\d{6}$/', $p->payment_id);
        $this->assertMatchesRegularExpression('/^RCT-\d{4}-\d{6}$/', $p->receipt_number);
    }

    public function test_partial_and_multiple_payments_reduce_the_balance_step_by_step(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        B::pay($inv, $w['rec']->user, '250.00');
        $inv->refresh();
        $this->assertSame('PARTIALLY_PAID', $inv->status);
        $this->assertSame('350.00', $inv->balance_due);
        B::pay($inv, $w['rec']->user, '100.50', 'Card');
        $this->assertSame('249.50', $inv->refresh()->balance_due);
        B::pay($inv, $w['rec']->user, '249.50', 'BANK_TRANSFER');
        $inv->refresh();
        $this->assertSame('PAID', $inv->status);
        $this->assertSame('600.00', $inv->amount_paid);
        $this->assertSame(3, $inv->payments()->count());
    }

    public function test_overpayment_is_rejected_and_nothing_is_written(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        B::pay($inv, $w['rec']->user, '500.00');
        try {
            B::pay($inv->refresh(), $w['rec']->user, '100.01');
            $this->fail('overpayment accepted');
        } catch (BillingException $e) {
            $this->assertSame(409, $e->status);
        }
        $this->assertSame(1, $inv->payments()->count());
        $this->assertSame('100.00', $inv->refresh()->balance_due);
    }

    public function test_invalid_amounts_methods_and_tokens_are_rejected(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $u = $w['rec']->user;
        foreach ([$this->data('0'), $this->data('-5'), $this->data('1.234'), $this->data('abc'), $this->data('1e2'), $this->data(''), $this->data('10', 'Bitcoin'), $this->data('10', 'Online Payment'), $this->data('10', 'Cash', 'short')] as $i => $bad) {
            try {
                $this->pay->record($inv, $u, $bad);
                $this->fail("case $i accepted");
            } catch (BillingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $inv->payments()->count());
    }

    public function test_drafts_voided_invoices_and_flagged_legacy_invoices_cannot_take_payments(): void
    {
        $w = B::world();
        $draft = B::draft($w);
        try {
            $this->pay->record($draft, $w['rec']->user, $this->data('10'));
            $this->fail('paid a draft');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $w2 = B::world();
        $void = B::issued($w2);
        app(InvoiceService::class)->requestVoid($void, $w2['admin'], 'Voided for this test');
        try {
            $this->pay->record($void->refresh(), $w2['rec']->user, $this->data('10'));
            $this->fail('paid a void invoice');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $w3 = B::world();
        $flagged = B::issued($w3);
        DB::table('invoices')->where('id', $flagged->id)->update(['needs_review' => 1, 'review_note' => 'legacy']);
        $this->expectException(BillingException::class);
        $this->pay->record($flagged->refresh(), $w3['rec']->user, $this->data('10'));
    }

    public function test_repeating_a_submission_with_the_same_token_creates_one_payment(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $key = B::key();
        [$a, $d1] = $this->pay->record($inv, $w['rec']->user, $this->data('200.00', 'Cash', $key));
        [$b, $d2] = $this->pay->record($inv->refresh(), $w['rec']->user, $this->data('200.00', 'Cash', $key));
        $this->assertFalse($d1);
        $this->assertTrue($d2);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, $inv->payments()->count());
        $this->assertSame('400.00', $inv->refresh()->balance_due);
    }

    public function test_a_reused_token_with_different_details_is_refused(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $key = B::key();
        $this->pay->record($inv, $w['rec']->user, $this->data('200.00', 'Cash', $key));
        $this->expectException(BillingException::class);
        $this->pay->record($inv->refresh(), $w['rec']->user, $this->data('300.00', 'Cash', $key));
    }

    public function test_card_numbers_and_odd_characters_are_not_accepted_as_a_reference(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        foreach (['4111 1111 1111 1111', '4111-1111-1111-1111', '4111111111111111', 'ref<script>', "x\ny"] as $ref) {
            try {
                $this->pay->record($inv, $w['rec']->user, $this->data('10', 'Card', null, ['reference' => $ref]));
                $this->fail("reference [$ref] accepted");
            } catch (BillingException) {
                $this->addToAssertionCount(1);
            }
        }
        [$p] = $this->pay->record($inv, $w['rec']->user, $this->data('10', 'UPI', null, ['reference' => 'UTR 4521/A-9']));
        $this->assertSame('UTR 4521/A-9', $p->reference);
        $this->assertSame(['payment_id', 'status', 'verification'], array_values(array_intersect(['payment_id', 'status', 'verification'], array_keys($p->getAttributes()))), 'no card/CVV columns exist');
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('payments', 'card_number'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('payments', 'cvv'));
    }

    public function test_insurer_payments_are_manual_entries_flagged_as_such(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        [$p] = $this->pay->record($inv, $w['rec']->user, $this->data('300.00', 'BANK_TRANSFER', null, ['payer_type' => 'INSURER', 'reference' => 'NEFT778']));
        $this->assertSame('INSURER', $p->payer_type);
        $this->assertSame('MANUAL', $p->verification);
    }

    public function test_every_payment_writes_history_and_a_status_change_event(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        B::pay($inv, $w['rec']->user, '600.00');
        $types = InvoiceEvent::query()->where('invoice_id', $inv->id)->pluck('event_type')->all();
        $this->assertContains('PAYMENT_RECORDED', $types);
        $this->assertContains('STATUS_CHANGED', $types);
    }

    // ---- ledger protection ----------------------------------------------------------------------------------------

    public function test_payments_cannot_be_edited_or_deleted_by_code_or_by_raw_sql(): void
    {
        $w = B::world();
        $p = B::pay(B::issued($w), $w['rec']->user, '100.00');
        try {
            $p->forceFill(['amount' => '1.00'])->save();
            $this->fail('model edit allowed');
        } catch (FinancialIntegrityException) {
            $this->addToAssertionCount(1);
        }
        try {
            $p->delete();
            $this->fail('model delete allowed');
        } catch (FinancialIntegrityException) {
            $this->addToAssertionCount(1);
        }
        foreach ([fn () => DB::table('payments')->where('id', $p->id)->update(['amount' => '1.00']), fn () => DB::table('payments')->where('id', $p->id)->update(['method' => 'UPI']),
            fn () => DB::table('payments')->where('id', $p->id)->update(['receipt_number' => 'HACK-1']), fn () => DB::table('payments')->where('id', $p->id)->delete()] as $raw) {
            try {
                $raw();
                $this->fail('raw SQL changed the ledger');
            } catch (\Illuminate\Database\QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('100.00', $p->fresh()->amount);
    }

    public function test_foreign_keys_no_longer_cascade_so_financial_rows_survive_parent_deletes(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        B::pay($inv, $w['rec']->user, '100.00');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('appointments')->where('id', $w['appt']->id)->delete();
    }

    // ---- refunds --------------------------------------------------------------------------------------------------

    public function test_a_refund_needs_admin_approval_then_reverses_the_balance_without_touching_the_original_payment(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $req = $this->pay->requestRefund($p, $w['rec']->user, '200.00', 'Service not provided');
        $this->assertSame('PENDING', $req->status);
        $this->assertSame('PAID', $inv->refresh()->status, 'nothing moves before approval');
        $this->assertSame(0, Payment::query()->where('kind', 'REFUND')->count());
        app(ApprovalService::class)->decide($req, $w['admin'], true, 'OK');
        $inv->refresh();
        $this->assertSame('PARTIALLY_PAID', $inv->status);
        $this->assertSame('200.00', $inv->amount_refunded);
        $this->assertSame('200.00', $inv->balance_due);
        $this->assertSame('600.00', $p->fresh()->amount);
        $refund = Payment::query()->where('kind', 'REFUND')->firstOrFail();
        $this->assertSame($p->id, $refund->refund_of_payment_id);
        $this->assertMatchesRegularExpression('/^RFD-\d{4}-\d{6}$/', $refund->receipt_number);
    }

    public function test_refunds_cannot_exceed_what_was_paid_even_across_several_refunds(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $this->pay->requestRefund($p, $w['admin'], '400.00', 'First partial refund');
        try {
            $this->pay->requestRefund($p->fresh(), $w['admin'], '200.01', 'Too much in total');
            $this->fail('over-refund accepted');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $this->pay->requestRefund($p->fresh(), $w['admin'], '200.00', 'Exactly the remainder');
        $this->assertSame('ISSUED', $inv->refresh()->status);
        $this->assertSame('600.00', $inv->balance_due);
    }

    public function test_a_rejected_refund_changes_nothing(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $req = $this->pay->requestRefund($p, $w['rec']->user, '100.00', 'Customer asked');
        app(ApprovalService::class)->decide($req, $w['admin'], false, 'Service was delivered');
        $this->assertSame('PAID', $inv->refresh()->status);
        $this->assertSame(0, Payment::query()->where('kind', 'REFUND')->count());
    }

    public function test_after_a_full_refund_the_invoice_can_be_voided(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $this->pay->requestRefund($p, $w['admin'], '600.00', 'Entire visit cancelled');
        $a = app(InvoiceService::class)->requestVoid($inv->refresh(), $w['admin'], 'Visit cancelled and refunded');
        $this->assertSame('APPROVED', $a->status);
        $this->assertSame('VOID', $inv->refresh()->status);
    }

    public function test_refund_requests_validate_reason_amount_and_duplicates(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        foreach ([['0', 'valid reason'], ['-1', 'valid reason'], ['abc', 'valid reason'], ['10', 'abc']] as [$amt, $why]) {
            try {
                $this->pay->requestRefund($p, $w['rec']->user, $amt, $why);
                $this->fail("accepted $amt/$why");
            } catch (BillingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->pay->requestRefund($p, $w['rec']->user, '10', 'First request');
        $this->expectException(BillingException::class);
        $this->pay->requestRefund($p, $w['rec']->user, '10', 'Second request');
    }

    // ---- receipts -------------------------------------------------------------------------------------------------

    public function test_a_part_payment_receipt_shows_the_true_balance_and_never_says_paid_in_full(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p1 = B::pay($inv, $w['rec']->user, '250.00');
        $p2 = B::pay($inv->refresh(), $w['rec']->user, '350.00');
        $r1 = app(ReceiptService::class)->data($p1);
        $this->assertSame('350.00', $r1['balanceAfter']);
        $this->assertFalse($r1['fullySettledAtThisPoint']);
        $r2 = app(ReceiptService::class)->data($p2);
        $this->assertSame('0.00', $r2['balanceAfter']);
        $this->assertTrue($r2['fullySettledAtThisPoint']);
        $this->actingAs($w['rec']->user)->withSession(['auth.clinic_id' => $w['clinic']->id, 'auth.profile_id' => $w['rec']->id]);
        $html = $this->get(route('payments.receipt', $p1))->assertOk()->getContent();
        $this->assertStringContainsString($p1->receipt_number, $html);
        $this->assertStringContainsString('Part payment', $html);
        $this->assertStringNotContainsString('fully paid at this point', $html);
        $this->assertStringContainsString('not verified with a bank', $html);
    }

    public function test_legacy_payments_get_one_receipt_number_on_first_view_and_it_never_changes(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $id = DB::table('payments')->insertGetId(['payment_id' => 'LEGACY-1', 'invoice_id' => $inv->id, 'amount' => '100.00', 'method' => 'Cash', 'status' => 'Paid', 'verification' => 'LEGACY_UNVERIFIED']);
        $p = Payment::query()->findOrFail($id);
        $this->assertNull($p->receipt_number);
        $n1 = app(ReceiptService::class)->ensureNumber($p)->receipt_number;
        $n2 = app(ReceiptService::class)->ensureNumber(Payment::query()->findOrFail($id))->receipt_number;
        $this->assertNotNull($n1);
        $this->assertSame($n1, $n2);
    }

    public function test_legacy_refunded_payment_rows_are_never_counted_as_received(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        DB::table('payments')->insert(['payment_id' => 'LEGACY-R', 'invoice_id' => $inv->id, 'amount' => '600.00', 'method' => 'Card', 'status' => 'Refunded', 'verification' => 'LEGACY_UNVERIFIED']);
        B::pay($inv->refresh(), $w['rec']->user, '100.00');
        $this->assertSame('100.00', $inv->refresh()->amount_paid);
        $this->assertSame('PARTIALLY_PAID', $inv->status);
    }
}
