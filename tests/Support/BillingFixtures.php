<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\BillingSetting;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use Illuminate\Support\Str;

/** Fictional billing rows for Milestone 7 tests. */
class BillingFixtures
{
    /** @return array{clinic: Clinic, doctor: Doctor, patient: Patient, rec: Receptionist, appt: Appointment, admin: User} */
    public static function world(string $apptStatus = 'COMPLETED'): array
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();

        return [
            'clinic' => $clinic, 'doctor' => $doctor, 'patient' => $patient, 'rec' => Fixtures::receptionist($clinic),
            'appt' => Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', $apptStatus), 'admin' => Fixtures::user('admin'),
        ];
    }

    public static function gst(Clinic $clinic, string $code = 'GST5', string $rate = '5.00'): TaxCategory
    {
        $s = new BillingSetting;
        $s->clinic_id = $clinic->id;
        $s->forceFill(['gst_enabled' => true])->save();

        return TaxCategory::query()->create(['code' => $code, 'name' => "GST $rate%", 'rate_percent' => $rate, 'is_exempt' => false, 'is_active' => true]);
    }

    /** @param array<int, array{0:string,1:string,2:string}> $lines [description, qty, price] */
    public static function draft(array $w, array $lines = [['Consultation', '1', '500.00']], ?int $taxCategoryId = null): Invoice
    {
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);
        foreach ($lines as $l) {
            app(InvoiceService::class)->addItem($inv, $w['rec']->user, ['item_type' => 'service', 'description' => $l[0], 'quantity' => $l[1], 'unit_price' => $l[2], 'tax_category_id' => $taxCategoryId]);
        }

        return $inv->refresh();
    }

    public static function issued(array $w, array $lines = [['Consultation', '1', '600.00']]): Invoice
    {
        $inv = self::draft($w, $lines);

        return app(InvoiceService::class)->finalize($inv, $w['rec']->user);
    }

    public static function key(): string
    {
        return (string) Str::uuid();
    }

    public static function pay(Invoice $inv, User $actor, string $amount, string $method = 'Cash', ?string $key = null): \App\Models\Payment
    {
        return app(\App\Services\Billing\PaymentService::class)->record($inv, $actor, ['amount' => $amount, 'method' => $method, 'idempotency_key' => $key ?? self::key()])[0];
    }
}
