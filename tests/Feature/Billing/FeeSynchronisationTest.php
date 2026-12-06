<?php

namespace Tests\Feature\Billing;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Services\Appointments\BookingService;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceService;
use App\Services\Clinics\DoctorFeeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Feature 3: one authoritative fee (doctors.consultation_fee, valid only for a doctor linked to the clinic) feeds the receptionist's
 * billing suggestion and every patient-facing doctor / clinic screen; historical financial records never change.
 */
class FeeSynchronisationTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    private function setFee(Doctor $d, ?string $fee): void
    {
        $d->forceFill(['consultation_fee' => $fee])->save();
    }

    // ------------------------------------------------------------------ receptionist billing

    public function test_the_receptionist_sees_the_doctors_latest_fee_before_adding_it_and_nothing_is_added_automatically(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '500.00');
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);

        $page = $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk();
        $page->assertSee('Consultation fee')->assertSee('₹500.00')->assertSee($w['doctor']->full_name)->assertSee($w['clinic']->name)->assertSee(route('receptionist.billing.invoices.fee', $inv), false);
        $this->assertSame(0, $inv->invoiceItems()->count(), 'opening the invoice must not add the charge');

        // the doctor raises the fee; the next time the receptionist opens the draft the suggestion is the new amount
        $this->setFee($w['doctor'], '800.00');
        $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->assertSee('₹800.00')->assertDontSee('(₹500.00)', false);
        $this->assertSame(0, $inv->invoiceItems()->count());
    }

    public function test_adding_the_consultation_fee_uses_the_updated_fee_through_the_screen(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '500.00');
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);
        $this->setFee($w['doctor'], '800.00');

        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.invoices.fee', $inv), ['expected_version' => $inv->refresh()->version])->assertSessionHasNoErrors();

        $item = InvoiceItem::query()->where('invoice_id', $inv->id)->firstOrFail();
        $this->assertSame('800.00', (string) $item->unit_price);
        $this->assertSame('800.00', $inv->refresh()->total_amount);
    }

    public function test_duplicate_consultation_fee_protection_still_works_and_the_page_says_so(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '800.00');
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);
        app(InvoiceService::class)->addConsultationFee($inv, $w['rec']->user);
        $this->setFee($w['doctor'], '900.00');   // even after a later fee change a second consultation line is refused

        try {
            app(InvoiceService::class)->addConsultationFee($inv->refresh(), $w['rec']->user);
            $this->fail('a second consultation fee was added');
        } catch (BillingException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, InvoiceItem::where('invoice_id', $inv->id)->count());
        $this->assertSame('800.00', $inv->refresh()->total_amount);
        $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->assertSee('already on this invoice')->assertDontSee('Add consultation fee');
    }

    public function test_a_fee_change_never_touches_existing_items_issued_invoices_or_payments(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '500.00');
        $draft = B::draft($w, []);
        app(InvoiceService::class)->addConsultationFee($draft, $w['rec']->user);

        $second = Fixtures::appointment($w['patient'], $w['doctor'], $w['clinic'], '2030-01-16', '10:00:00', 'COMPLETED');
        $w2 = $w + [];
        $w2['appt'] = $second;
        $issued = B::issued($w2, [['Consultation', '1', '500.00']]);
        $payment = B::pay($issued, $w['rec']->user, '200.00');
        $snapshot = fn () => [
            DB::table('invoices')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('invoice_items')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('payments')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
        $before = $snapshot();

        $this->asDoctor($w['doctor'], $w['clinic'])->put(route('doctor.fee.update'), ['consultation_fee' => '800'])->assertSessionHasNoErrors();

        $this->assertSame('800.00', Doctor::find($w['doctor']->id)->consultation_fee);
        $this->assertSame($before, $snapshot(), 'invoices, invoice items and payments are byte-for-byte unchanged');
        $this->assertSame('500.00', $draft->refresh()->total_amount);
        $this->assertSame('500.00', $issued->refresh()->total_amount);
        $this->assertSame('200.00', (string) $payment->refresh()->amount);

        // a NEW consultation charge (another visit) uses the new fee
        $third = Fixtures::appointment($w['patient'], $w['doctor'], $w['clinic'], '2030-01-17', '10:00:00', 'COMPLETED');
        [$newInv] = app(InvoiceService::class)->createDraft($third, $w['rec']->user);
        app(InvoiceService::class)->addConsultationFee($newInv, $w['rec']->user);
        $this->assertSame('800.00', $newInv->refresh()->total_amount);
        $this->assertSame('500.00', $draft->refresh()->total_amount, 'the older invoice keeps its original amount');
    }

    public function test_an_issued_invoice_shows_no_add_fee_form(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '800.00');
        $issued = B::issued($w);

        $this->asReceptionist($w['rec'])->get(route('invoices.show', $issued))->assertOk()->assertDontSee(route('receptionist.billing.invoices.fee', $issued), false);
    }

    public function test_the_fee_is_taken_only_for_the_appointments_own_doctor_and_clinic(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '800.00');
        $otherDoctor = Fixtures::doctor($w['clinic'], ['consultation_fee' => '111.00']);
        $otherClinic = Fixtures::clinic();
        $svc = app(DoctorFeeService::class);

        $this->assertSame('800.00', $svc->feeAtClinic($w['doctor']->id, $w['clinic']->id));
        $this->assertSame('111.00', $svc->feeAtClinic($otherDoctor->id, $w['clinic']->id));
        $this->assertNull($svc->feeAtClinic($w['doctor']->id, $otherClinic->id), 'a clinic the doctor does not work at has no fee for them');

        // the invoice for this appointment suggests this doctor's fee, not the colleague's
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);
        app(InvoiceService::class)->addConsultationFee($inv, $w['rec']->user);
        $this->assertSame('800.00', $inv->refresh()->total_amount);

        // an appointment recorded at a clinic the doctor is not linked to gets NO suggestion (and cannot be charged with it)
        $stray = Fixtures::appointment($w['patient'], $w['doctor'], $otherClinic, '2030-01-18', '10:00:00', 'COMPLETED');
        $this->assertNull(app(InvoiceService::class)->suggestedConsultationFee($stray));
    }

    public function test_when_no_fee_is_set_billing_says_fee_not_available_and_adds_nothing(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '0.00');
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);

        $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->assertSee('Fee not available')->assertSee('btn-sm" type="submit" disabled', false);
        $this->asReceptionist($w['rec'])->post(route('receptionist.billing.invoices.fee', $inv), ['expected_version' => $inv->refresh()->version])->assertSessionHas('error');
        $this->assertSame(0, $inv->invoiceItems()->count());
        $this->assertSame('0.00', $inv->refresh()->total_amount);
    }

    public function test_a_receptionist_of_another_clinic_still_cannot_use_the_fee_action(): void
    {
        $w = B::world();
        $this->setFee($w['doctor'], '800.00');
        [$inv] = app(InvoiceService::class)->createDraft($w['appt'], $w['rec']->user);
        $stranger = Fixtures::receptionist(Fixtures::clinic());

        $this->asReceptionist($stranger)->post(route('receptionist.billing.invoices.fee', $inv), ['expected_version' => $inv->version])->assertForbidden();
        $this->asReceptionist($stranger)->get(route('invoices.show', $inv))->assertForbidden();
        $this->assertSame(0, $inv->invoiceItems()->count());
    }

    // ------------------------------------------------------------------ patient screens

    private function bookableAt(string $fee = '800.00'): array
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $this->setFee($doctor, $fee);
        $clinic->forceFill(['status' => 'active', 'approval_status' => 'APPROVED'])->save();

        return [$clinic, $doctor, $patient];
    }

    public function test_patient_sees_the_fee_for_the_doctor_and_clinic_on_every_screen_where_a_doctor_is_shown(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('800.00');

        // clinic detail (names the clinic, the doctor, the amount in INR with two decimals and the invoice disclaimer)
        $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertOk()
            ->assertSee($doctor->full_name)->assertSee('Consultation fee at '.$clinic->name)->assertSee('₹800.00')->assertSee(DoctorFeeService::DISCLAIMER);
        // directory cards + dashboard listing
        $this->asPatient($patient)->get(route('clinics.index'))->assertOk()->assertSee('₹800.00')->assertSee($doctor->full_name);
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertOk()->assertSee('₹800.00')->assertSee($doctor->full_name)->assertSee($clinic->name);
        // booking form look-up that fills the doctor drop-down and the fee panel
        $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinic->id]))->assertOk()
            ->assertJsonPath('0.id', $doctor->id)->assertJsonPath('0.fee', '800.00')->assertJsonPath('0.fee_label', '₹800.00');
        $this->asPatient($patient)->get(route('patient.appointments.create', ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id]))->assertOk()
            ->assertSee('data-fee-summary', false)->assertSee(DoctorFeeService::DISCLAIMER);
        // visitors (not logged in) also see it on the public clinic page
        $this->freshRequest(true);
        $this->get(route('clinics.show', $clinic->id))->assertOk()->assertSee('₹800.00');
    }

    public function test_the_new_fee_appears_for_patients_right_after_the_doctor_saves_it(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('500.00');
        $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertSee('₹500.00');

        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => '800'])->assertSessionHasNoErrors();

        $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertSee('₹800.00')->assertDontSee('₹500.00');
        $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinic->id]))->assertJsonPath('0.fee_label', '₹800.00');
    }

    public function test_patient_sees_fee_not_available_instead_of_zero(): void
    {
        foreach (['0.00', null] as $none) {
            [$clinic, $doctor, $patient] = $this->bookableAt('800.00');
            $this->setFee($doctor, $none);

            $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertOk()->assertSee('Fee not available')->assertDontSee('₹0.00')->assertDontSee('₹0');
            $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinic->id]))->assertJsonPath('0.fee', null)->assertJsonPath('0.fee_label', 'Fee not available');
            $this->asPatient($patient)->get(route('patient.dashboard'))->assertSee('Fee not available')->assertDontSee('₹0.00');
        }
    }

    public function test_each_clinic_page_shows_its_own_doctors_fee_and_never_another_clinics_or_doctors(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('800.00');
        $colleague = Fixtures::doctor($clinic, ['full_name' => 'Colleague Doc', 'consultation_fee' => '350.00']);
        Fixtures::window($colleague, $clinic, 0, '09:00:00', '12:00:00');
        // same city, second clinic with a different doctor and fee
        $clinic2 = Fixtures::clinic(['state_id' => $clinic->state_id, 'city_id' => $clinic->city_id, 'area_id' => $clinic->area_id, 'status' => 'active', 'approval_status' => 'APPROVED']);
        $other = Fixtures::doctor($clinic2, ['full_name' => 'Second Clinic Doc', 'consultation_fee' => '999.00']);
        Fixtures::window($other, $clinic2, 0, '09:00:00', '12:00:00');

        $page = $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertOk();
        $page->assertSee('₹800.00')->assertSee('₹350.00')->assertDontSee('₹999.00')->assertDontSee('Second Clinic Doc');
        $this->asPatient($patient)->get(route('clinics.show', $clinic2->id))->assertOk()->assertSee('₹999.00')->assertDontSee('₹800.00')->assertDontSee('₹350.00');
        $rows = collect($this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinic->id]))->json())->pluck('fee', 'full_name')->all();
        $this->assertEqualsCanonicalizing([$doctor->full_name => '800.00', 'Colleague Doc' => '350.00'], $rows);
    }

    public function test_patient_and_billing_use_the_same_authoritative_value(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('1234.50');
        $svc = app(DoctorFeeService::class);
        $this->assertSame('1234.50', $svc->feeAtClinic($doctor->id, $clinic->id));
        $this->assertSame('₹1,234.50', DoctorFeeService::label($svc->feeAtClinic($doctor->id, $clinic->id)));

        $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertSee('₹1,234.50');
        $appt = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-16', '10:00:00', 'COMPLETED');
        $this->assertSame('1234.50', app(InvoiceService::class)->suggestedConsultationFee($appt));
    }

    public function test_the_appointment_detail_shows_the_fee_and_disclaimer(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('800.00');
        $appt = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');

        $this->asPatient($patient)->get(route('appointments.show', $appt))->assertOk()
            ->assertSee('₹800.00')->assertSee($doctor->full_name)->assertSee($clinic->name)->assertSee(DoctorFeeService::DISCLAIMER);
    }

    public function test_fee_display_text_is_escaped(): void
    {
        [$clinic, $doctor, $patient] = $this->bookableAt('800.00');
        $doctor->forceFill(['full_name' => '<script>alert(1)</script>'])->save();

        $this->asPatient($patient)->get(route('clinics.show', $clinic->id))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_money_helpers_never_use_floats_for_the_stored_value(): void
    {
        $this->assertSame('800.00', DoctorFeeService::usable('800'));
        $this->assertSame('0.10', DoctorFeeService::usable('0.1'));
        $this->assertSame('19.99', DoctorFeeService::usable('19.99'));
        $this->assertNull(DoctorFeeService::usable('0'));
        $this->assertNull(DoctorFeeService::usable('0.00'));
        $this->assertNull(DoctorFeeService::usable(null));
        $this->assertNull(DoctorFeeService::usable('garbage'));
        $this->assertSame('Fee not available', DoctorFeeService::label(null));
        $this->assertSame('₹800.00', DoctorFeeService::label('800'));
    }

    // ------------------------------------------------------------------ the acceptance workflow, end to end

    public function test_the_full_acceptance_workflow_register_update_fee_book_bill(): void
    {
        // City A and City B each with a clinic; the doctor works in City A and charges 500
        $sA = \App\Models\State::create(['name' => 'State A']);
        $cA = \App\Models\City::create(['state_id' => $sA->id, 'name' => 'City A']);
        $aA = \App\Models\Area::create(['city_id' => $cA->id, 'name' => 'Area A']);
        $sB = \App\Models\State::create(['name' => 'State B']);
        $cB = \App\Models\City::create(['state_id' => $sB->id, 'name' => 'City B']);
        $aB = \App\Models\Area::create(['city_id' => $cB->id, 'name' => 'Area B']);
        $clinicA = Fixtures::clinic(['name' => 'City A Hospital', 'state_id' => $sA->id, 'city_id' => $cA->id, 'area_id' => $aA->id, 'status' => 'active', 'approval_status' => 'APPROVED']);
        $clinicB = Fixtures::clinic(['name' => 'City B Clinic', 'state_id' => $sB->id, 'city_id' => $cB->id, 'area_id' => $aB->id, 'status' => 'active', 'approval_status' => 'APPROVED']);
        $doctor = Fixtures::doctor($clinicA, ['full_name' => 'Workflow Doctor', 'consultation_fee' => '500.00']);
        Fixtures::window($doctor, $clinicA, 0, '09:00:00', '12:00:00');
        $rec = Fixtures::receptionist($clinicA);

        // 1-2. a patient registers in City A and sees only City A
        $this->post(route('register.store'), ['full_name' => 'Flow Patient', 'email' => 'flow.patient@example.test', 'mobile' => '9000000088', 'password' => 'Str0ng#Passw0rd', 'password_confirmation' => 'Str0ng#Passw0rd', 'state_id' => $sA->id, 'city_id' => $cA->id])->assertRedirect(route('dashboard'));
        $this->post(route('patient.terms.accept'), ['accept_terms' => 1]);   // a brand-new patient must accept the Terms & Privacy Notice first
        $patient = Patient::where('city_id', $cA->id)->firstOrFail();
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertSee('City A Hospital')->assertDontSee('City B Clinic');

        // an older, already issued and part-paid bill for this patient at 500
        $oldAppt = Fixtures::appointment($patient, $doctor, $clinicA, '2030-01-07', '10:00:00', 'COMPLETED');
        $oldInv = B::issued(['appt' => $oldAppt, 'rec' => $rec], [['Consultation', '1', '500.00']]);
        $oldPayment = B::pay($oldInv, $rec->user, '500.00');

        // 3-4. the doctor changes the fee from 500 to 800
        $this->asDoctor($doctor, $clinicA)->get(route('doctor.dashboard'))->assertSee('₹500.00');
        $this->asDoctor($doctor, $clinicA)->put(route('doctor.fee.update'), ['consultation_fee' => '800'])->assertSessionHasNoErrors();

        // 5. the patient sees 800 at that clinic for that doctor
        $this->asPatient($patient)->get(route('clinics.show', $clinicA->id))->assertSee('Workflow Doctor')->assertSee('Consultation fee at City A Hospital')->assertSee('₹800.00');

        // 6. books the appointment (request -> receptionist approves)
        $this->asPatient($patient)->post(route('patient.appointments.request'), ['clinic_id' => $clinicA->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'consultation_mode' => 'IN_PERSON'])->assertSessionHas('status');
        $request = \App\Models\AppointmentRequest::firstOrFail();
        $appt = app(BookingService::class)->approveRequest($request, $rec->user, $rec->id);
        $this->assertSame($clinicA->id, $appt->clinic_id);
        $appt->forceFill(['status' => 'COMPLETED'])->save();   // the visit took place

        // 7-9. the receptionist of that clinic opens billing and sees / adds 800
        $this->asReceptionist($rec)->post(route('receptionist.billing.invoices.store'), ['appointment_id' => $appt->id])->assertRedirect();
        $invoice = Invoice::where('appointment_id', $appt->id)->firstOrFail();
        $this->asReceptionist($rec)->get(route('invoices.show', $invoice))->assertOk()->assertSee('₹800.00');
        $this->assertSame(0, $invoice->invoiceItems()->count());
        $this->asReceptionist($rec)->post(route('receptionist.billing.invoices.fee', $invoice), ['expected_version' => $invoice->refresh()->version])->assertSessionHasNoErrors();
        $this->assertSame('800.00', $invoice->refresh()->total_amount);

        // 10. the older invoice and its payment keep their original amounts
        $this->assertSame('500.00', $oldInv->refresh()->total_amount);
        $this->assertSame('500.00', (string) $oldPayment->refresh()->amount);
        $this->assertSame('500.00', (string) InvoiceItem::where('invoice_id', $oldInv->id)->value('unit_price'));
    }
}
