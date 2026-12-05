<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Area;
use App\Models\City;
use App\Models\Patient;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class PatientProfileTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    private function valid(array $o = []): array
    {
        return array_merge(['full_name' => 'Fictional Person', 'phone' => '9000011111', 'dob' => '1990-05-05', 'gender' => 'Female', 'address' => '1 Test Road', 'blood_group' => 'O+', 'allergies' => 'None', 'emergency_contact' => '9000022222'], $o);
    }

    public function test_patient_sees_their_own_profile_with_account_and_history(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $patient->forceFill(['blood_group' => 'A+', 'allergies' => 'Pollen'])->save();
        $a = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-21', '10:00:00');
        $a->forceFill(['booking_code' => 'APT-PROFILE1'])->save();

        $r = $this->asPatient($patient)->get(route('patient.profile.show'))->assertOk();
        $r->assertSee($patient->full_name)->assertSee($patient->patient_code)->assertSee($patient->user->email)->assertSee('Pollen')->assertSee('A+')
            ->assertSee('Next appointment')->assertSee('21 Jan 2030')->assertSee(route('appointments.show', $a), false)->assertSee(route('account.security'), false);
        $this->assertSame(1, $r->viewData('total'));
        $this->assertDontSee2($r, $patient->user->password_hash);
        $this->asPatient($patient)->get(route('patient.profile.edit'))->assertOk()->assertSee('cannot be changed here');
    }

    private function assertDontSee2($response, string $needle): void
    {
        $this->assertStringNotContainsString($needle, $response->getContent());
    }

    public function test_profile_shows_only_the_patients_own_appointments(): void
    {
        [$clinic, $doctor, $alice] = Fixtures::bookable();
        $bob = Fixtures::patient();
        $mine = Fixtures::appointment($alice, $doctor, $clinic, '2030-01-21', '10:00:00');
        $theirs = Fixtures::appointment($bob, $doctor, $clinic, '2030-01-21', '10:15:00');

        $r = $this->asPatient($alice)->get(route('patient.profile.show'));
        $this->assertSame(1, $r->viewData('total'));
        $r->assertDontSee(route('appointments.show', $theirs), false);
    }

    public function test_updating_permitted_fields_persists_and_audits_field_names_only(): void
    {
        $patient = Fixtures::patient();

        $this->asPatient($patient)->put(route('patient.profile.update'), $this->valid(['full_name' => 'New Name', 'allergies' => 'Peanuts']))
            ->assertRedirect(route('patient.profile.show'))->assertSessionHas('status');

        $patient->refresh();
        $this->assertSame(['New Name', 'Peanuts', 'O+', '1990-05-05'], [$patient->full_name, $patient->allergies, $patient->blood_group, $patient->dob->toDateString()]);
        $this->assertSame('9000011111', $patient->user->fresh()->phone);
        $log = \App\Models\AuditLog::where('action', 'PROFILE_UPDATED')->latest('id')->first();
        $this->assertStringContainsString('full_name', $log->description);
        $this->assertStringNotContainsString('Peanuts', $log->description, 'values (possibly medical) must never be audited');
        $this->assertStringNotContainsString('New Name', $log->description);
    }

    public function test_fields_that_are_not_sent_are_preserved_and_empty_optional_fields_are_cleared(): void
    {
        $patient = Fixtures::patient();
        $patient->forceFill(['address' => 'Old Address', 'allergies' => 'Dust', 'blood_group' => 'B+', 'gender' => 'Male'])->save();

        $this->asPatient($patient)->put(route('patient.profile.update'), ['full_name' => 'Only Name Changed'])->assertSessionHas('status');
        $patient->refresh();
        $this->assertSame(['Only Name Changed', 'Old Address', 'Dust', 'B+', 'Male'], [$patient->full_name, $patient->address, $patient->allergies, $patient->blood_group, $patient->gender]);

        $this->asPatient($patient)->put(route('patient.profile.update'), ['allergies' => '', 'address' => ''])->assertSessionHas('status');
        $patient->refresh();
        $this->assertNull($patient->allergies);
        $this->assertNull($patient->address);
        $this->assertSame('Only Name Changed', $patient->full_name, 'name untouched when not sent');
    }

    public function test_validation_errors_are_field_specific(): void
    {
        $patient = Fixtures::patient();
        $put = fn (array $d) => $this->asPatient($patient)->put(route('patient.profile.update'), $d);

        $put(['full_name' => ''])->assertSessionHasErrors('full_name');
        $put(['full_name' => 'A'])->assertSessionHasErrors('full_name');
        $put(['full_name' => str_repeat('x', 151)])->assertSessionHasErrors('full_name');
        $put(['dob' => '2031-01-01'])->assertSessionHasErrors('dob');
        $put(['dob' => '14/01/1990'])->assertSessionHasErrors('dob');
        $put(['dob' => '1800-01-01'])->assertSessionHasErrors('dob');
        $put(['gender' => 'Robot'])->assertSessionHasErrors('gender');
        $put(['phone' => 'abc'])->assertSessionHasErrors('phone');
        $put(['blood_group' => 'Z+'])->assertSessionHasErrors('blood_group');
        $put(['state_id' => 999999])->assertSessionHasErrors('state_id');
        $put(['address' => str_repeat('x', 501)])->assertSessionHasErrors('address');
        $this->assertNotSame('', $patient->refresh()->full_name);
    }

    public function test_location_must_be_consistent_state_city_area(): void
    {
        $patient = Fixtures::patient();
        [$s1, $c1, $a1] = Fixtures::location();
        [$s2, $c2, $a2] = Fixtures::location();
        $put = fn (array $d) => $this->asPatient($patient)->put(route('patient.profile.update'), $d);

        $put(['state_id' => $s1->id, 'city_id' => $c2->id])->assertSessionHasErrors('city_id');                 // city of another state
        $put(['area_name' => str_repeat('x', 151)])->assertSessionHasErrors('area_name');                          // free text, max 150
        $put(['city_id' => $c2->id])->assertSessionHasErrors('city_id');                                            // partial update is checked against the SAVED state (none yet)

        $put(['state_id' => $s1->id, 'city_id' => $c1->id, 'area_name' => 'Navrangpura'])->assertSessionHas('status');
        $this->assertSame([$s1->id, $c1->id, 'Navrangpura'], [$patient->refresh()->state_id, $patient->city_id, $patient->area_name]);

        $patient->forceFill(['area_id' => $a1->id])->save();                                                        // a legacy id for city 1
        $put(['state_id' => $s1->id, 'city_id' => $c1->id, 'area_name' => 'Navrangpura'])->assertSessionHas('status');
        $this->assertSame($a1->id, $patient->refresh()->area_id, 'same city: legacy id is preserved');

        $put(['state_id' => $s2->id, 'city_id' => $c2->id, 'area_name' => 'Elsewhere'])->assertSessionHas('status');  // city changed
        $this->assertNull($patient->refresh()->area_id, 'city changed: the legacy area id of the old city is cleared');
        $this->assertSame('Elsewhere', $patient->area_name);

        $patient->forceFill(['area_id' => $a2->id])->save();
        $put(['state_id' => $s1->id])->assertSessionHas('status');                                                  // moving state clears stale children
        $patient->refresh();
        $this->assertSame([$s1->id, null, null], [$patient->state_id, $patient->city_id, $patient->area_id]);
    }

    public function test_legacy_blood_group_values_stay_valid_when_unchanged_but_new_free_text_is_rejected(): void
    {
        $patient = Fixtures::patient();
        $patient->forceFill(['blood_group' => 'O Pos'])->save();

        $this->asPatient($patient)->put(route('patient.profile.update'), $this->valid(['blood_group' => 'O Pos']))->assertSessionHas('status');
        $this->asPatient($patient)->put(route('patient.profile.update'), $this->valid(['blood_group' => 'Something else']))->assertSessionHasErrors('blood_group');
        $this->asPatient($patient)->get(route('patient.profile.edit'))->assertOk()->assertSee('O Pos (saved value)');
    }

    public function test_protected_fields_cannot_be_changed_through_the_profile_form(): void
    {
        $patient = Fixtures::patient();
        $other = Fixtures::patient();
        $user = $patient->user;
        [$email, $role, $code, $hash] = [$user->email, $user->role, $patient->patient_code, $user->password_hash];

        $this->asPatient($patient)->put(route('patient.profile.update'), $this->valid() + [
            'role' => 'admin', 'email' => 'hijack@example.test', 'patient_code' => 'PAT999999', 'user_id' => $other->user_id, 'patient_id' => $other->id,
            'is_active' => 0, 'password_hash' => 'x', 'google_id' => 'g', 'clinic_id' => 5, 'id' => $other->id,
        ])->assertSessionHas('status');

        $user->refresh();
        $patient->refresh();
        $this->assertSame([$email, $role, $code, $hash, true, null], [$user->email, $user->role, $patient->patient_code, $user->password_hash, $user->is_active, $user->google_id]);
        $this->assertSame($user->id, $patient->user_id);
        $this->assertNotSame('Fictional Person', $other->refresh()->full_name, 'the other patient was not touched');
    }

    public function test_a_patient_cannot_edit_another_patients_profile(): void
    {
        $alice = Fixtures::patient();
        $bob = Fixtures::patient();
        $bob->forceFill(['full_name' => 'Bob Original'])->save();

        // there is no id in the URL; an id in the body is ignored and only Alice's own row can change
        $this->asPatient($alice)->put(route('patient.profile.update'), ['full_name' => 'Hacked', 'patient_id' => $bob->id, 'id' => $bob->id]);
        $this->assertSame('Bob Original', $bob->refresh()->full_name);
        $this->assertSame('Hacked', $alice->refresh()->full_name);
        $this->assertFalse(app(\Illuminate\Contracts\Auth\Access\Gate::class)->forUser($alice->user)->allows('update', $bob));
        $this->assertTrue(app(\Illuminate\Contracts\Auth\Access\Gate::class)->forUser($alice->user)->allows('update', $alice));
    }

    public function test_only_patients_reach_the_patient_profile_and_guests_are_redirected(): void
    {
        $clinic = Fixtures::clinic();
        foreach (['patient.profile.show', 'patient.profile.edit'] as $name) {
            $this->freshRequest(true);
            $this->get(route($name))->assertRedirectContains('/login');
            $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route($name))->assertForbidden();
            $this->asReceptionist(Fixtures::receptionist($clinic))->get(route($name))->assertForbidden();
            $this->freshRequest(true);
            $this->actingAs(Fixtures::user('admin'))->get(route($name))->assertForbidden();
        }
        $this->freshRequest(true);
        $this->put(route('patient.profile.update'), ['full_name' => 'x'])->assertRedirectContains('/login');
        $this->asReceptionist(Fixtures::receptionist($clinic))->put(route('patient.profile.update'), ['full_name' => 'x'])->assertForbidden();
    }

    public function test_profile_output_is_escaped(): void
    {
        $patient = Fixtures::patient();
        $patient->forceFill(['full_name' => '<img src=x onerror=alert(1)>', 'allergies' => '<script>alert(2)</script>'])->save();

        $html = $this->asPatient($patient)->get(route('patient.profile.show'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_profile_update_does_not_touch_dependent_records(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-21', '10:00:00');

        $this->asPatient($patient)->put(route('patient.profile.update'), $this->valid(['full_name' => 'Renamed']))->assertSessionHas('status');

        $a->refresh();
        $this->assertSame([$patient->id, 'CONFIRMED'], [$a->patient_id, $a->status]);
        $this->assertSame(1, Patient::where('user_id', $patient->user_id)->count(), 'no duplicate patient row');
    }
}
