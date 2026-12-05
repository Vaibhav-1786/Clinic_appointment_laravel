<?php

namespace Tests\Feature\Billing;

use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\InsuranceProfile;
use App\Models\Payment;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Role matrix, IDOR, clinic isolation, mass assignment and "no financial override" checks, all through real HTTP requests. */
class BillingAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_guests_are_sent_to_login_for_every_billing_screen(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '10.00');
        foreach ([route('invoices.show', $inv), route('invoices.print', $inv), route('payments.receipt', $p), route('receptionist.billing.dashboard'), route('patient.billing.invoices'), route('doctor.billing.index'), route('admin.billing.overview')] as $url) {
            $this->get($url)->assertRedirect();
        }
    }

    public function test_each_role_reaches_only_its_own_billing_home(): void
    {
        $w = B::world();
        $this->asReceptionist($w['rec'])->get(route('receptionist.billing.dashboard'))->assertOk()->assertSee('Billing desk');
        $this->asReceptionist($w['rec'])->get(route('patient.billing.invoices'))->assertForbidden();
        $this->asReceptionist($w['rec'])->get(route('admin.billing.overview'))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('patient.billing.invoices'))->assertOk();
        $this->asPatient($w['patient'])->get(route('receptionist.billing.dashboard'))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('admin.billing.overview'))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.billing.index'))->assertOk();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('receptionist.billing.dashboard'))->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->get(route('admin.billing.overview'))->assertOk();
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->get(route('receptionist.billing.dashboard'))->assertForbidden();
    }

    public function test_a_patient_sees_only_their_own_issued_invoices_never_drafts_or_anothers(): void
    {
        $w = B::world();
        $draft = B::draft($w);
        $w2 = B::world();
        $other = B::issued($w2);
        $this->asPatient($w['patient'])->get(route('invoices.show', $draft))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('invoices.show', $other))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('invoices.print', $other))->assertForbidden();
        app(InvoiceService::class)->finalize($draft, $w['rec']->user);
        $this->asPatient($w['patient'])->get(route('invoices.show', $draft))->assertOk()->assertSee($draft->invoice_number)->assertDontSee('Record a payment');
        $list = $this->asPatient($w['patient'])->get(route('patient.billing.invoices'))->assertOk()->getContent();
        $this->assertStringContainsString($draft->invoice_number, $list);
        $this->assertStringNotContainsString($other->invoice_number, $list);
    }

    public function test_a_patient_cannot_open_another_patients_receipt_or_payment_list_entries(): void
    {
        $w = B::world();
        $w2 = B::world();
        $inv2 = B::issued($w2);
        $p2 = B::pay($inv2, $w2['rec']->user, '50.00');
        $this->asPatient($w['patient'])->get(route('payments.receipt', $p2))->assertForbidden();
        $mine = B::pay(B::issued($w), $w['rec']->user, '70.00');
        $this->asPatient($w['patient'])->get(route('payments.receipt', $mine))->assertOk();
        $html = $this->asPatient($w['patient'])->get(route('patient.billing.payments'))->assertOk()->getContent();
        $this->assertStringContainsString($mine->payment_id, $html);
        $this->assertStringNotContainsString($p2->payment_id, $html);
    }

    public function test_family_member_visits_are_billed_to_and_visible_to_the_account_holder_only(): void
    {
        $w = B::world();
        $fm = Fixtures::familyMember($w['patient']);
        $appt = Fixtures::appointment($w['patient'], $w['doctor'], $w['clinic'], '2030-02-01', '09:00:00', 'COMPLETED');
        $appt->forceFill(['family_member_id' => $fm->id])->save();
        [$inv] = app(InvoiceService::class)->createDraft($appt, $w['rec']->user);
        app(InvoiceService::class)->addItem($inv, $w['rec']->user, ['item_type' => 'other', 'description' => 'x', 'quantity' => 1, 'unit_price' => '50']);
        app(InvoiceService::class)->finalize($inv, $w['rec']->user);
        $this->assertSame($w['patient']->id, $inv->patient_id);
        $this->asPatient($w['patient'])->get(route('invoices.show', $inv))->assertOk()->assertSee($fm->full_name);
        $this->asPatient(Fixtures::patient())->get(route('invoices.show', $inv))->assertForbidden();
    }

    public function test_doctors_read_only_their_own_appointments_invoices_and_cannot_change_anything(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $otherDoctor = Fixtures::doctor($w['clinic']);
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('invoices.show', $inv))->assertOk()->assertDontSee('Record a payment')->assertDontSee('Issue invoice')->assertDontSee('Insurance');
        $this->asDoctor($otherDoctor, $w['clinic'])->get(route('invoices.show', $inv))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->post(route('receptionist.billing.payments.store', $inv), ['amount' => '10', 'method' => 'Cash', 'idempotency_key' => B::key()])->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->post(route('receptionist.billing.invoices.store'), ['appointment_id' => $w['appt']->id])->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->post(route('receptionist.billing.void', $inv), ['reason' => 'doctor tries'])->assertForbidden();
        $this->assertSame(0, $inv->payments()->count());
        $this->assertSame('ISSUED', $inv->refresh()->status);
        $list = $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.billing.index'))->assertOk()->getContent();
        $this->assertStringContainsString($inv->invoice_number, $list);
    }

    public function test_a_doctor_at_a_different_clinic_session_is_refused(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $otherClinic = Fixtures::clinic();
        \App\Models\ClinicDoctor::create(['clinic_id' => $otherClinic->id, 'doctor_id' => $w['doctor']->id]);
        $this->asDoctor($w['doctor'], $otherClinic)->get(route('invoices.show', $inv))->assertForbidden();
    }

    public function test_receptionists_cannot_touch_another_clinics_invoices(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $w2 = B::world();
        $r2 = $w2['rec'];
        $this->asReceptionist($r2)->get(route('invoices.show', $inv))->assertForbidden();
        $this->asReceptionist($r2)->post(route('receptionist.billing.payments.store', $inv), ['amount' => '10', 'method' => 'Cash', 'idempotency_key' => B::key()])->assertForbidden();
        $this->asReceptionist($r2)->post(route('receptionist.billing.invoices.store'), ['appointment_id' => $w['appt']->id])->assertForbidden();
        $p = B::pay($inv, $w['rec']->user, '10.00');
        $this->asReceptionist($r2)->get(route('payments.receipt', $p))->assertForbidden();
        $this->asReceptionist($r2)->post(route('receptionist.billing.refund', $p), ['amount' => '5', 'reason' => 'cross clinic'])->assertForbidden();
        $this->assertSame(1, $inv->payments()->count());
        $list = $this->asReceptionist($r2)->get(route('receptionist.billing.invoices.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString($inv->invoice_number, $list);
    }

    public function test_a_clinic_cannot_be_switched_by_a_request_parameter(): void
    {
        $w = B::world();
        $w2 = B::world();
        $inv2 = B::issued($w2);
        $this->asReceptionist($w['rec'])->get(route('receptionist.billing.invoices.index', ['clinic_id' => $w2['clinic']->id]))->assertOk()->assertDontSee($inv2->invoice_number);
    }

    public function test_the_full_receptionist_workflow_over_http(): void
    {
        $w = B::world();
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.invoices.store'), ['appointment_id' => $w['appt']->id])->assertRedirect();
        $inv = Invoice::query()->where('appointment_id', $w['appt']->id)->firstOrFail();
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.items.store', $inv), ['item_type' => 'consultation', 'description' => 'Consultation', 'quantity' => 1, 'unit_price' => '500.00'])->assertSessionHasNoErrors();
        $this->asReceptionist($w['rec'])->put(route('receptionist.billing.discount', $inv), ['discount_type' => 'FIXED', 'discount_value' => '50', 'discount_reason' => 'Regular patient'])->assertSessionHasNoErrors();
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.issue', $inv))->assertSessionHas('status');
        $this->assertSame('450.00', $inv->refresh()->total_amount);
        $key = B::key();
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.payments.store', $inv), ['amount' => '200', 'method' => 'UPI', 'reference' => 'UTR9', 'idempotency_key' => $key])->assertSessionHas('status');
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.payments.store', $inv), ['amount' => '200', 'method' => 'UPI', 'reference' => 'UTR9', 'idempotency_key' => $key])->assertSessionHas('status');   // double submit
        $this->assertSame(1, $inv->payments()->count());
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.payments.store', $inv), ['amount' => '999', 'method' => 'Cash', 'idempotency_key' => B::key()])->assertSessionHas('error');
        $this->assertSame('250.00', $inv->refresh()->balance_due);
        $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->assertSee('Record a payment')->assertSee('₹250.00');
    }

    public function test_mass_assignment_cannot_set_money_status_or_ownership(): void
    {
        $w = B::world();
        $inv = B::draft($w, []);
        $w2 = B::world();
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.items.store', $inv), [
            'item_type' => 'other', 'description' => 'Item', 'quantity' => 1, 'unit_price' => '100.00',
            'line_total' => '0.01', 'total_amount' => '0.01', 'status' => 'PAID', 'invoice_id' => 999999, 'patient_id' => $w2['patient']->id, 'amount_paid' => '100.00',
        ])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame('100.00', $inv->total_amount);
        $this->assertSame('DRAFT', $inv->status);
        $this->assertSame($w['patient']->id, $inv->patient_id);
        $this->assertSame('0.00', $inv->amount_paid);
        $this->assertSame('100.00', $inv->invoiceItems->first()->line_total);
        $this->assertSame([], (new Invoice)->getFillable() === ['appointment_id', 'patient_id', 'clinic_id'] ? [] : ['fillable widened']);
        $this->assertSame([], (new Payment)->getFillable());
    }

    public function test_a_line_from_another_invoice_cannot_be_edited_through_this_one(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['Mine', '1', '10.00']]);
        $w2 = B::world();
        $theirs = B::draft($w2, [['Theirs', '1', '99.00']]);
        $item = $theirs->invoiceItems->first();
        $this->asReceptionist($w['rec'])->put(route('receptionist.billing.items.update', [$inv, $item]), ['item_type' => 'other', 'description' => 'pwn', 'quantity' => 1, 'unit_price' => '1.00'])->assertSessionHas('error');
        $this->asReceptionist($w['rec'])->delete(route('receptionist.billing.items.destroy', [$inv, $item]))->assertSessionHas('error');
        $this->assertSame('Theirs', $item->fresh()->description);
    }

    public function test_receptionists_cannot_decide_approvals(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $a = app(InvoiceService::class)->requestVoid($inv, $w['rec']->user, 'Wrong patient');
        $this->asReceptionist($w['rec'])->post(route('admin.billing.decide', $a), ['decision' => 'approve'])->assertForbidden();
        $this->asPatient($w['patient'])->post(route('admin.billing.decide', $a), ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('PENDING', $a->fresh()->status);
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->post(route('admin.billing.decide', $a), ['decision' => 'approve', 'reason' => 'ok'])->assertSessionHas('status');
        $this->assertSame('VOID', $inv->refresh()->status);
    }

    public function test_admin_is_read_only_for_money_and_cannot_record_payments_or_edit_lines(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->get(route('invoices.show', $inv))->assertOk()->assertDontSee('Record a payment')->assertDontSee('Issue invoice');
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->post(route('receptionist.billing.payments.store', $inv), ['amount' => '10', 'method' => 'Cash', 'idempotency_key' => B::key()])->assertForbidden();
        $this->assertSame(0, $inv->payments()->count());
    }

    public function test_legacy_review_flags_block_payments_until_an_admin_clears_them_with_a_note(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        \Illuminate\Support\Facades\DB::table('invoices')->where('id', $inv->id)->update(['needs_review' => 1, 'review_note' => 'Several live legacy invoices']);
        $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->assertSee('Flagged for review')->assertDontSee('Record a payment');
        $this->asReceptionist($w['rec'])->post(route('admin.billing.review', $inv), ['reason' => 'self clearing'])->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->post(route('admin.billing.review', $inv), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->post(route('admin.billing.review', $inv), ['reason' => 'Checked against paper ledger'])->assertSessionHas('status');
        $this->assertFalse($inv->refresh()->needs_review);
        B::pay($inv, $w['rec']->user, '10.00');
        $this->assertSame(1, $inv->payments()->count());
    }

    public function test_the_audit_history_screen_is_admin_only_and_lists_events(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $this->asReceptionist($w['rec'])->get(route('admin.billing.events'))->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->get(route('admin.billing.events'))->assertOk()->assertSee($inv->invoice_number)->assertSee('Issued');
    }

    public function test_billing_pages_escape_user_supplied_text(): void
    {
        $w = B::world();
        $inv = B::draft($w, [['<script>alert(1)</script>', '1', '10.00']]);
        $html = $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_billing_writes_are_rate_limited(): void
    {
        $w = B::world();
        $inv = B::draft($w);
        $hit429 = false;
        for ($i = 0; $i < 70 && ! $hit429; $i++) {
            $hit429 = $this->asReceptionist($w['rec'])->post(route('receptionist.billing.items.store', $inv), ['item_type' => 'other', 'description' => '', 'quantity' => 1, 'unit_price' => '1'])->status() === 429;
        }
        $this->assertTrue($hit429, 'billing-actions throttle never triggered');
    }
}
