<?php

namespace Tests\Feature\Billing;

use App\Exceptions\FinancialIntegrityException;
use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\InvoiceItem;
use App\Services\Billing\ApprovalService;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BillingFixtures as B;
use Tests\TestCase;

class InvoiceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private InvoiceService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(InvoiceService::class);
    }

    public function test_creating_a_draft_links_appointment_patient_and_clinic_and_adds_no_charges(): void
    {
        $w = B::world();
        [$inv, $created] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        $this->assertTrue($created);
        $this->assertSame('DRAFT', $inv->status);
        $this->assertSame($w['patient']->id, $inv->patient_id);
        $this->assertSame($w['clinic']->id, $inv->clinic_id);
        $this->assertSame($w['appt']->id, $inv->appointment_id);
        $this->assertSame(0, $inv->invoiceItems()->count(), 'nothing may be charged automatically');
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $inv->invoice_number);
    }

    public function test_repeating_creation_for_the_same_appointment_returns_the_same_invoice(): void
    {
        $w = B::world();
        [$a] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        [$b, $created] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        $this->assertFalse($created);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Invoice::query()->where('appointment_id', $w['appt']->id)->count());
    }

    public function test_the_database_itself_refuses_a_second_live_invoice_for_one_appointment(): void
    {
        $w = B::world();
        B::draft($w);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('invoices')->insert(['invoice_number' => 'RAW-1', 'appointment_id' => $w['appt']->id, 'patient_id' => $w['patient']->id, 'clinic_id' => $w['clinic']->id, 'subtotal' => 1, 'discount' => 0, 'tax_gst' => 0, 'total_amount' => 1, 'payment_status' => 'Pending']);
    }

    public function test_unseen_or_cancelled_visits_cannot_be_billed(): void
    {
        foreach (['CONFIRMED', 'CANCELLED', 'NO_SHOW'] as $status) {
            $w = B::world($status);
            try {
                $this->svc->createDraft($w['appt'], $w['rec']->user);
                $this->fail("billed a $status visit");
            } catch (BillingException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_invoice_numbers_are_unique_and_sequential(): void
    {
        $nums = [];
        for ($i = 0; $i < 4; $i++) {
            $nums[] = B::draft(B::world())->invoice_number;
        }
        $this->assertCount(4, array_unique($nums));
        $seq = array_map(fn ($n) => (int) substr($n, -6), $nums);
        $this->assertSame(range($seq[0], $seq[0] + 3), $seq);
    }

    public function test_items_can_be_added_updated_and_removed_on_a_draft_and_totals_follow(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '500.00'], ['Dressing', '2', '100.00']]);
        $this->assertSame('700.00', $inv->subtotal);
        $this->assertSame('700.00', $inv->total_amount);
        $item = $inv->invoiceItems->firstWhere('description', 'Dressing');
        $this->svc->updateItem($inv, $item, $w['rec']->user, ['item_type' => 'service', 'description' => 'Dressing', 'quantity' => 3, 'unit_price' => '100.00']);
        $this->assertSame('800.00', $inv->refresh()->total_amount);
        $this->svc->removeItem($inv, $item, $w['rec']->user);
        $this->assertSame('500.00', $inv->refresh()->total_amount);
        $this->assertSame(1, $inv->invoiceItems()->count());
    }

    public function test_the_doctors_listed_fee_is_suggested_once_and_never_twice(): void
    {
        $w = B::world();
        $w['doctor']->forceFill(['consultation_fee' => '400.00'])->save();
        [$inv] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        $this->svc->addConsultationFee($inv, $w['rec']->user);
        $this->assertSame('400.00', $inv->refresh()->total_amount);
        $this->expectException(BillingException::class);
        $this->svc->addConsultationFee($inv, $w['rec']->user);
    }

    public function test_invalid_line_input_is_rejected(): void
    {
        $w = B::world();
        [$inv] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        foreach ([['quantity' => 0, 'unit_price' => '10.00'], ['quantity' => 1, 'unit_price' => '-5.00'], ['quantity' => 1, 'unit_price' => '1.005'], ['quantity' => 1, 'unit_price' => 'abc']] as $bad) {
            try {
                $this->svc->addItem($inv, $w['rec']->user, $bad + ['item_type' => 'other', 'description' => 'x']);
                $this->fail('accepted '.json_encode($bad));
            } catch (BillingException|\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $inv->invoiceItems()->count());
    }

    public function test_gst_is_applied_only_when_enabled_and_only_to_taxable_lines(): void
    {
        $w = B::world();
        $cat = B::gst($w['clinic']);
        [$inv] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        $u = $w['rec']->user;
        $this->svc->addItem($inv, $u, ['item_type' => 'consultation', 'description' => 'Consult (exempt)', 'quantity' => 1, 'unit_price' => '500.00']);
        $this->svc->addItem($inv, $u, ['item_type' => 'service', 'description' => 'Service (5%)', 'quantity' => 1, 'unit_price' => '200.00', 'tax_category_id' => $cat->id]);
        $this->svc->setDiscount($inv, $u, 'FIXED', '50', 'Loyalty discount');
        $inv->refresh();
        $this->assertSame('9.29', $inv->tax_gst);
        $this->assertSame('659.29', $inv->total_amount);
        $this->assertTrue($inv->gst_applied);
        $this->svc->setSupplyType($inv, $u, 'INTER');
        $inv->refresh();
        $this->assertSame('9.29', $inv->tax_igst);
        $this->assertSame('0.00', $inv->tax_cgst);
    }

    public function test_gst_stays_off_when_the_clinic_has_not_enabled_it(): void
    {
        $w = B::world();
        $cat = \App\Models\TaxCategory::query()->create(['code' => 'X18', 'name' => '18%', 'rate_percent' => '18', 'is_exempt' => false, 'is_active' => true]);
        $inv = B::draft($w, [['Service', '1', '1000.00']], $cat->id);
        $this->assertSame('0.00', $inv->tax_gst);
        $this->assertFalse($inv->gst_applied);
    }

    public function test_finalizing_freezes_the_invoice_and_records_history(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $this->assertSame('ISSUED', $inv->status);
        $this->assertSame($inv->total_amount, $inv->balance_due);
        $this->assertNotNull($inv->finalized_at);
        $types = InvoiceEvent::query()->where('invoice_id', $inv->id)->pluck('event_type')->all();
        $this->assertContains('CREATED', $types);
        $this->assertContains('ISSUED', $types);
        foreach ([fn () => $this->svc->addItem($inv, $w['rec']->user, ['item_type' => 'other', 'description' => 'late', 'quantity' => 1, 'unit_price' => '1.00']),
            fn () => $this->svc->finalize($inv, $w['rec']->user), fn () => $this->svc->setDiscount($inv, $w['rec']->user, 'FIXED', '1', 'too late')] as $try) {
            try {
                $try();
                $this->fail('an issued invoice was changed');
            } catch (BillingException $e) {
                $this->assertSame(409, $e->status);
            }
        }
    }

    public function test_an_empty_or_zero_invoice_cannot_be_issued(): void
    {
        $w = B::world();
        [$inv] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        try {
            $this->svc->finalize($inv, $w['rec']->user);
            $this->fail('empty invoice issued');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $this->svc->addItem($inv, $w['rec']->user, ['item_type' => 'other', 'description' => 'Free', 'quantity' => 1, 'unit_price' => '0.00']);
        $this->expectException(BillingException::class);
        $this->svc->finalize($inv, $w['rec']->user);
    }

    public function test_issued_invoices_are_immutable_at_model_and_database_level(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        try {
            $inv->forceFill(['total_amount' => '1.00'])->save();
            $this->fail('model allowed editing an issued invoice');
        } catch (FinancialIntegrityException) {
            $this->addToAssertionCount(1);
        }
        foreach ([fn () => DB::table('invoices')->where('id', $inv->id)->update(['total_amount' => '1.00']),
            fn () => DB::table('invoices')->where('id', $inv->id)->delete(),
            fn () => DB::table('invoice_items')->where('invoice_id', $inv->id)->update(['unit_price' => '1.00']),
            fn () => DB::table('invoice_items')->where('invoice_id', $inv->id)->delete(),
            fn () => DB::table('invoice_items')->insert(['invoice_id' => $inv->id, 'item_type' => 'other', 'description' => 'sneaky', 'quantity' => 1, 'unit_price' => '1', 'line_total' => '1'])] as $i => $raw) {
            try {
                $raw();
                $this->fail("raw SQL #$i changed an issued invoice");
            } catch (\Illuminate\Database\QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('600.00', $inv->fresh()->total_amount);
        $this->assertSame(1, InvoiceItem::query()->where('invoice_id', $inv->id)->count());
    }

    public function test_history_is_append_only(): void
    {
        $inv = B::issued(B::world());
        $e = InvoiceEvent::query()->where('invoice_id', $inv->id)->firstOrFail();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('invoice_events')->where('id', $e->id)->delete();
    }

    public function test_stale_forms_are_rejected_with_the_version_guard(): void
    {
        $w = B::world();
        $inv = B::draft($w);
        $old = (int) $inv->version;
        $this->svc->addItem($inv, $w['rec']->user, ['item_type' => 'other', 'description' => 'second tab', 'quantity' => 1, 'unit_price' => '10.00']);
        $this->expectException(BillingException::class);
        $this->svc->addItem($inv, $w['rec']->user, ['item_type' => 'other', 'description' => 'stale tab', 'quantity' => 1, 'unit_price' => '10.00'], $old);
    }

    // ---- discounts ------------------------------------------------------------------------------------------------

    public function test_a_receptionist_discount_within_the_limit_applies_immediately_and_records_who_and_why(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '1000.00']]);
        $this->svc->setDiscount($inv, $w['rec']->user, 'PERCENT', '5', 'Senior citizen');
        $inv->refresh();
        $this->assertSame('50.00', $inv->discount);
        $this->assertSame('950.00', $inv->total_amount);
        $this->assertSame('NOT_REQUIRED', $inv->discount_approval);
        $this->assertSame($w['rec']->user->id, $inv->discount_authorized_by_user_id);
        $this->assertNotNull($inv->discount_authorized_at);
        $this->assertSame('Senior citizen', $inv->discount_reason);
    }

    public function test_discounts_that_are_negative_zero_too_large_or_reasonless_are_rejected(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '100.00']]);
        $u = $w['rec']->user;
        foreach ([['FIXED', '-5', 'valid reason'], ['FIXED', '0', 'valid reason'], ['FIXED', '100.01', 'valid reason'], ['PERCENT', '101', 'valid reason'], ['FIXED', '5', ''], ['FIXED', '5', 'abc']] as [$t, $v, $r]) {
            try {
                $this->svc->setDiscount($inv, $u, $t, $v, $r);
                $this->fail("accepted $t $v '$r'");
            } catch (BillingException|\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('100.00', $inv->refresh()->total_amount);
    }

    public function test_a_larger_discount_waits_for_admin_approval_and_does_not_reduce_the_total_until_approved(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '1000.00']]);
        $this->svc->setDiscount($inv, $w['rec']->user, 'PERCENT', '30', 'Staff relative');
        $inv->refresh();
        $this->assertSame('PENDING', $inv->discount_approval);
        $this->assertSame('1000.00', $inv->total_amount);
        try {
            $this->svc->finalize($inv, $w['rec']->user);
            $this->fail('issued with a pending discount');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $a = BillingApproval::query()->where('invoice_id', $inv->id)->firstOrFail();
        app(ApprovalService::class)->decide($a, $w['admin'], true, 'Approved by owner');
        $inv->refresh();
        $this->assertSame('APPROVED', $inv->discount_approval);
        $this->assertSame('300.00', $inv->discount);
        $this->assertSame('700.00', $inv->total_amount);
        $this->assertSame($w['admin']->id, $inv->discount_authorized_by_user_id);
        $a->refresh();
        $this->assertSame('APPROVED', $a->status);
        $this->assertSame($w['admin']->id, $a->decided_by_user_id);
        $this->assertNotNull($a->decided_at);
        $this->assertSame('Approved by owner', $a->decision_reason);
    }

    public function test_a_rejected_discount_is_removed_and_the_reason_is_recorded(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '1000.00']]);
        $this->svc->setDiscount($inv, $w['rec']->user, 'FIXED', '900', 'Friend of owner');
        $a = BillingApproval::query()->where('invoice_id', $inv->id)->firstOrFail();
        try {
            app(ApprovalService::class)->decide($a, $w['admin'], false, '');
            $this->fail('rejection without a reason');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        app(ApprovalService::class)->decide($a, $w['admin'], false, 'Not justified');
        $inv->refresh();
        $this->assertSame('NONE', $inv->discount_type);
        $this->assertSame('1000.00', $inv->total_amount);
        $this->assertSame('REJECTED', $a->refresh()->status);
        $this->assertSame('Not justified', $a->decision_reason);
    }

    public function test_the_receptionist_limit_is_configurable_per_clinic(): void
    {
        $w = B::world();
        (new \App\Models\BillingSetting)->forceFill(['clinic_id' => $w['clinic']->id, 'receptionist_discount_max_percent' => '50', 'receptionist_discount_max_amount' => '5000'])->save();
        $inv = B::draft($w, [['Consultation', '1', '1000.00']]);
        $this->svc->setDiscount($inv, $w['rec']->user, 'PERCENT', '40', 'Charity case');
        $this->assertSame('NOT_REQUIRED', $inv->refresh()->discount_approval);
        $this->assertSame('600.00', $inv->total_amount);
    }

    public function test_an_admin_discount_needs_no_second_approval(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Consultation', '1', '1000.00']]);
        $this->svc->setDiscount($inv, $w['admin'], 'PERCENT', '90', 'Owner decision');
        $this->assertSame('APPROVED', $inv->refresh()->discount_approval);
        $this->assertSame('100.00', $inv->total_amount);
    }

    // ---- void -----------------------------------------------------------------------------------------------------

    public function test_a_receptionist_can_only_request_a_void_and_an_admin_decides(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $approval = $this->svc->requestVoid($inv, $w['rec']->user, 'Entered for the wrong patient');
        $this->assertSame('PENDING', $approval->status);
        $this->assertSame('ISSUED', $inv->refresh()->status, 'still live until approved');
        app(ApprovalService::class)->decide($approval, $w['admin'], true, 'Confirmed');
        $inv->refresh();
        $this->assertSame('VOID', $inv->status);
        $this->assertSame('0.00', $inv->balance_due);
        $this->assertSame($w['admin']->id, $inv->voided_by_user_id);
        $this->assertNotNull($inv->void_reason);
    }

    public function test_an_admin_voids_directly_but_it_is_still_recorded_as_an_approved_decision(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $a = $this->svc->requestVoid($inv, $w['admin'], 'Duplicate of another invoice');
        $this->assertSame('APPROVED', $a->status);
        $this->assertSame('VOID', $inv->refresh()->status);
    }

    public function test_voiding_frees_the_appointment_for_a_corrected_invoice_and_keeps_both_traceable(): void
    {
        $w = B::world();
        $first = B::issued($w);
        $this->svc->requestVoid($first, $w['admin'], 'Wrong amount entered');
        [$second, $created] = $this->svc->createDraft($w['appt'], $w['rec']->user);
        $this->assertTrue($created);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, Invoice::query()->where('appointment_id', $w['appt']->id)->count());
    }

    public function test_voiding_is_refused_while_money_is_held_and_a_void_cannot_be_repeated(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        B::pay($inv, $w['rec']->user, '100.00');
        try {
            $this->svc->requestVoid($inv->refresh(), $w['admin'], 'Trying to void a paid invoice');
            $this->fail('voided with payments');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $w2 = B::world();
        $inv2 = B::issued($w2);
        $this->svc->requestVoid($inv2, $w2['admin'], 'First void');
        $this->expectException(BillingException::class);
        $this->svc->requestVoid($inv2->refresh(), $w2['admin'], 'Second void');
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $a = $this->svc->requestVoid($inv, $w['rec']->user, 'Wrong patient');
        app(ApprovalService::class)->decide($a, $w['admin'], false, 'Keep it');
        $this->expectException(BillingException::class);
        app(ApprovalService::class)->decide($a->refresh(), $w['admin'], true, 'Changed my mind');
    }

    public function test_non_admins_cannot_decide_approvals(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $a = $this->svc->requestVoid($inv, $w['rec']->user, 'Wrong patient');
        $this->expectException(BillingException::class);
        app(ApprovalService::class)->decide($a, $w['rec']->user, true, 'self approval');
    }

    public function test_only_one_pending_request_per_invoice_and_type(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $this->svc->requestVoid($inv, $w['rec']->user, 'First request');
        $this->expectException(BillingException::class);
        $this->svc->requestVoid($inv, $w['rec']->user, 'Second request');
    }
}
