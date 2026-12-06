<?php

namespace Tests\Feature\Billing;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Migration rehearsal on the disposable test database: roll the Milestone 7 migrations back to the original schema, insert legacy-style billing
 * rows exactly as the old application could have written them, migrate forward, and verify nothing was lost, renumbered or mislabelled.
 * Destructive by design (it runs migrate:fresh afterwards), so it only runs against a database whose name ends in "_test". Group: migration.
 */
#[\PHPUnit\Framework\Attributes\Group('migration')]
class LegacyBillingMigrationTest extends TestCase
{
    private const STEPS = 38;   // 38 = migration 135 (patient terms consent columns; its down() passes on this empty rehearsal DB) + migration 134 (Area as text; its down() passes on this empty rehearsal DB) + the 36 below: 32 = the 1 clinic-workflow migration + the 5 M6-completion migrations + the 3 Milestone 11 + the 7 Milestone 10 + the 3 Milestone 9 + the 6 Milestone 8 migrations (rolled back first) + the 8 Milestone 7 migrations under test

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));
        Artisan::call('migrate:fresh');
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }

    public function test_legacy_rows_survive_migration_with_ids_preserved_and_refunds_flagged_not_converted(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('invoices', 'status'), 'rolled back to the original schema');
        $this->assertSame(['id', 'invoice_number', 'appointment_id', 'patient_id', 'clinic_id', 'subtotal', 'discount', 'tax_gst', 'total_amount', 'payment_status', 'created_at'], Schema::getColumnListing('invoices'));

        $c = Fixtures::clinic();
        $d = Fixtures::doctor($c);
        $p = Fixtures::patient();
        $appt = fn (int $i) => Fixtures::appointment($p, $d, $c, '2030-04-0'.$i, '10:00:00');
        $inv = fn (string $n, $a, string $total, string $st, string $disc = '0') => DB::table('invoices')->insertGetId(['invoice_number' => $n, 'appointment_id' => $a->id, 'patient_id' => $p->id, 'clinic_id' => $c->id,
            'subtotal' => $total + $disc, 'discount' => $disc, 'tax_gst' => 0, 'total_amount' => $total, 'payment_status' => $st]);
        $pay = fn (string $n, int $i, string $amt, string $st, string $m = 'Cash') => DB::table('payments')->insertGetId(['payment_id' => $n, 'invoice_id' => $i, 'amount' => $amt, 'method' => $m, 'status' => $st]);
        [$a1, $a2, $a3, $a4, $a5] = [$appt(1), $appt(2), $appt(3), $appt(4), $appt(5)];
        $paid = $inv('LEG-PAID', $a1, '500.00', 'Paid');
        $pay('LP-1', $paid, '500.00', 'Paid', 'UPI');
        $part = $inv('LEG-PART', $a2, '800.00', 'Partially Paid');
        $pay('LP-2', $part, '300.00', 'Partially Paid');
        $refd = $inv('LEG-REFUNDED', $a3, '600.00', 'Refunded');
        $refPay = $pay('LP-3', $refd, '600.00', 'Refunded', 'Card');
        $pend = $inv('LEG-PEND', $a4, '400.00', 'Pending', '50.00');
        $canc = $inv('LEG-CANC', $a5, '700.00', 'Cancelled');
        $dup = $inv('LEG-DUP', $a4, '400.00', 'Pending');
        $ghost = $inv('LEG-GHOST', $a1, '500.00', 'Paid');   // "Paid" with no payment rows
        DB::table('insurance_profiles')->insert(['patient_id' => $p->id, 'provider' => 'Legacy Cover', 'policy_number' => 'LEGACY-PLAIN-1', 'policy_type' => 'Individual']);

        $before = DB::table('invoices')->orderBy('id')->get(['id', 'invoice_number', 'appointment_id', 'patient_id', 'clinic_id', 'subtotal', 'discount', 'tax_gst', 'total_amount', 'payment_status'])->map(fn ($r) => (array) $r)->all();
        $paymentsBefore = DB::table('payments')->orderBy('id')->get(['id', 'payment_id', 'invoice_id', 'amount', 'method', 'status'])->map(fn ($r) => (array) $r)->all();

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        // identity and original values untouched
        $after = DB::table('invoices')->orderBy('id')->get(['id', 'invoice_number', 'appointment_id', 'patient_id', 'clinic_id', 'subtotal', 'discount', 'tax_gst', 'total_amount', 'payment_status'])->map(fn ($r) => (array) $r)->all();
        $this->assertEquals($before, $after);
        $this->assertEquals($paymentsBefore, DB::table('payments')->orderBy('id')->get(['id', 'payment_id', 'invoice_id', 'amount', 'method', 'status'])->map(fn ($r) => (array) $r)->all());

        $row = fn (int $id) => DB::table('invoices')->find($id);
        $this->assertSame(['PAID', '500.00', '0.00', 0], [$row($paid)->status, $row($paid)->amount_paid, $row($paid)->balance_due, (int) $row($paid)->needs_review]);
        $this->assertSame(['PARTIALLY_PAID', '300.00', '500.00', 0], [$row($part)->status, $row($part)->amount_paid, $row($part)->balance_due, (int) $row($part)->needs_review]);
        $this->assertSame('ISSUED', $row($pend)->status);
        $this->assertSame('FIXED', $row($pend)->discount_type, 'legacy discount preserved');
        $this->assertSame('50.00', $row($pend)->discount_value);
        $this->assertSame('VOID', $row($canc)->status);

        // refunded: neither PAID nor VOID, original text kept, refund preserved and flagged
        $r = $row($refd);
        $this->assertSame('REFUNDED', $r->status);
        $this->assertSame('Refunded', $r->legacy_payment_status);
        $this->assertSame('Refunded', $r->payment_status);
        $this->assertSame('600.00', $r->amount_refunded);
        $this->assertSame('0.00', $r->amount_paid);
        $this->assertSame(1, (int) $r->needs_review);
        $this->assertSame('Refunded', DB::table('payments')->find($refPay)->status);

        // ambiguous rows are flagged, never silently "fixed"
        $this->assertSame(1, (int) $row($ghost)->needs_review);
        $this->assertSame(1, (int) $row($dup)->needs_review);
        $this->assertNull($row($dup)->active_appointment_key);
        $this->assertSame('A'.$a4->id, $row($pend)->active_appointment_key);
        $this->assertSame('LEGACY_UNVERIFIED', DB::table('payments')->where('payment_id', 'LP-1')->value('verification'));
        $this->assertSame('PAYMENT', DB::table('payments')->where('payment_id', 'LP-1')->value('kind'));
        $this->assertSame('LEGACY-PLAIN-1', DB::table('insurance_profiles')->value('policy_number'), 'legacy plaintext untouched until the explicit encrypt command');

        // rolling back again keeps every legacy row and value
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]));
        $this->assertEquals($before, DB::table('invoices')->orderBy('id')->get(['id', 'invoice_number', 'appointment_id', 'patient_id', 'clinic_id', 'subtotal', 'discount', 'tax_gst', 'total_amount', 'payment_status'])->map(fn ($r) => (array) $r)->all());
        $this->assertSame(count($paymentsBefore), DB::table('payments')->count());
        // and forward once more
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame('REFUNDED', DB::table('invoices')->find($refd)->status);
    }

    public function test_rollback_refuses_to_destroy_data_that_only_exists_after_the_milestone(): void
    {
        $c = Fixtures::clinic();
        $d = Fixtures::doctor($c);
        $p = Fixtures::patient();
        $a = Fixtures::appointment($p, $d, $c, '2030-05-01', '10:00:00');
        $i = DB::table('invoices')->insertGetId(['invoice_number' => 'NEW-1', 'appointment_id' => $a->id, 'patient_id' => $p->id, 'clinic_id' => $c->id, 'subtotal' => 10, 'discount' => 0, 'tax_gst' => 0, 'total_amount' => 10, 'payment_status' => 'Pending', 'status' => 'ISSUED']);
        DB::table('payments')->insert(['payment_id' => 'NEW-P', 'invoice_id' => $i, 'amount' => '10.00', 'method' => 'BANK_TRANSFER', 'status' => 'Paid']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot roll back/');
        Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]);
    }
}
