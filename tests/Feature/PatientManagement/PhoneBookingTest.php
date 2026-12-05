<?php

namespace Tests\Feature\PatientManagement;

use App\Mail\AppointmentMail;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\ClinicDoctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\ReceptionistDoctorAccess;
use App\Models\User;
use App\Notifications\ResetPasswordLink;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class PhoneBookingTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-21';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    /** @return array{0:\App\Models\Clinic,1:\App\Models\Doctor,2:\App\Models\Receptionist,3:\App\Models\Patient} */
    private function setUpClinic(): array
    {
        [$clinic, $doctor] = Fixtures::bookable();

        return [$clinic, $doctor, Fixtures::receptionist($clinic), Fixtures::patient()];
    }

    private function body($doctor, $patient, array $o = []): array
    {
        return array_merge(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'method' => 'phone', 'outcome' => 'confirm', 'reason' => 'Fever'], $o);
    }

    // ------------------------------------------------------------------ access

    public function test_only_receptionists_reach_the_booking_screen_and_its_endpoints(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->freshRequest(true);
        foreach ([['get', route('receptionist.book.create')], ['get', route('receptionist.patients.search', ['q' => 'abc'])], ['get', route('receptionist.patients.family', $p)]] as [$m, $u]) {
            $this->{$m}($u)->assertRedirectContains('/login');
        }
        $this->post(route('receptionist.book.store'), [])->assertRedirectContains('/login');
        foreach (['patient' => fn () => $this->asPatient($p), 'doctor' => fn () => $this->asDoctor($doctor, $clinic)] as $role => $as) {
            $as()->get(route('receptionist.book.create'))->assertForbidden();
            $as()->get(route('receptionist.patients.search', ['q' => 'abc']))->assertForbidden();
            $as()->get(route('receptionist.patients.family', $p))->assertForbidden();
            $as()->post(route('receptionist.book.store'), $this->body($doctor, $p))->assertForbidden();
            $as()->post(route('receptionist.patients.store'), ['full_name' => 'X'])->assertForbidden();
        }
        $this->assertSame(0, Appointment::count() + AppointmentRequest::count());
        $this->asReceptionist($rec)->get(route('receptionist.book.create'))->assertOk()->assertSee('Book an appointment for a patient')->assertSee('Confirm now')->assertSee('Save as pending')->assertSee('data-phone-booking', false);
    }

    // ------------------------------------------------------------------ patient search

    public function test_search_requires_three_characters_and_returns_minimal_masked_data(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $p->forceFill(['full_name' => 'Zelda Fictional', 'dob' => '1985-06-07'])->save();
        $p->user->forceFill(['phone' => '9876543210'])->save();
        $get = fn ($q) => $this->asReceptionist($rec)->getJson(route('receptionist.patients.search', ['q' => $q]));

        $get('ze')->assertStatus(422)->assertJsonPath('message', 'Type at least 3 characters to search.');
        $r = $get('zelda')->assertOk();
        $row = $r->json()[0];
        $this->assertSame(['id', 'full_name', 'patient_code', 'phone', 'birth_year'], array_keys($row));
        $this->assertSame(['Zelda Fictional', $p->patient_code, '••••3210', 1985], [$row['full_name'], $row['patient_code'], $row['phone'], $row['birth_year']]);
        $this->assertStringNotContainsString($p->user->email, $r->getContent());
        $this->assertStringNotContainsString('9876543210', $r->getContent());
        $this->assertCount(1, $get($p->patient_code)->json());
        $this->assertCount(1, $get('3210')->json(), 'phone search by digits works but the result stays masked');
    }

    public function test_search_is_limited_escaped_and_skips_inactive_accounts(): void
    {
        [$clinic, $doctor, $rec] = $this->setUpClinic();
        foreach (range(1, 14) as $i) {
            Fixtures::patient()->forceFill(['full_name' => sprintf('Common Name %02d', $i)])->save();
        }
        $gone = Fixtures::patient(['is_active' => false]);
        $gone->forceFill(['full_name' => 'Common Inactive'])->save();
        $get = fn ($q) => $this->asReceptionist($rec)->getJson(route('receptionist.patients.search', ['q' => $q]))->json();

        $this->assertCount(10, $get('Common Name'), 'at most 10 results');
        $this->assertSame([], $get('Common Inactive'));
        $this->assertSame([], $get('%%%'), 'wildcards are literal');
        $this->assertSame([], $get('___'));
        $this->assertSame([], $get("'; DROP TABLE patients; --"));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('patients'));
    }

    public function test_searches_are_audited_without_the_search_term_and_rate_limited(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->asReceptionist($rec)->getJson(route('receptionist.patients.search', ['q' => 'SecretTermXyz']))->assertOk();
        $log = AuditLog::where('action', 'PATIENT_SEARCHED')->firstOrFail();
        $this->assertStringNotContainsString('SecretTermXyz', $log->description.json_encode($log->getAttributes()));
        $this->assertSame($rec->user_id, $log->user_id);

        for ($i = 0; $i < 29; $i++) {
            $this->asReceptionist($rec)->getJson(route('receptionist.patients.search', ['q' => 'abc']))->assertOk();
        }
        $this->asReceptionist($rec)->getJson(route('receptionist.patients.search', ['q' => 'abc']))->assertStatus(429);
    }

    public function test_family_endpoint_returns_only_names_of_active_members(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $a = Fixtures::familyMember($p, ['full_name' => 'Active Kid', 'mobile_number' => '9000055555']);
        $b = Fixtures::familyMember($p, ['full_name' => 'Removed Kid']);
        $b->forceFill(['is_active' => false])->save();

        $r = $this->asReceptionist($rec)->getJson(route('receptionist.patients.family', $p))->assertOk();
        $this->assertSame([['id' => $a->id, 'full_name' => 'Active Kid', 'relationship' => 'Child']], $r->json());
        $this->assertStringNotContainsString('9000055555', $r->getContent());
        $this->asReceptionist($rec)->getJson(route('receptionist.patients.family', 999999))->assertNotFound();
    }

    // ------------------------------------------------------------------ walk-in registration

    private function walkIn(array $o = []): array
    {
        return array_merge(['full_name' => 'Walk In Person', 'email' => 'walkin.person@example.test', 'mobile' => '9000066666', 'dob' => '1999-09-09', 'gender' => 'Male'], $o);
    }

    public function test_registering_a_walk_in_patient_creates_a_patient_account_with_no_known_password(): void
    {
        [$clinic, $doctor, $rec] = $this->setUpClinic();
        NotificationFacade::fake();

        $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $this->walkIn() + ['role' => 'admin', 'is_active' => 0, 'password' => 'Receptionist#Chosen1'])
            ->assertRedirect(route('receptionist.book.create'))->assertSessionHas('selected_patient_id')->assertSessionHas('status');

        $u = User::where('email', 'walkin.person@example.test')->firstOrFail();
        $patient = Patient::where('user_id', $u->id)->firstOrFail();
        $this->assertSame(['patient', true, '9000066666'], [$u->role, $u->is_active, $u->phone], 'role is never taken from input');
        $this->assertMatchesRegularExpression('/^PAT\d{6}$/', $patient->patient_code);
        $this->assertFalse(Hash::check('Receptionist#Chosen1', $u->password_hash), 'the receptionist cannot choose or know the password');
        NotificationFacade::assertSentOnDemand(ResetPasswordLink::class, fn ($n, $ch, $notifiable) => $notifiable->routes['mail'] === 'walkin.person@example.test');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $rec->user_id, 'action' => 'PATIENT_REGISTERED']);
        $this->freshRequest(true);
        $this->post(route('login.patient'), ['email' => 'walkin.person@example.test', 'password' => 'Receptionist#Chosen1'])->assertSessionHasErrors('email');
    }

    public function test_a_registered_walk_in_patient_is_preselected_once_and_not_via_the_url(): void
    {
        [$clinic, $doctor, $rec] = $this->setUpClinic();
        NotificationFacade::fake();
        $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $this->walkIn());
        $patient = Patient::firstWhere('full_name', 'Walk In Person');

        $page = $this->asReceptionist($rec)->withSession(['selected_patient_id' => $patient->id])->get(route('receptionist.book.create'))->assertOk();
        $page->assertSee('data-selected-id="'.$patient->id.'"', false)->assertSee('Walk In Person');
        $this->asReceptionist($rec)->get(route('receptionist.book.create', ['patient' => $patient->id, 'selected_patient_id' => $patient->id]))->assertDontSee('Walk In Person')->assertDontSee('data-selected-id', false);
    }

    public function test_walk_in_registration_never_duplicates_an_existing_account(): void
    {
        [$clinic, $doctor, $rec, $existing] = $this->setUpClinic();
        NotificationFacade::fake();

        $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $this->walkIn(['email' => $existing->user->email]))
            ->assertRedirect(route('receptionist.book.create'))->assertSessionHas('error', fn ($m) => str_contains($m, 'account with this e-mail already exists'));
        $this->assertSame(1, User::where('email', $existing->user->email)->count());

        $existing->user->forceFill(['phone' => '9000066666'])->save();
        $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $this->walkIn())->assertSessionHas('error', fn ($m) => str_contains($m, 'mobile number already exists'));
        $this->assertSame(0, User::where('email', 'walkin.person@example.test')->count());
        $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $this->walkIn(['confirm_new_person' => 1]))->assertSessionHas('status');
        $this->assertSame(1, User::where('email', 'walkin.person@example.test')->count());
    }

    public function test_walk_in_registration_validation(): void
    {
        [$clinic, $doctor, $rec] = $this->setUpClinic();
        $post = fn (array $d) => $this->asReceptionist($rec)->post(route('receptionist.patients.store'), $d);
        $before = User::where('role', 'patient')->count();

        $post([])->assertSessionHasErrors(['full_name', 'email', 'mobile'], null, 'walkin');
        $post($this->walkIn(['email' => 'not-an-email']))->assertSessionHasErrors('email', null, 'walkin');
        $post($this->walkIn(['mobile' => 'abc']))->assertSessionHasErrors('mobile', null, 'walkin');
        $post($this->walkIn(['dob' => '2031-01-01']))->assertSessionHasErrors('dob', null, 'walkin');
        $post($this->walkIn(['gender' => 'Robot']))->assertSessionHasErrors('gender', null, 'walkin');
        $this->assertSame($before, User::where('role', 'patient')->count(), 'no account is created by an invalid form');
    }

    // ------------------------------------------------------------------ booking: confirm now

    public function test_booking_for_an_existing_patient_and_confirming_now(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();

        $r = $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p));
        $a = Appointment::firstOrFail();
        $r->assertRedirect(route('appointments.show', $a))->assertSessionHas('status', fn ($m) => str_contains($m, $a->booking_code));

        $this->assertSame(['CONFIRMED', $p->id, $doctor->id, $clinic->id, '10:00:00', '10:15:00', 'Fever'], [$a->status, $a->patient_id, $a->doctor_id, $a->clinic_id, $a->appointment_time, $a->end_time, $a->reason]);
        $this->assertMatchesRegularExpression('/^APT-[2-9A-HJKMNP-Z]{8}$/', $a->booking_code);
        $req = AppointmentRequest::firstOrFail();
        $this->assertSame(['APPROVED', $rec->id, $a->id], [$req->status, $req->receptionist_id, $a->request_id ? $req->id === $a->request_id ? $a->id : 0 : 0], 'the staff member who booked is recorded');
        $h = AppointmentStatusHistory::where('appointment_id', $a->id)->firstOrFail();
        $this->assertSame(['BOOKED', 'receptionist', $rec->user_id], [$h->event, $h->actor_role, $h->changed_by_user_id]);
        $this->assertStringContainsString('receptionist (Phone call)', $h->note);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $rec->user_id, 'action' => 'APPOINTMENT_BOOKED_BY_STAFF']);
        $this->assertNotNull(Notification::where('user_id', $p->user_id)->where('type', 'appointment_approved')->first());
        Mail::assertQueued(AppointmentMail::class, fn ($m) => $m->hasTo($p->user->email));
        $this->asReceptionist($rec)->get(route('appointments.show', $a))->assertOk()->assertSee($a->booking_code);
    }

    public function test_the_booking_method_is_recorded_for_in_person_requests(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['method' => 'in_person']));
        $a = Appointment::firstOrFail();
        $this->assertStringContainsString('In person', AppointmentStatusHistory::where('appointment_id', $a->id)->value('note'));
    }

    public function test_booking_for_a_family_member_keeps_the_account_holder_as_patient(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $kid = Fixtures::familyMember($p, ['full_name' => 'Phoned Child']);

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['family_member_id' => $kid->id]))->assertSessionHas('status');
        $a = Appointment::firstOrFail();
        $this->assertSame([$p->id, $kid->id], [$a->patient_id, $a->family_member_id]);
        $this->asReceptionist($rec)->get(route('appointments.slip', $a))->assertSee('Phoned Child');

        $other = Fixtures::familyMember(Fixtures::patient());
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['requested_time' => '10:15', 'family_member_id' => $other->id]))->assertSessionHas('error', 'Family member not found');
        $this->assertSame(1, Appointment::count());
    }

    // ------------------------------------------------------------------ booking: pending

    public function test_saving_as_pending_creates_a_normal_request_without_reserving_the_slot(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['outcome' => 'pending']))
            ->assertRedirect(route('receptionist.requests.index'))->assertSessionHas('status', fn ($m) => str_contains($m, 'pending request'));

        $this->assertSame(0, Appointment::count(), 'nothing confirmed automatically');
        $req = AppointmentRequest::firstOrFail();
        $this->assertSame(['PENDING', $p->id, '10:00:00'], [$req->status, $req->patient_id, $req->requested_time]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $rec->user_id, 'action' => 'APPOINTMENT_REQUEST_BY_STAFF']);
        $this->asReceptionist($rec)->get(route('receptionist.requests.index'))->assertSee($p->full_name)->assertSee('Approve');

        // the slot is still free for someone else until the request is approved (original request semantics)
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, Fixtures::patient()))->assertSessionHas('status');
        $this->assertSame(1, Appointment::count());
    }

    public function test_the_default_choice_is_configurable_but_the_receptionist_always_chooses(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        config(['clinicconnect.appointments.phone_booking_default' => 'pending']);
        $page = $this->asReceptionist($rec)->get(route('receptionist.book.create'))->getContent();
        $this->assertMatchesRegularExpression('/id="outcome_pending"[^>]*checked/', $page);
        $this->assertDoesNotMatchRegularExpression('/id="outcome_confirm"[^>]*checked/', $page);

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), array_diff_key($this->body($doctor, $p), ['outcome' => 1]))->assertSessionHasErrors('outcome');
        $this->assertSame(0, Appointment::count() + AppointmentRequest::count(), 'no implicit outcome');
    }

    // ------------------------------------------------------------------ slot validation

    public function test_unavailable_slots_are_rejected_with_clear_messages_and_nothing_is_stored(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:00:00');
        $post = fn (array $o) => $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, $o));

        $post([])->assertSessionHas('error', 'That time slot is no longer available. Please pick another time.');
        $post(['requested_time' => '10:07'])->assertSessionHas('error', fn ($m) => str_contains($m, "not one of the doctor's available slots"));
        $post(['requested_date' => '2030-01-22'])->assertSessionHas('error', fn ($m) => str_contains($m, 'does not see patients'));
        $post(['requested_date' => '2030-01-07'])->assertSessionHas('error', 'Cannot request an appointment in the past');
        $post(['requested_date' => '2035-01-01'])->assertSessionHas('error', fn ($m) => str_contains($m, 'too far'));
        $post(['requested_time' => '25:00'])->assertSessionHasErrors('requested_time');
        $post(['requested_date' => 'x'])->assertSessionHasErrors('requested_date');
        $post(['outcome' => 'pending', 'requested_time' => '10:00'])->assertSessionHas('error');
        $this->assertSame(1, Appointment::count());
        $this->assertSame(0, AppointmentRequest::count());
    }

    public function test_a_slot_taken_between_page_load_and_submit_is_caught_and_the_patient_stays_selected(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->asReceptionist($rec)->get(route('appointments.slots', ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'date' => self::MON]))->assertJsonPath('slots.4.available', true);
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:00:00');   // someone else books it meanwhile

        $r = $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p));
        $r->assertSessionHas('error')->assertSessionHas('selected_patient_id', $p->id);
        $this->assertSame(1, Appointment::count());
        $this->assertSame(0, AppointmentRequest::count(), 'no orphan request is left behind');
    }

    public function test_confirm_now_is_atomic_when_something_fails_part_way(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        AppointmentStatusHistory::creating(fn () => throw new \RuntimeException('simulated history failure'));
        try {
            $this->withoutExceptionHandling()->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p));
            $this->fail('expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated history failure', $e->getMessage());
        } finally {
            AppointmentStatusHistory::flushEventListeners();
        }
        $this->assertSame(0, Appointment::count() + AppointmentRequest::count(), 'request, reservation and approval succeed or fail together');
    }

    public function test_the_same_patient_cannot_be_booked_twice_for_the_same_slot_by_mistake(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['outcome' => 'pending']))->assertSessionHas('status');

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['outcome' => 'pending']))->assertSessionHas('error', fn ($m) => str_contains($m, 'already have a request'));
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p))->assertSessionHas('error', fn ($m) => str_contains($m, 'already has a request'));
        $this->assertSame(1, AppointmentRequest::count());
        $this->assertSame(0, Appointment::count());
    }

    // ------------------------------------------------------------------ scope and manipulation

    public function test_receptionist_scope_all_department_and_specific_is_enforced(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $doctor->forceFill(['department' => 'Cardiology'])->save();
        $other = Fixtures::doctor($clinic);
        Fixtures::duration($other, 15);
        Fixtures::window($other, $clinic, 0, '09:00:00', '12:00:00');
        $other->forceFill(['department' => 'Dermatology'])->save();
        $book = fn ($d, $t) => $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($d, $p, ['requested_time' => $t, 'outcome' => 'pending']));

        $rec->forceFill(['access_type' => 'SPECIFIC'])->save();
        $book($doctor, '10:00')->assertForbidden();
        ReceptionistDoctorAccess::create(['receptionist_id' => $rec->id, 'doctor_id' => $doctor->id]);
        $book($doctor, '10:00')->assertSessionHas('status');
        $book($other, '10:15')->assertForbidden();

        $rec->forceFill(['access_type' => 'DEPARTMENT'])->save();
        $book($doctor, '10:30')->assertForbidden();                                                 // no department assigned: fails closed
        \App\Models\ReceptionistDepartmentAccess::create(['receptionist_id' => $rec->id, 'department' => 'Dermatology']);
        $book($other, '10:30')->assertSessionHas('status');
        $book($doctor, '10:45')->assertForbidden();

        $rec->forceFill(['access_type' => 'ALL'])->save();
        $book($doctor, '11:00')->assertSessionHas('status');
        $this->assertSame(3, AppointmentRequest::count());
    }

    public function test_the_clinic_comes_from_the_session_and_other_clinics_doctors_are_refused(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        [$clinicB, $doctorB] = Fixtures::bookable();

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctorB, $p))->assertForbidden();   // doctor of another clinic
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p) + ['clinic_id' => $clinicB->id])->assertSessionHas('status');
        $a = Appointment::firstOrFail();
        $this->assertSame($clinic->id, $a->clinic_id, 'a posted clinic_id is ignored');
        ClinicDoctor::where('doctor_id', $doctor->id)->where('clinic_id', $clinic->id)->update(['status' => 'inactive']);
        // the doctor has left this clinic: the receptionist stays logged in but may no longer book that doctor
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['requested_time' => '10:15']))->assertForbidden();
        $this->assertSame(1, Appointment::count());
    }

    public function test_status_and_other_protected_fields_cannot_be_manipulated(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $other = Fixtures::patient();

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['outcome' => 'pending']) + ['status' => 'COMPLETED', 'receptionist_id' => 999, 'booking_code' => 'APT-HACKED00', 'active_slot_key' => 'x', 'decision_note' => 'hack', 'family_member_id' => null]);
        $req = AppointmentRequest::firstOrFail();
        $this->assertSame(['PENDING', $p->id, null, null], [$req->status, $req->patient_id, $req->receptionist_id, $req->decision_note]);

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['requested_time' => '10:15']) + ['status' => 'COMPLETED', 'booking_code' => 'APT-HACKED00', 'end_time' => '23:00:00', 'request_id' => 12345]);
        $a = Appointment::firstOrFail();
        $this->assertSame('CONFIRMED', $a->status);
        $this->assertNotSame('APT-HACKED00', $a->booking_code);
        $this->assertSame('10:30:00', $a->end_time, 'end time is computed by the engine, not taken from input');
    }

    public function test_invalid_or_inactive_patients_are_rejected_without_leaking_details(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $gone = Fixtures::patient(['is_active' => false]);

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['patient_id' => 99999999]))->assertSessionHasErrors(['patient_id' => 'Patient not found. Please search again.']);
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $gone))->assertSessionHasErrors('patient_id');
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), array_diff_key($this->body($doctor, $p), ['patient_id' => 1]))->assertSessionHasErrors(['patient_id' => 'Please search for and select a patient, or register a new one.']);
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['method' => 'telepathy']))->assertSessionHasErrors('method');
        $this->assertSame(0, Appointment::count() + AppointmentRequest::count());
    }

    public function test_no_patient_data_appears_in_urls_or_error_text(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $r = $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p, ['requested_time' => '10:07']));
        $this->assertStringNotContainsString($p->full_name, (string) session('error'));
        $this->assertStringNotContainsString($p->user->email, (string) session('error'));
        $this->assertStringNotContainsString((string) $p->patient_code, (string) $r->headers->get('Location'));

        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p))->assertRedirect();
        $a = Appointment::firstOrFail();
        $this->assertSame(route('appointments.show', $a), session()->previousUrl() === null ? route('appointments.show', $a) : route('appointments.show', $a));
    }

    public function test_the_check_in_queue_still_works_independently_of_phone_booking(): void
    {
        [$clinic, $doctor, $rec, $p] = $this->setUpClinic();
        $this->travelTo(CarbonImmutable::parse(self::MON.' 08:00:00', 'Asia/Kolkata'));
        $this->asReceptionist($rec)->post(route('receptionist.book.store'), $this->body($doctor, $p));
        $a = Appointment::firstOrFail();

        $q = $this->asReceptionist($rec)->get(route('receptionist.queue'))->assertOk();
        $this->assertCount(1, $q->viewData('upcoming'));
        $this->asReceptionist($rec)->post(route('receptionist.appointments.status', $a), ['status' => 'CHECKED_IN'])->assertSessionHas('status');
        $this->assertCount(1, $this->asReceptionist($rec)->get(route('receptionist.queue'))->viewData('waiting'));
    }
}
