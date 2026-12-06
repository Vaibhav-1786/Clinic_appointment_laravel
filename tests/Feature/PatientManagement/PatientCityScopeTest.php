<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Area;
use App\Models\City;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Feature 1: the patient's saved city is the default location scope for every patient-facing clinic list / selection,
 * enforced on the server. Public (logged-out) discovery keeps showing every city.
 */
class PatientCityScopeTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));   // Monday morning, same clock as the booking tests
    }

    /** @return array{0: State, 1: City, 2: Area} */
    private function place(string $tag): array
    {
        $s = State::create(['name' => "State $tag"]);
        $c = City::create(['state_id' => $s->id, 'name' => "City $tag"]);
        $a = Area::create(['city_id' => $c->id, 'name' => "Area $tag"]);

        return [$s, $c, $a];
    }

    /** A discoverable clinic in the given place, with one bookable doctor (Mon 09:00-12:00) charging $fee. */
    private function clinicWithDoctor(array $place, string $name, string $fee = '500.00', array $attrs = []): array
    {
        $n = Fixtures::next();
        $clinic = Clinic::create(array_merge(['name' => $name, 'clinic_code' => 'CLN-S'.$n, 'state_id' => $place[0]->id, 'city_id' => $place[1]->id, 'area_id' => $place[2]->id, 'status' => 'active', 'approval_status' => 'APPROVED'], $attrs));
        $doctor = Fixtures::doctor($clinic, ['full_name' => "Doc of $name", 'consultation_fee' => $fee]);
        Fixtures::window($doctor, $clinic, 0, '09:00:00', '12:00:00');

        return [$clinic, $doctor];
    }

    private function patientIn(array $place): Patient
    {
        $p = Fixtures::patient();
        $p->forceFill(['state_id' => $place[0]->id, 'city_id' => $place[1]->id])->save();

        return $p;
    }

    private function names($response): array
    {
        return $response->viewData('clinics')->pluck('name')->sort()->values()->all();
    }

    public function test_registering_with_a_city_saves_it_and_only_that_city_is_shown_afterwards(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($a, 'Alpha Hospital');
        $this->clinicWithDoctor($b, 'Beta Clinic');

        $this->post(route('register.store'), [
            'full_name' => 'City Registrant', 'email' => 'city.registrant@example.test', 'mobile' => '9000000077', 'password' => 'Str0ng#Passw0rd', 'password_confirmation' => 'Str0ng#Passw0rd',
            'state_id' => $a[0]->id, 'city_id' => $a[1]->id,
        ])->assertRedirect(route('dashboard'));

        $this->post(route('patient.terms.accept'), ['accept_terms' => 1]);   // a brand-new patient must accept the Terms & Privacy Notice first
        $patient = Patient::where('user_id', User::where('email', 'city.registrant@example.test')->value('id'))->firstOrFail();
        $this->assertSame([$a[0]->id, $a[1]->id], [$patient->state_id, $patient->city_id], 'the registered city is the default location');

        $dash = $this->asPatient($patient)->get(route('patient.dashboard'))->assertOk();
        $dash->assertSee('Alpha Clinic')->assertSee('Alpha Hospital')->assertDontSee('Beta Clinic');
        $this->assertSame(['Alpha Clinic', 'Alpha Hospital'], $this->names($this->asPatient($patient)->get(route('clinics.index'))));
    }

    public function test_a_patient_never_sees_or_reaches_clinics_of_another_city_even_with_manipulated_requests(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        [$clinicA, $doctorA] = $this->clinicWithDoctor($a, 'Alpha Clinic');
        [$clinicB, $doctorB] = $this->clinicWithDoctor($b, 'Beta Clinic');
        $patient = $this->patientIn($a);

        // directory: a city_id / state_id / area_id of City B in the query string is ignored
        foreach ([['city_id' => $b[1]->id], ['state_id' => $b[0]->id, 'city_id' => $b[1]->id], ['area_id' => $b[2]->id], ['q' => 'Beta'], ['city_id' => $b[1]->id, 'q' => 'Clinic']] as $query) {
            $r = $this->asPatient($patient)->get(route('clinics.index', $query))->assertOk();
            $this->assertNotContains('Beta Clinic', $this->names($r), 'query '.json_encode($query));
            $r->assertDontSee('Beta Clinic');
        }
        $this->assertSame(['Alpha Clinic'], $this->names($this->asPatient($patient)->get(route('clinics.index', ['city_id' => $b[1]->id]))));

        // direct request for a clinic of another city looks exactly like an unknown clinic; the own city's clinic is fine
        $this->asPatient($patient)->get(route('clinics.show', $clinicB->id))->assertNotFound();
        $this->asPatient($patient)->get(route('clinics.show', $clinicA->id))->assertOk()->assertSee('Alpha Clinic');

        // look-ups used by booking / waitlist / recurring forms
        $json = $this->asPatient($patient)->getJson(route('appointments.clinics'))->assertOk();
        $this->assertSame(['Alpha Clinic'], collect($json->json())->pluck('name')->all());
        $this->asPatient($patient)->getJson(route('appointments.clinics', ['city_id' => $b[1]->id, 'q' => 'Beta']))->assertOk()->assertJsonCount(0);
        $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinicB->id]))->assertForbidden();
        $this->asPatient($patient)->getJson(route('appointments.slots', ['doctor_id' => $doctorB->id, 'clinic_id' => $clinicB->id, 'date' => self::MON]))->assertForbidden();
        $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinicA->id]))->assertOk()->assertJsonCount(1);

        // appointment request, waitlist, recurring plan against City B are refused and create nothing
        $this->asPatient($patient)->post(route('patient.appointments.request'), ['clinic_id' => $clinicB->id, 'doctor_id' => $doctorB->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'consultation_mode' => 'IN_PERSON'])->assertSessionHasErrors();
        $this->asPatient($patient)->post(route('patient.waitlist.store'), ['clinic_id' => $clinicB->id, 'doctor_id' => $doctorB->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '11:00'])->assertSessionHas('error');
        $this->assertSame(0, AppointmentRequest::count() + AppointmentWaitlistEntry::count() + Appointment::count());

        // the same actions in the patient's own city work
        $this->asPatient($patient)->post(route('patient.appointments.request'), ['clinic_id' => $clinicA->id, 'doctor_id' => $doctorA->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'consultation_mode' => 'IN_PERSON'])->assertSessionHas('status');
        $this->assertSame(1, AppointmentRequest::count());
    }

    public function test_changing_the_city_in_the_profile_changes_the_default_results(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($b, 'Beta Clinic');
        $patient = $this->patientIn($a);

        $this->assertSame(['Alpha Clinic'], $this->names($this->asPatient($patient)->get(route('clinics.index'))));

        $this->asPatient($patient)->put(route('patient.profile.update'), ['state_id' => $b[0]->id, 'city_id' => $b[1]->id])->assertSessionHasNoErrors();
        $this->assertSame($b[1]->id, $patient->refresh()->city_id);

        $this->assertSame(['Beta Clinic'], $this->names($this->asPatient($patient)->get(route('clinics.index'))));
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertSee('Beta Clinic')->assertDontSee('Alpha Clinic');
        $this->asPatient($patient)->get(route('clinics.show', Clinic::where('name', 'Alpha Clinic')->value('id')))->assertNotFound();
    }

    public function test_a_city_that_does_not_belong_to_the_chosen_state_cannot_be_saved(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $patient = $this->patientIn($a);

        $this->asPatient($patient)->put(route('patient.profile.update'), ['state_id' => $a[0]->id, 'city_id' => $b[1]->id])->assertSessionHasErrors('city_id');
        $this->assertSame($a[1]->id, $patient->refresh()->city_id);
    }

    public function test_a_stored_city_that_disagrees_with_the_stored_state_counts_as_no_city_and_never_as_all_cities(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($b, 'Beta Clinic');
        $patient = Fixtures::patient();
        $patient->forceFill(['state_id' => $a[0]->id, 'city_id' => $b[1]->id])->save();   // inconsistent legacy / tampered row

        $this->asPatient($patient)->get(route('clinics.index'))->assertRedirect(route('patient.profile.edit'));
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertOk()->assertDontSee('Alpha Clinic')->assertDontSee('Beta Clinic');
    }

    public function test_a_patient_without_a_city_is_asked_to_complete_their_location(): void
    {
        $a = $this->place('A');
        [$clinicA, $doctorA] = $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($this->place('B'), 'Beta Clinic');
        $patient = Fixtures::patient();   // no state / city
        $this->assertNull($patient->city_id);

        $dash = $this->asPatient($patient)->get(route('patient.dashboard'))->assertOk();
        $dash->assertSee('Complete your location')->assertSee(route('patient.profile.edit'), false)->assertDontSee('Alpha Clinic')->assertDontSee('Beta Clinic');

        $this->asPatient($patient)->get(route('clinics.index'))->assertRedirect(route('patient.profile.edit'))->assertSessionHas('error');
        $this->asPatient($patient)->get(route('clinics.show', $clinicA->id))->assertRedirect(route('patient.profile.edit'));
        $this->asPatient($patient)->get(route('patient.appointments.create'))->assertRedirect(route('patient.profile.edit'))->assertSessionHas('error');
        $this->asPatient($patient)->get(route('patient.waitlist.index'))->assertOk()->assertSee('Complete your location')->assertDontSee('Join waitlist');
        $this->asPatient($patient)->getJson(route('appointments.clinics'))->assertStatus(422);
        $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $clinicA->id]))->assertStatus(422);

        $this->asPatient($patient)->post(route('patient.appointments.request'), ['clinic_id' => $clinicA->id, 'doctor_id' => $doctorA->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'consultation_mode' => 'IN_PERSON'])->assertRedirect(route('patient.profile.edit'));
        $this->asPatient($patient)->post(route('patient.waitlist.store'), ['clinic_id' => $clinicA->id, 'doctor_id' => $doctorA->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '11:00'])->assertRedirect(route('patient.profile.edit'));
        $this->assertSame(0, AppointmentRequest::count() + AppointmentWaitlistEntry::count());
    }

    public function test_the_booking_page_shows_the_patients_city_clinics_only(): void
    {
        $a = $this->place('A');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($this->place('B'), 'Beta Clinic');
        $patient = $this->patientIn($a);

        $this->asPatient($patient)->get(route('patient.appointments.create'))->assertOk();
        $names = collect($this->asPatient($patient)->getJson(route('appointments.clinics'))->json())->pluck('name')->all();
        $this->assertSame(['Alpha Clinic'], $names);
    }

    public function test_inactive_and_unapproved_clinics_stay_hidden_inside_the_patients_city(): void
    {
        $a = $this->place('A');
        [$ok] = $this->clinicWithDoctor($a, 'Visible Clinic');
        [$inactive] = $this->clinicWithDoctor($a, 'Inactive Clinic', '500.00', ['status' => 'inactive']);
        [$pending] = $this->clinicWithDoctor($a, 'Pending Clinic', '500.00', ['approval_status' => 'PENDING']);
        [$rejected] = $this->clinicWithDoctor($a, 'Rejected Clinic', '500.00', ['approval_status' => 'REJECTED']);
        $patient = $this->patientIn($a);

        $this->assertSame(['Visible Clinic'], $this->names($this->asPatient($patient)->get(route('clinics.index'))));
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertSee('Visible Clinic')->assertDontSee('Inactive Clinic')->assertDontSee('Pending Clinic')->assertDontSee('Rejected Clinic');
        foreach ([$inactive, $pending, $rejected] as $hidden) {
            $this->asPatient($patient)->get(route('clinics.show', $hidden->id))->assertNotFound();
            $this->asPatient($patient)->getJson(route('appointments.doctors', ['clinic_id' => $hidden->id]))->assertForbidden();
        }
        $this->assertSame(['Visible Clinic'], collect($this->asPatient($patient)->getJson(route('appointments.clinics'))->json())->pluck('name')->all());
    }

    public function test_search_specialization_and_pagination_still_work_inside_the_city(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        [$heart, $heartDoc] = $this->clinicWithDoctor($a, 'Heart Centre');
        $heartDoc->forceFill(['specialization' => 'Cardiology'])->save();
        [$skin, $skinDoc] = $this->clinicWithDoctor($a, 'Skin Centre');
        $skinDoc->forceFill(['specialization' => 'Dermatology'])->save();
        [, $otherCityDoc] = $this->clinicWithDoctor($b, 'Heart Centre B');
        $otherCityDoc->forceFill(['specialization' => 'Cardiology'])->save();
        $patient = $this->patientIn($a);

        $this->assertSame(['Heart Centre'], $this->names($this->asPatient($patient)->get(route('clinics.index', ['q' => 'Heart']))));
        $this->assertSame(['Heart Centre'], $this->names($this->asPatient($patient)->get(route('clinics.index', ['specialization' => 'Cardiology']))));
        $this->assertSame(['Heart Centre', 'Skin Centre'], $this->names($this->asPatient($patient)->get(route('clinics.index'))));

        for ($i = 1; $i <= 14; $i++) {
            $this->clinicWithDoctor($a, "Bulk Clinic $i");
        }
        $page = $this->asPatient($patient)->get(route('clinics.index'))->viewData('clinics');
        $this->assertSame(16, $page->total(), 'only City A clinics are counted');
        $this->assertGreaterThan(1, $page->lastPage());
        $page2 = $this->asPatient($patient)->get(route('clinics.index', ['page' => 2]))->assertOk()->viewData('clinics');
        $this->assertStringNotContainsString('Heart Centre B', $page2->pluck('name')->implode(','));
    }

    public function test_public_discovery_for_visitors_still_lists_every_city_and_keeps_its_filters(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $this->clinicWithDoctor($b, 'Beta Clinic');

        $this->assertSame(['Alpha Clinic', 'Beta Clinic'], $this->names($this->get(route('clinics.index'))));   // no login
        $this->assertSame(['Beta Clinic'], $this->names($this->get(route('clinics.index', ['city_id' => $b[1]->id]))));
        $this->get(route('clinics.show', Clinic::where('name', 'Beta Clinic')->value('id')))->assertOk()->assertSee('Beta Clinic');
    }

    public function test_other_roles_are_not_restricted_by_a_patient_city(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        [$clinicB] = $this->clinicWithDoctor($b, 'Beta Clinic');
        $this->clinicWithDoctor($a, 'Alpha Clinic');
        $doctor = Fixtures::doctor($clinicB);

        // a doctor browsing the public directory is not a patient, so no city scope applies
        $this->assertSame(['Alpha Clinic', 'Beta Clinic'], $this->names($this->asDoctor($doctor, $clinicB)->get(route('clinics.index'))));
    }
}
