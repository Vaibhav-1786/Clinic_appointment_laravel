<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\ClinicDoctor;
use App\Models\Notification;
use App\Models\ReceptionistDepartmentAccess;
use App\Models\ReceptionistDoctorAccess;
use App\Services\Appointments\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class AppointmentScreensTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    private function svc(): BookingService
    {
        return app(BookingService::class);
    }

    private function bookedAppointment($patient, $doctor, $clinic, string $time = '10:00'): Appointment
    {
        $rec = Fixtures::receptionist($clinic);
        Fixtures::livesWhereClinicIs($patient, $clinic);   // patients may only request clinics of their own city
        $req = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => $time]);

        return $this->svc()->approveRequest($req, $rec->user, $rec->id);
    }

    // ------------------------------------------------------------------ patient: pages, booking, listing

    public function test_patient_pages_render(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->bookedAppointment($patient, $doctor, $clinic);

        foreach ([route('patient.appointments.index'), route('patient.appointments.index', ['tab' => 'requests']), route('patient.appointments.create'), route('patient.waitlist.index'), route('appointments.show', $a), route('appointments.slip', $a)] as $url) {
            $this->asPatient($patient)->get($url)->assertOk();
        }
        $this->asPatient($patient)->get(route('patient.appointments.index'))->assertSee($a->booking_code)->assertSee('Cancel')->assertSee('Reschedule');
    }

    public function test_empty_states_are_shown(): void
    {
        $patient = Fixtures::patient();
        $this->asPatient($patient)->get(route('patient.appointments.index'))->assertSee('No appointments found');
        $this->asPatient($patient)->get(route('patient.appointments.index', ['tab' => 'requests']))->assertSee('No requests yet');
        $this->asPatient($patient)->get(route('patient.waitlist.index'))->assertSee('not on any waitlist');
    }

    public function test_booking_form_creates_a_pending_request_and_shows_it(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();

        $this->asPatient($patient)->post(route('patient.appointments.request'), [
            'clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:30', 'reason' => 'Cough', 'consultation_mode' => 'IN_PERSON',
        ])->assertRedirect(route('patient.appointments.index', ['tab' => 'requests']))->assertSessionHas('status');

        $r = AppointmentRequest::firstOrFail();
        $this->assertSame(['PENDING', $patient->id, '10:30:00'], [$r->status, $r->patient_id, $r->requested_time]);
        $this->asPatient($patient)->get(route('patient.appointments.index', ['tab' => 'requests']))->assertSee('Pending')->assertSee($doctor->full_name);
    }

    public function test_booking_form_validation_and_business_errors_are_shown_to_the_user(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $url = route('patient.appointments.request');

        $this->asPatient($patient)->post($url, [])->assertSessionHasErrors(['clinic_id', 'doctor_id', 'requested_date', 'requested_time']);
        $this->asPatient($patient)->post($url, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => '14/01/2030', 'requested_time' => '10:00'])->assertSessionHasErrors('requested_date');
        $this->asPatient($patient)->post($url, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '25:00'])->assertSessionHasErrors('requested_time');
        $this->asPatient($patient)->post($url, ['clinic_id' => 999999, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00'])->assertSessionHasErrors('clinic_id');
        $this->asPatient($patient)->post($url, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'consultation_mode' => 'TELEPATHY'])->assertSessionHasErrors('consultation_mode');

        $this->asPatient($patient)->post($url, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => '2030-01-07', 'requested_time' => '10:00'])
            ->assertSessionHasErrors(['requested_time' => 'Cannot request an appointment in the past']);
        $this->asPatient($patient)->post($url, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => '2030-01-15', 'requested_time' => '10:00'])
            ->assertSessionHasErrors('requested_time');

        $this->assertSame(0, AppointmentRequest::count());
    }

    public function test_mass_assignment_attempts_cannot_set_status_or_ownership_on_a_request(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $other = Fixtures::patient();

        $this->asPatient($patient)->post(route('patient.appointments.request'), [
            'clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00',
            'status' => 'APPROVED', 'patient_id' => $other->id, 'receptionist_id' => 1, 'decision_note' => 'hack',
        ])->assertSessionHas('status');

        $r = AppointmentRequest::firstOrFail();
        $this->assertSame(['PENDING', $patient->id, null], [$r->status, $r->patient_id, $r->receptionist_id]);
        $this->assertSame(0, Appointment::count());
    }

    public function test_patient_cancels_and_reschedules_through_the_ui_endpoints(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->bookedAppointment($patient, $doctor, $clinic, '09:00');

        $this->asPatient($patient)->post(route('patient.appointments.reschedule', $a), ['new_date' => self::MON, 'new_time' => '11:00', 'note' => 'work'])->assertSessionHas('status');
        $this->assertSame('11:00:00', $a->refresh()->appointment_time);

        $this->asPatient($patient)->post(route('patient.appointments.reschedule', $a), ['new_date' => self::MON, 'new_time' => 'xx'])->assertSessionHasErrors('new_time');
        $this->asPatient($patient)->post(route('patient.appointments.reschedule', $a), ['new_date' => self::MON, 'new_time' => '08:00'])->assertSessionHas('error');
        $this->assertSame('11:00:00', $a->refresh()->appointment_time);

        $this->asPatient($patient)->post(route('patient.appointments.cancel', $a), ['reason' => 'No longer needed'])->assertSessionHas('status');
        $this->assertSame(['CANCELLED', 'No longer needed'], [$a->refresh()->status, $a->cancellation_reason]);
        $this->asPatient($patient)->post(route('patient.appointments.cancel', $a))->assertSessionHas('error');        // already cancelled
    }

    public function test_patient_can_cancel_an_open_request_but_not_someone_elses(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $other = Fixtures::patient();
        $r = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '10:00']);

        $this->asPatient($other)->post(route('patient.requests.cancel', $r))->assertForbidden();
        $this->assertSame('PENDING', $r->refresh()->status);
        $this->asPatient($patient)->post(route('patient.requests.cancel', $r))->assertSessionHas('status');
        $this->assertSame('CANCELLED', $r->refresh()->status);
    }

    public function test_patient_waitlist_join_claim_and_leave(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $join = ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '10:15'];

        $this->asPatient($patient)->post(route('patient.waitlist.store'), [...$join, 'preferred_time_start' => '11:00'])->assertSessionHas('error');
        $this->asPatient($patient)->post(route('patient.waitlist.store'), [])->assertSessionHasErrors(['clinic_id', 'preferred_date']);
        $this->asPatient($patient)->post(route('patient.waitlist.store'), $join)->assertSessionHas('status');
        $e = AppointmentWaitlistEntry::firstOrFail();
        $this->asPatient($patient)->get(route('patient.waitlist.index'))->assertSee('Waiting')->assertSee($doctor->full_name);

        $this->asPatient($patient)->post(route('patient.waitlist.claim', $e))->assertSessionHas('error');   // nothing to claim yet
        $e->forceFill(['status' => 'NOTIFIED'])->save();
        $this->asPatient($patient)->post(route('patient.waitlist.claim', $e))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('BOOKED', $e->refresh()->status);
        $this->assertSame(1, Appointment::count());
    }

    public function test_waitlist_entries_are_private_to_their_owner(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $other = Fixtures::patient();
        $e = app(\App\Services\Appointments\WaitlistService::class)->join($patient, $patient->user, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '11:00']);
        $e->forceFill(['status' => 'NOTIFIED'])->save();

        $this->asPatient($other)->post(route('patient.waitlist.claim', $e))->assertForbidden();
        $this->asPatient($other)->post(route('patient.waitlist.cancel', $e))->assertForbidden();
        $this->asPatient($other)->get(route('patient.waitlist.index'))->assertDontSee($doctor->full_name);
        $this->assertSame('NOTIFIED', $e->refresh()->status);
    }

    // ------------------------------------------------------------------ patient: filters + pagination

    public function test_patient_filters_search_and_pagination(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $doctor->forceFill(['full_name' => 'Zeta Specialist'])->save();
        $rec = Fixtures::receptionist($clinic);
        foreach (['09:00', '09:15', '09:30', '09:45', '10:00', '10:15', '10:30', '10:45', '11:00', '11:15', '11:30', '11:45'] as $t) {
            $this->svc()->approveRequest($this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => $t]), $rec->user, $rec->id);
        }
        $first = Appointment::where('appointment_time', '09:00:00')->first();
        $first->forceFill(['status' => 'CANCELLED'])->save();

        $page1 = $this->asPatient($patient)->get(route('patient.appointments.index'))->assertOk();
        $this->assertSame(10, $page1->viewData('appointments')->count());
        $this->assertSame(12, $page1->viewData('appointments')->total());
        $this->assertSame(2, $this->asPatient($patient)->get(route('patient.appointments.index', ['appointments_page' => 2]))->viewData('appointments')->count());

        $this->assertSame(1, $this->asPatient($patient)->get(route('patient.appointments.index', ['status' => 'CANCELLED']))->viewData('appointments')->total());
        $this->assertSame(12, $this->asPatient($patient)->get(route('patient.appointments.index', ['q' => 'zeta']))->viewData('appointments')->total());
        $this->assertSame(0, $this->asPatient($patient)->get(route('patient.appointments.index', ['q' => 'nobody']))->viewData('appointments')->total());
        $this->assertSame(0, $this->asPatient($patient)->get(route('patient.appointments.index', ['from' => '2030-02-01']))->viewData('appointments')->total());
        $asc = $this->asPatient($patient)->get(route('patient.appointments.index', ['sort' => 'date_asc']))->viewData('appointments');
        $this->assertSame('09:00:00', $asc->first()->appointment_time);
        $this->asPatient($patient)->get(route('patient.appointments.index', ['status' => 'DROP TABLE']))->assertSessionHasErrors('status');
        $this->asPatient($patient)->get(route('patient.appointments.index', ['sort' => 'id; DROP']))->assertSessionHasErrors('sort');
        $this->asPatient($patient)->get(route('patient.appointments.index', ['from' => '2030-02-01', 'to' => '2030-01-01']))->assertSessionHasErrors('to');
    }

    // ------------------------------------------------------------------ cross-patient / cross-clinic access

    public function test_patients_cannot_see_or_change_each_others_appointments(): void
    {
        [$clinic, $doctor, $alice] = Fixtures::bookable();
        $bob = Fixtures::patient();
        $a = $this->bookedAppointment($alice, $doctor, $clinic);

        foreach ([['get', route('appointments.show', $a)], ['get', route('appointments.slip', $a)]] as [$m, $url]) {
            $this->asPatient($bob)->{$m}($url)->assertForbidden()->assertDontSee($a->booking_code);
        }
        $this->asPatient($bob)->post(route('patient.appointments.cancel', $a))->assertForbidden();
        $this->asPatient($bob)->post(route('patient.appointments.reschedule', $a), ['new_date' => self::MON, 'new_time' => '11:00'])->assertForbidden();
        $this->asPatient($bob)->get(route('patient.appointments.index'))->assertDontSee($a->booking_code);
        $this->assertSame(['CONFIRMED', '10:00:00'], [$a->refresh()->status, $a->appointment_time]);
    }

    public function test_roles_cannot_use_each_others_endpoints(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->bookedAppointment($patient, $doctor, $clinic);

        $this->asPatient($patient)->get(route('receptionist.requests.index'))->assertForbidden();
        $this->asPatient($patient)->get(route('doctor.schedule.show'))->assertForbidden();
        $this->asPatient($patient)->post(route('receptionist.appointments.status', $a), ['status' => 'COMPLETED'])->assertForbidden();
        $this->asPatient($patient)->post(route('doctor.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertForbidden();
        $this->asReceptionist($rec)->get(route('patient.appointments.index'))->assertForbidden();
        $this->asReceptionist($rec)->post(route('patient.appointments.cancel', $a))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->get(route('receptionist.requests.index'))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->post(route('receptionist.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->get(route('appointments.show', $a))->assertForbidden();
        $this->freshRequest(true);
        $this->get(route('appointments.show', $a))->assertRedirectContains('/login');
        $this->assertSame('CONFIRMED', $a->refresh()->status);
    }

    public function test_receptionist_cannot_touch_another_clinics_requests_or_appointments(): void
    {
        [$clinicA, $doctorA, $patient] = Fixtures::bookable();
        [$clinicB] = Fixtures::bookable();
        $recB = Fixtures::receptionist($clinicB);
        $a = $this->bookedAppointment($patient, $doctorA, $clinicA);
        $req = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctorA->id, 'clinic_id' => $clinicA->id, 'requested_date' => self::MON, 'requested_time' => '11:00']);

        $this->asReceptionist($recB)->get(route('appointments.show', $a))->assertForbidden();
        $this->asReceptionist($recB)->get(route('appointments.slip', $a))->assertForbidden();
        $this->asReceptionist($recB)->post(route('receptionist.requests.approve', $req))->assertForbidden();
        $this->asReceptionist($recB)->post(route('receptionist.requests.reject', $req))->assertForbidden();
        $this->asReceptionist($recB)->post(route('receptionist.appointments.cancel', $a))->assertForbidden();
        $this->asReceptionist($recB)->post(route('receptionist.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertForbidden();
        $this->asReceptionist($recB)->post(route('receptionist.appointments.reschedule', $a), ['new_date' => self::MON, 'new_time' => '11:30'])->assertForbidden();
        $list = $this->asReceptionist($recB)->get(route('receptionist.appointments.index', ['from' => '2030-01-01', 'to' => '2030-12-31']));
        $this->assertSame(0, $list->viewData('appointments')->total());
        $this->assertSame(0, $this->asReceptionist($recB)->get(route('receptionist.requests.index', ['status' => 'PENDING']))->viewData('requests')->total());
        $this->assertSame(['CONFIRMED', 'PENDING'], [$a->refresh()->status, $req->refresh()->status]);
    }

    public function test_doctors_see_only_their_own_appointments_at_their_clinic(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $colleague = Fixtures::doctor($clinic);
        Fixtures::duration($colleague, 15);
        Fixtures::window($colleague, $clinic, 0, '09:00:00', '12:00:00');
        $mine = $this->bookedAppointment($patient, $doctor, $clinic, '10:00');
        $theirs = $this->bookedAppointment(Fixtures::patient(), $colleague, $clinic, '10:00');

        $list = $this->asDoctor($doctor, $clinic)->get(route('doctor.appointments.index', ['from' => '2030-01-01']))->assertOk();
        $this->assertSame([$mine->id], $list->viewData('appointments')->pluck('id')->all());
        $this->asDoctor($doctor, $clinic)->get(route('appointments.show', $theirs))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.appointments.status', $theirs), ['status' => 'CHECKED_IN'])->assertForbidden();
        $this->assertSame('CONFIRMED', $theirs->refresh()->status);

        // same doctor, session pointing at another clinic -> nothing visible
        $other = Fixtures::clinic();
        ClinicDoctor::create(['clinic_id' => $other->id, 'doctor_id' => $doctor->id]);
        $this->assertSame(0, $this->asDoctor($doctor, $other)->get(route('doctor.appointments.index', ['from' => '2030-01-01']))->viewData('appointments')->total());
        $this->asDoctor($doctor, $other)->get(route('appointments.show', $mine))->assertForbidden();
    }

    public function test_receptionist_access_scope_specific_department_and_all(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $doctor->forceFill(['department' => 'Cardiology'])->save();
        $other = Fixtures::doctor($clinic);
        Fixtures::duration($other, 15);
        Fixtures::window($other, $clinic, 0, '09:00:00', '12:00:00');
        $other->forceFill(['department' => 'Dermatology'])->save();
        $a1 = $this->bookedAppointment($patient, $doctor, $clinic, '10:00');
        $a2 = $this->bookedAppointment(Fixtures::patient(), $other, $clinic, '10:00');

        $rec = Fixtures::receptionist($clinic, ['access_type' => 'ALL']);
        $this->asReceptionist($rec)->get(route('appointments.show', $a2))->assertOk();

        $rec->forceFill(['access_type' => 'SPECIFIC'])->save();
        $this->asReceptionist($rec)->get(route('appointments.show', $a1))->assertForbidden();            // SPECIFIC with no doctors listed fails closed
        ReceptionistDoctorAccess::create(['receptionist_id' => $rec->id, 'doctor_id' => $doctor->id]);
        $this->asReceptionist($rec)->get(route('appointments.show', $a1))->assertOk();
        $this->asReceptionist($rec)->get(route('appointments.show', $a2))->assertForbidden();

        $rec->forceFill(['access_type' => 'DEPARTMENT'])->save();
        $this->asReceptionist($rec)->get(route('appointments.show', $a1))->assertForbidden();            // no department assigned -> closed
        ReceptionistDepartmentAccess::create(['receptionist_id' => $rec->id, 'department' => 'Dermatology']);
        $this->asReceptionist($rec)->get(route('appointments.show', $a2))->assertOk();
        $this->asReceptionist($rec)->get(route('appointments.show', $a1))->assertForbidden();
        $this->assertSame([$a2->id], $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['from' => '2030-01-01']))->viewData('appointments')->pluck('id')->all());
    }

    // ------------------------------------------------------------------ receptionist workflow

    public function test_receptionist_approves_a_request_through_the_ui_and_the_patient_is_told(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $req = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '10:00']);

        $this->asReceptionist($rec)->get(route('receptionist.requests.index'))->assertOk()->assertSee($patient->full_name)->assertSee('Approve');
        $this->asReceptionist($rec)->post(route('receptionist.requests.approve', $req))->assertSessionHas('status');

        $a = Appointment::firstOrFail();
        $this->assertSame('CONFIRMED', $a->status);
        $this->assertSame('APPROVED', $req->refresh()->status);
        $this->assertSame($rec->id, $req->receptionist_id);
        $this->assertNotNull(Notification::where('user_id', $patient->user_id)->where('type', 'appointment_approved')->first());
        $this->asReceptionist($rec)->post(route('receptionist.requests.approve', $req))->assertSessionHas('error');        // not approvable twice
    }

    public function test_approving_a_slot_that_was_taken_shows_a_clear_error_and_keeps_the_request(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $req = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '10:00']);
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:00:00');

        $this->asReceptionist($rec)->post(route('receptionist.requests.approve', $req))->assertSessionHas('error', 'That time slot is no longer available. Please pick another time.');
        $this->assertSame('PENDING', $req->refresh()->status);
    }

    public function test_receptionist_rejects_reschedules_and_cancels_requests(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $mk = fn (string $t) => $this->svc()->createRequest(Fixtures::patient(), Fixtures::patient()->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => $t]);
        $r1 = $this->svc()->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '09:00']);

        $this->asReceptionist($rec)->post(route('receptionist.requests.reject', $r1), ['reason' => str_repeat('x', 300)])->assertSessionHasErrors('reason');
        $this->asReceptionist($rec)->post(route('receptionist.requests.reschedule', $r1), ['new_date' => self::MON, 'new_time' => '09:07'])->assertSessionHas('error');
        $this->asReceptionist($rec)->post(route('receptionist.requests.reschedule', $r1), ['new_date' => self::MON, 'new_time' => '09:30'])->assertSessionHas('status');
        $this->assertSame(['RESCHEDULED', '09:30:00'], [$r1->refresh()->status, $r1->requested_time]);
        $this->asReceptionist($rec)->post(route('receptionist.requests.reject', $r1), ['reason' => 'x'])->assertSessionHas('error');   // rescheduled requests can't be rejected (original rule)
        $this->asReceptionist($rec)->post(route('receptionist.requests.cancel', $r1), ['reason' => 'patient called'])->assertSessionHas('status');
        $this->assertSame('CANCELLED', $r1->refresh()->status);
    }

    public function test_receptionist_checks_a_patient_in_and_the_queue_reflects_it(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->bookedAppointment($patient, $doctor, $clinic, '10:00');

        $q = $this->asReceptionist($rec)->get(route('receptionist.queue'))->assertOk();
        $this->assertCount(1, $q->viewData('upcoming'));
        $this->assertCount(0, $q->viewData('waiting'));

        $this->asReceptionist($rec)->post(route('receptionist.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertSessionHas('status');
        $q = $this->asReceptionist($rec)->get(route('receptionist.queue'));
        $this->assertCount(1, $q->viewData('waiting'));
        $this->asReceptionist($rec)->get(route('receptionist.queue'))->assertSee($patient->full_name);

        $this->asReceptionist($rec)->post(route('receptionist.appointments.status', $a), ['status' => 'COMPLETED'])->assertSessionHas('error');   // CHECKED_IN -> COMPLETED is invalid
        $this->asReceptionist($rec)->post(route('receptionist.appointments.status', $a), ['status' => 'NOPE'])->assertSessionHasErrors('status');
    }

    public function test_receptionist_lists_default_to_today_and_search_by_patient_and_booking_id(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->bookedAppointment($patient, $doctor, $clinic, '10:00');

        $this->assertSame(1, $this->asReceptionist($rec)->get(route('receptionist.appointments.index'))->viewData('appointments')->total());
        $this->assertSame(1, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['q' => $patient->patient_code]))->viewData('appointments')->total());
        $this->assertSame(1, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['q' => $a->booking_code]))->viewData('appointments')->total());
        $this->assertSame(0, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['q' => 'nobody']))->viewData('appointments')->total());
        $this->assertSame(0, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['doctor_id' => $doctor->id + 999]))->viewData('appointments')->total());
        $this->assertSame(0, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['from' => '2030-02-01', 'to' => '2030-02-28']))->viewData('appointments')->total());
        // LIKE wildcards in the search box are escaped
        $this->assertSame(0, $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['q' => '%']))->viewData('appointments')->total());
    }

    public function test_receptionist_waitlist_view_and_manual_notify(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $e = app(\App\Services\Appointments\WaitlistService::class)->join($patient, $patient->user, ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '11:00']);

        $this->asReceptionist($rec)->get(route('receptionist.waitlist.index'))->assertOk()->assertSee($patient->full_name);
        $this->asReceptionist($rec)->post(route('receptionist.waitlist.notify', $e))->assertSessionHas('status');
        $this->assertSame('NOTIFIED', $e->refresh()->status);
        $this->assertSame(1, Notification::where('user_id', $patient->user_id)->where('type', 'waitlist_availability')->count());
        $this->asReceptionist($rec)->post(route('receptionist.waitlist.notify', $e))->assertSessionHas('error');

        [$clinicB] = Fixtures::bookable();
        $this->asReceptionist(Fixtures::receptionist($clinicB))->post(route('receptionist.waitlist.notify', $e))->assertForbidden();
    }

    // ------------------------------------------------------------------ doctor actions

    public function test_doctor_moves_an_appointment_through_the_consultation_workflow(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->bookedAppointment($patient, $doctor, $clinic);

        foreach (['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'] as $next) {
            $this->asDoctor($doctor, $clinic)->post(route('doctor.appointments.status', $a), ['status' => $next])->assertSessionHas('status');
        }
        $this->assertSame('COMPLETED', $a->refresh()->status);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertSessionHas('error');
    }

    // ------------------------------------------------------------------ detail + slip + JSON look-ups

    public function test_detail_page_shows_history_and_slip_contains_the_booking_id_and_escapes_output(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $patient->forceFill(['full_name' => '<b>Eve</b>&"'])->save();
        $a = $this->bookedAppointment($patient, $doctor, $clinic);
        $this->svc()->reschedule($a, self::MON, '11:00', $patient->user, 'Late shift');

        $this->asPatient($patient)->get(route('appointments.show', $a))->assertOk()->assertSee('History')->assertSee('Booked')->assertSee('Rescheduled')->assertSee('Late shift');
        $slip = $this->asPatient($patient)->get(route('appointments.slip', $a))->assertOk()->assertSee($a->booking_code)->assertSee('@media print', false);
        $html = $slip->getContent();
        $this->assertStringNotContainsString('<b>Eve</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Eve&lt;/b&gt;', $html);
    }

    public function test_slot_endpoint_returns_slots_and_enforces_clinic_scope(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        [$clinicB, $doctorB] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $q = ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'date' => self::MON];

        $this->asPatient($patient)->getJson(route('appointments.slots', $q))->assertOk()->assertJsonPath('duration_minutes', 15)->assertJsonCount(12, 'slots');
        $this->asReceptionist($rec)->getJson(route('appointments.slots', $q))->assertOk();
        $this->asReceptionist($rec)->getJson(route('appointments.slots', ['doctor_id' => $doctorB->id, 'clinic_id' => $clinicB->id, 'date' => self::MON]))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->getJson(route('appointments.slots', ['doctor_id' => $doctorB->id, 'clinic_id' => $clinic->id, 'date' => self::MON]))->assertForbidden();
        $this->asPatient($patient)->getJson(route('appointments.slots', ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'date' => 'bad']))->assertStatus(422);
        $this->freshRequest(true);
        $this->getJson(route('appointments.slots', $q))->assertStatus(401);
    }

    public function test_doctor_and_clinic_lookups(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $hidden = Fixtures::doctor($clinic, ['verification_status' => 'PENDING']);
        $inactive = Fixtures::doctor($clinic, ['is_active' => 0]);

        $ids = collect($this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinic->id]))->assertOk()->json())->pluck('id')->all();
        $this->assertContains($doctor->id, $ids);
        $this->assertNotContains($hidden->id, $ids, 'unverified doctors are not bookable');
        $this->assertNotContains($inactive->id, $ids);

        $clinics = $this->asPatient($patient)->getJson(route('appointments.clinics', ['q' => 'Test Clinic']))->assertOk()->json();
        $this->assertNotEmpty($clinics);
        $this->assertArrayNotHasKey('clinic_code', $clinics[0], 'clinic_code is a staff login credential and must not be exposed');

        [$otherClinic] = Fixtures::bookable();
        $this->asReceptionist(Fixtures::receptionist($clinic))->getJson(route('appointments.doctors', ['clinic_id' => $otherClinic->id]))->assertForbidden();
    }

    public function test_pages_render_for_every_role_and_navigation_links_exist(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        foreach (['receptionist.requests.index', 'receptionist.appointments.index', 'receptionist.queue', 'receptionist.waitlist.index', 'receptionist.holidays.index'] as $r) {
            $this->asReceptionist($rec)->get(route($r))->assertOk();
        }
        foreach (['doctor.appointments.index', 'doctor.schedule.show'] as $r) {
            $this->asDoctor($doctor, $clinic)->get(route($r))->assertOk();
        }
        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))->assertSee(route('receptionist.requests.index'), false);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertSee(route('doctor.schedule.show'), false);
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertSee(route('patient.appointments.create'), false)->assertSee('Waitlist');
    }

    public function test_an_unknown_or_missing_access_type_fails_closed(): void
    {
        [$clinic] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $scope = app(\App\Services\Appointments\ReceptionistScope::class);

        foreach (['ALL' => null, 'SPECIFIC' => [], 'DEPARTMENT' => [], 'SOMETHING_ELSE' => [], '' => [], null => []] as $type => $expected) {
            $rec->access_type = $type === '' ? '' : ($type ?: null);
            $this->assertSame($expected, $scope->allowedDoctorIds($rec), 'access_type='.var_export($type, true));
        }
    }
}
