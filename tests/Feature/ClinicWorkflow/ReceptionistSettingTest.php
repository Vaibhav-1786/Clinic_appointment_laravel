<?php

namespace Tests\Feature\ClinicWorkflow;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\Clinic;
use App\Models\Invoice;
use App\Models\Receptionist;
use App\Models\SosAlert;
use App\Services\Appointments\BookingService;
use App\Services\Clinics\ClinicWorkflow;
use App\Services\Doctor\ReceptionistProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Clinic-level "Does your clinic require a receptionist?" (YES = existing workflow, NO = doctor-managed). */
class ReceptionistSettingTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2030-01-14 08:00', 'Asia/Kolkata'));
    }

    private function noClinic(): array
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $clinic->forceFill(['requires_receptionist' => false])->save();
        app(ClinicWorkflow::class)->forget();

        return [$clinic, $doctor, $patient];
    }

    private function setNo(Clinic $c): void
    {
        $c->forceFill(['requires_receptionist' => false])->save();
        app(ClinicWorkflow::class)->forget();
    }

    // 1 + 2 ---------------------------------------------------------------------------------------------------------

    public function test_role_selection_page_is_gone_and_four_direct_logins_work(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/auth/login-hub.blade.php'));
        $this->get('/login')->assertRedirect(route('login.show', 'patient'));
        foreach (['patient', 'doctor', 'receptionist', 'admin'] as $role) {
            $html = $this->get(route('login.show', $role))->assertOk()->getContent();
            $this->assertStringNotContainsString('cc-hub', $html);
            $this->assertStringContainsString('/login/'.$role.'"', $html);   // its own form only
            $this->assertStringNotContainsString('cc-auth-roles', $html);
        }
        $this->get('/')->assertOk()->assertDontSee('cc-login-menu', false);
        $patient = Fixtures::patient();
        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => 'Password#12345'])->assertRedirect(route('dashboard'));
    }

    // 3 + 5 (default / storage) ------------------------------------------------------------------------------------------

    public function test_existing_clinics_default_to_yes_and_the_setting_persists(): void
    {
        $clinic = Fixtures::clinic();
        $this->assertTrue((bool) Clinic::find($clinic->id)->requires_receptionist);
        $this->assertTrue(app(ClinicWorkflow::class)->requiresReceptionist($clinic->id));
        $this->assertTrue(app(ClinicWorkflow::class)->requiresReceptionist(null));
    }

    public function test_doctor_changes_the_clinic_setting_validated_audited_and_ignoring_any_posted_clinic_id(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $doctor2 = Fixtures::doctor($clinic);
        $other = Fixtures::clinic();

        $this->asDoctor($doctor, $clinic)->get(route('doctor.settings.show'))->assertOk()->assertSee('Does your clinic require a receptionist?')->assertSee('YES')->assertSee('NO');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.settings.receptionist'), ['requires_receptionist' => 'maybe'])->assertSessionHasErrors('requires_receptionist');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.settings.receptionist'), ['requires_receptionist' => 'no', 'clinic_id' => $other->id])->assertRedirect(route('doctor.settings.show'));

        $this->assertFalse((bool) Clinic::find($clinic->id)->requires_receptionist);
        $this->assertTrue((bool) Clinic::find($other->id)->requires_receptionist, 'a posted clinic id must be ignored');
        $this->assertDatabaseHas('audit_logs', ['action' => 'CLINIC_RECEPTIONIST_SETTING_CHANGED', 'user_id' => $doctor->user_id]);
        // clinic-level: the other doctor of the same clinic sees the same answer
        $this->asDoctor($doctor2, $clinic)->get(route('doctor.settings.show'))->assertOk()->assertSee('checked', false);
        $this->assertTrue(app(ClinicWorkflow::class)->isDoctorManaged($clinic->id));
    }

    public function test_only_an_active_doctor_of_that_clinic_may_change_it(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $outsider = Fixtures::doctor(Fixtures::clinic());
        $rec = Fixtures::receptionist($clinic);
        $payload = ['requires_receptionist' => 'no'];
        $this->assertNotContains($this->asPatient($patient)->put(route('doctor.settings.receptionist'), $payload)->getStatusCode(), [200]);
        $this->assertNotContains($this->asReceptionist($rec)->put(route('doctor.settings.receptionist'), $payload)->getStatusCode(), [200]);
        // a doctor who is not a member of the session clinic cannot touch it
        $this->assertNotContains($this->asDoctor($outsider, $clinic)->put(route('doctor.settings.receptionist'), $payload)->getStatusCode(), [200]);
        $this->assertTrue((bool) Clinic::find($clinic->id)->requires_receptionist);
    }

    // 4 + 10 (YES unchanged) -------------------------------------------------------------------------------------------------

    public function test_yes_keeps_the_existing_receptionist_workflow(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => $clinic->clinic_code ?? 'x', 'password' => 'Password#12345']);

        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))->assertOk();
        $this->asReceptionist($rec)->get(route('receptionist.billing.dashboard'))->assertOk();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.receptionists.index'))->assertOk();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertSee(route('doctor.receptionists.index'), false)->assertDontSee(route('doctor.desk.billing.dashboard'), false);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), ['full_name' => 'New Desk Person', 'email' => 'newdesk@example.test', 'mobile' => '9876543210'])->assertSessionHasNoErrors();
        $this->assertSame(2, Receptionist::where('clinic_id', $clinic->id)->count());
        // desk pages are NOT open to doctors of a receptionist clinic
        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.billing.dashboard'))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.sos.index'))->assertForbidden();
    }

    // 4 NO: receptionist login disabled -----------------------------------------------------------------------------------------

    public function test_no_disables_receptionist_login_for_that_clinic_only(): void
    {
        [$clinic] = $this->noClinic();
        $clinic->forceFill(['clinic_code' => 'CLN-NOREC1'])->save();
        $rec = Fixtures::receptionist($clinic);
        $other = Fixtures::clinic(['clinic_code' => 'CLN-YESREC1']);
        $recOther = Fixtures::receptionist($other);

        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => 'CLN-NOREC1', 'password' => 'Password#12345'])
            ->assertSessionHasErrors('staff_id');
        $this->assertStringContainsString('does not currently use receptionist', session('errors')->first('staff_id'));
        $this->assertGuest();
        // wrong password still gives the generic message (no clinic information leaks to someone without the password)
        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => 'CLN-NOREC1', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('staff_id');
        $this->assertStringNotContainsString('receptionist services', session('errors')->first('staff_id'));
        // another clinic that still uses receptionists is unaffected: the Receptionist role is NOT globally disabled
        $this->post(route('login.receptionist'), ['staff_id' => $recOther->receptionist_code, 'clinic_id' => 'CLN-YESREC1', 'password' => 'Password#12345'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($recOther->user);
    }

    public function test_an_open_receptionist_session_is_ended_when_the_clinic_switches_to_no_and_records_survive(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $appt = Fixtures::appointment($patient, $doctor, $clinic);
        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))->assertOk();
        $this->setNo($clinic);
        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'does not currently use receptionist'));
        $this->assertDatabaseHas('receptionists', ['id' => $rec->id, 'is_active' => 1]);
        $this->assertDatabaseHas('appointments', ['id' => $appt->id]);
    }

    // C: remove assign receptionist ------------------------------------------------------------------------------------------

    public function test_no_blocks_receptionist_creation_and_assignment_in_the_backend(): void
    {
        [$clinic, $doctor] = $this->noClinic();
        $rec = Fixtures::receptionist($clinic);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.receptionists.index'))->assertRedirect(route('doctor.settings.show'));
        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), ['full_name' => 'Sneaky', 'email' => 'sneaky@example.test', 'mobile' => '9876543210'])->assertForbidden();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.assign', $rec))->assertForbidden();
        $this->assertSame(1, Receptionist::where('clinic_id', $clinic->id)->count());
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertDontSee(route('doctor.receptionists.index'), false)->assertSee(route('doctor.desk.billing.dashboard'), false);

        $this->expectException(ValidationException::class);   // the service itself refuses too, not only the route
        app(ReceptionistProvisioningService::class)->create($doctor->user, $doctor->id, $clinic->id, ['full_name' => 'Direct', 'email' => 'direct@example.test', 'mobile' => '9876543210']);
    }

    // B + 5: doctor operational features -----------------------------------------------------------------------------------------

    public function test_no_enables_the_front_desk_pages_for_the_doctor(): void
    {
        [$clinic, $doctor] = $this->noClinic();
        $routes = ['requests.index', 'appointments.index', 'queue', 'opd.walk-in', 'waitlist.index', 'book.create', 'holidays.index', 'billing.dashboard', 'billing.invoices.index', 'billing.payments.index', 'sos.index', 'reminders.index'];
        foreach ($routes as $r) {
            $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.'.$r))->assertOk();
        }
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk();
    }

    // 6: billing ------------------------------------------------------------------------------------------------------------

    public function test_doctor_runs_billing_from_the_desk_and_cannot_touch_other_clinics_or_doctors(): void
    {
        [$clinic, $doctor, $patient] = $this->noClinic();
        $mate = Fixtures::doctor($clinic);
        $appt = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        $mateAppt = Fixtures::appointment(Fixtures::patient(), $mate, $clinic, '2030-01-15', '11:00:00', 'COMPLETED');

        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.billing.invoices.store'), ['appointment_id' => $appt->id])->assertRedirect();
        $inv = Invoice::firstOrFail();
        $this->assertSame($appt->id, (int) $inv->appointment_id);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.billing.items.store', $inv), ['item_type' => 'service', 'description' => 'Consultation', 'quantity' => '1', 'unit_price' => '500.00'])->assertSessionHasNoErrors();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.billing.issue', $inv), ['expected_version' => $inv->refresh()->version ?? null])->assertSessionHasNoErrors();
        $this->asDoctor($doctor, $clinic)->get(route('invoices.show', $inv))->assertOk();
        $this->assertNotSame('DRAFT', $inv->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $doctor->user_id]);

        // a colleague's appointment (same clinic, other doctor) and another clinic's appointment are refused
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.billing.invoices.store'), ['appointment_id' => $mateAppt->id])->assertForbidden();
        $foreign = Fixtures::appointment(Fixtures::patient(), Fixtures::doctor($c2 = Fixtures::clinic()), $c2, '2030-01-15', '12:00:00', 'COMPLETED');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.billing.invoices.store'), ['appointment_id' => $foreign->id])->assertForbidden();
        $this->assertSame(1, Invoice::count());
    }

    // 7 + 8: SOS ------------------------------------------------------------------------------------------------------------------

    public function test_doctor_handles_sos_for_their_clinic_only(): void
    {
        [$clinic, $doctor, $patient] = $this->noClinic();
        Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        $this->asPatient($patient)->post(route('patient.sos.store'), ['confirm' => '1', 'note' => 'Dizzy'])->assertRedirect(route('patient.sos.index'));
        $a = SosAlert::firstOrFail();
        $this->assertSame($clinic->id, (int) $a->clinic_id);
        $this->assertDatabaseHas('notifications', ['user_id' => $doctor->user_id, 'type' => 'sos_created']);   // no receptionist: the doctor is alerted

        $outsiderClinic = Fixtures::clinic();
        $this->setNo($outsiderClinic);
        $outsider = Fixtures::doctor($outsiderClinic);
        $this->asDoctor($outsider, $outsiderClinic)->post(route('doctor.desk.sos.acknowledge', $a))->assertForbidden();
        $this->assertSame('SENT', $a->refresh()->status);

        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.sos.index'))->assertOk()->assertSee($patient->full_name);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.sos.acknowledge', $a), ['note' => 'Calling'])->assertRedirect();
        $this->assertSame('ACKNOWLEDGED', $a->refresh()->status);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.sos.resolve', $a))->assertRedirect();
        $this->assertSame('RESOLVED', $a->refresh()->status);
    }

    public function test_a_doctor_of_a_receptionist_clinic_cannot_handle_sos(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::receptionist($clinic);
        Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        $this->asPatient($patient)->post(route('patient.sos.store'), ['confirm' => '1']);
        $a = SosAlert::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.sos.acknowledge', $a))->assertForbidden();
    }

    // 11: patient <-> doctor appointment workflow ----------------------------------------------------------------------------------------

    public function test_patient_request_is_approved_by_the_doctor_and_appears_in_the_queue_flow(): void
    {
        [$clinic, $doctor, $patient] = $this->noClinic();
        $req = app(BookingService::class)->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '10:30']);

        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.requests.index'))->assertOk()->assertSee($patient->full_name);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.requests.approve', $req))->assertSessionHasNoErrors();
        $this->assertSame('APPROVED', $req->refresh()->status);
        $this->assertNull($req->receptionist_id, 'no receptionist row is involved');
        $appt = Appointment::firstOrFail();
        $this->assertSame('CONFIRMED', $appt->status);
        $this->asPatient($patient)->get(route('patient.appointments.index'))->assertOk()->assertSee($appt->booking_code);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.appointments.index'))->assertOk();

        // another clinic's request cannot be decided by this doctor
        [$c2, $d2, $p2] = Fixtures::bookable();
        $foreign = app(BookingService::class)->createRequest($p2, $p2->user, ['doctor_id' => $d2->id, 'clinic_id' => $c2->id, 'requested_date' => self::MON, 'requested_time' => '10:30']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.requests.approve', $foreign))->assertForbidden();
        $this->assertSame('PENDING', $foreign->refresh()->status);
    }

    // 12: YES -> NO -> YES --------------------------------------------------------------------------------------------------------

    public function test_switching_yes_no_yes_keeps_every_record_and_restores_receptionist_access(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $clinic->forceFill(['clinic_code' => 'CLN-SWITCH1'])->save();
        $rec = Fixtures::receptionist($clinic);
        $appt = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        $this->asReceptionist($rec)->post(route('receptionist.billing.invoices.store'), ['appointment_id' => $appt->id])->assertRedirect();
        $counts = fn () => [Receptionist::count(), Appointment::count(), Invoice::count(), \DB::table('receptionist_doctor_access')->count()];
        $before = $counts();

        $this->asDoctor($doctor, $clinic)->put(route('doctor.settings.receptionist'), ['requires_receptionist' => 'no'])->assertSessionHas('status');
        $this->assertSame($before, $counts());
        $this->guestPost(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => 'CLN-SWITCH1', 'password' => 'Password#12345'])->assertSessionHasErrors('staff_id');
        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.billing.invoices.index'))->assertOk()->assertSee($appt->refresh()->booking_code ?? '', false);

        $this->asDoctor($doctor, $clinic)->put(route('doctor.settings.receptionist'), ['requires_receptionist' => 'yes'])->assertSessionHas('status');
        $this->assertSame($before, $counts());
        $this->guestPost(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => 'CLN-SWITCH1', 'password' => 'Password#12345'])->assertRedirect(route('dashboard'));
        $this->asReceptionist($rec)->get(route('receptionist.billing.invoices.index'))->assertOk();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.billing.dashboard'))->assertForbidden();
    }

    // navigation ------------------------------------------------------------------------------------------------------------------------

    public function test_no_navigation_or_view_links_a_missing_route_and_sidebar_switches_with_the_setting(): void
    {
        [$clinic, $doctor] = $this->noClinic();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertSee('Front desk')->assertSee(route('doctor.settings.show'), false);
        $this->setNoBack($clinic);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertDontSee('Front desk')->assertSee(route('doctor.receptionists.index'), false);
    }

    private function guestPost(string $url, array $data)
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->freshRequest(true);

        return $this->post($url, $data);
    }

    private function setNoBack(Clinic $c): void
    {
        $c->forceFill(['requires_receptionist' => true])->save();
        app(ClinicWorkflow::class)->forget();
    }
}
