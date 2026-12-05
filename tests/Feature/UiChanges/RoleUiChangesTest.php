<?php

namespace Tests\Feature\UiChanges;

use App\Models\DoctorApplication;
use App\Models\ReceptionistDoctorAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\CapturesOnboardingMail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class RoleUiChangesTest extends TestCase
{
    use ActsAsRoles, CapturesOnboardingMail, RefreshDatabase;

    public function test_doctor_can_assign_and_revoke_a_specific_access_receptionist(): void
    {
        $clinic = Fixtures::clinic();
        $doc = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic, ['access_type' => 'SPECIFIC']);

        $this->asDoctor($doc, $clinic)->get(route('doctor.receptionists.index'))->assertOk()->assertSee($rec->full_name);
        $this->asDoctor($doc, $clinic)->post(route('doctor.receptionists.assign', $rec))->assertRedirect();
        $this->assertDatabaseHas('receptionist_doctor_access', ['receptionist_id' => $rec->id, 'doctor_id' => $doc->id]);

        $this->asDoctor($doc, $clinic)->delete(route('doctor.receptionists.revoke', $rec))->assertRedirect();
        $this->assertSame(0, ReceptionistDoctorAccess::count());
    }

    public function test_assigning_an_all_access_receptionist_keeps_other_doctors_covered(): void
    {
        $clinic = Fixtures::clinic();
        $doc = Fixtures::doctor($clinic);
        $other = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic, ['access_type' => 'ALL']);

        $this->asDoctor($doc, $clinic)->get(route('doctor.receptionists.index'))->assertOk()->assertSee('Assign receptionist');
        $this->asDoctor($doc, $clinic)->post(route('doctor.receptionists.assign', $rec))->assertRedirect();
        $this->assertSame('SPECIFIC', $rec->refresh()->access_type);
        $this->assertDatabaseHas('receptionist_doctor_access', ['receptionist_id' => $rec->id, 'doctor_id' => $doc->id]);
        $this->assertDatabaseHas('receptionist_doctor_access', ['receptionist_id' => $rec->id, 'doctor_id' => $other->id]);
    }

    public function test_doctor_cannot_assign_a_receptionist_from_another_clinic(): void
    {
        $clinic = Fixtures::clinic();
        $other = Fixtures::clinic();
        $doc = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($other, ['access_type' => 'SPECIFIC']);

        $this->asDoctor($doc, $clinic)->post(route('doctor.receptionists.assign', $rec))->assertNotFound();
        $this->assertSame(0, ReceptionistDoctorAccess::count());
    }

    public function test_find_clinics_is_in_the_patient_sidebar_only(): void
    {
        $clinic = Fixtures::clinic();
        $p = Fixtures::patient();
        $this->asPatient($p)->get(route('patient.dashboard'))->assertOk()->assertSee(__('nav.find_clinics'));
        $this->asPatient($p)->get(route('patient.appointments.index'))->assertOk()->assertSee(__('nav.find_clinics'));
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('doctor.dashboard'))->assertOk()->assertDontSee(__('nav.find_clinics'));
    }

    public function test_admin_sees_pending_applications(): void
    {
        $admin = Fixtures::user('admin');
        $app = DoctorApplication::create(['full_name' => 'Dr Pending', 'email' => 'p@example.test', 'clinic_name' => 'Pending Hospital', 'org_type' => 'hospital', 'status' => 'PENDING']);
        $this->actingAs($admin)->get(route('admin.applications.index'))->assertOk()->assertSee('Dr Pending');
        $this->actingAs($admin)->get(route('admin.applications.show', $app))->assertOk()->assertSee('Approval checklist')->assertSee('Reject');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee(__('dashboard.pending_applications'));
    }

    public function test_doctor_creates_receptionist_and_login_requires_the_matching_clinic_id(): void
    {
        $clinic = Fixtures::clinic(['clinic_code' => 'CLN-900001']);
        $other = Fixtures::clinic(['clinic_code' => 'CLN-900002']);
        $doc = Fixtures::doctor($clinic);

        $res = $this->asDoctor($doc, $clinic)->post(route('doctor.receptionists.store'), [
            'full_name' => 'New Recep', 'email' => 'newrecep@example.test', 'mobile' => '9876543210', 'experience_years' => 3, 'qualification' => 'B.Com',
        ]);
        $res->assertRedirect(route('doctor.receptionists.index'));
        $cr = session('credentials');
        $this->assertArrayNotHasKey('password', $cr);
        $this->assertSame('CLN-900001', $cr['clinic_code']);
        $this->assertMatchesRegularExpression('/^REC-\d{6}$/', $cr['receptionist_code']);
        $this->assertDatabaseHas('receptionists', ['receptionist_code' => $cr['receptionist_code'], 'clinic_id' => $clinic->id, 'added_by_doctor_id' => $doc->id, 'experience_years' => 3]);

        // The receptionist sets their own password from the e-mailed one-time link, then logs in.
        $link = $this->setupLinkIn($this->bodyOf($this->sentTo('newrecep@example.test')[0]));
        $this->assertNotNull($link);
        $this->freshRequest(true);
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertRedirect(route('login.show', 'receptionist'));

        $login = app(\App\Services\Auth\LoginService::class);
        $this->assertSame('receptionist', $login->attemptReceptionist($cr['receptionist_code'], 'CLN-900001', 'N3w-Strong#Pass99')->role);
        $this->expectException(\App\Exceptions\LoginException::class);
        $login->attemptReceptionist($cr['receptionist_code'], 'CLN-900002', 'N3w-Strong#Pass99');
    }

    public function test_admin_onboards_doctor_with_new_clinic_and_ids_are_generated(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = Fixtures::user('admin');
        [$state, $city, $area] = Fixtures::location();
        $pdf = fn ($n) => \Illuminate\Http\UploadedFile::fake()->create($n.'.pdf', 20, 'application/pdf');

        $res = $this->actingAs($admin)->post(route('admin.doctors.store'), [
            'first_name' => 'Asha', 'last_name' => 'Patel', 'dob' => '1985-04-02', 'gender' => 'Female', 'mobile' => '9876543210',
            'email' => 'asha.doc@example.test', 'address' => '1 Main Rd', 'state_id' => $state->id, 'city_id' => $city->id,
            'specialization' => 'Cardiology', 'qualification' => 'MD', 'registration_number' => 'REG123', 'registration_authority' => 'State Council', 'experience_years' => 9,
            'degree_certificate' => $pdf('d'), 'medical_registration_certificate' => $pdf('m'), 'identity_proof' => $pdf('i'), 'documents_verified' => '1',
            'clinic_mode' => 'new', 'clinic_name' => 'Asha Heart Hospital', 'org_type' => 'hospital', 'clinic_state_id' => $state->id, 'clinic_city_id' => $city->id, 'clinic_area_name' => 'Satellite',
            'clinic_address' => '2 Hospital Rd', 'clinic_phone' => '0791234567',
        ]);
        $res->assertSessionHasNoErrors();
        $cr = session('credentials');
        $this->assertMatchesRegularExpression('/^DOC-\d{6}$/', $cr['doctor_code']);
        $this->assertMatchesRegularExpression('/^CLN-\d{6}$/', $cr['clinic_code']);
        $this->assertArrayNotHasKey('password', $cr);
        $this->assertDatabaseHas('clinics', ['clinic_code' => $cr['clinic_code'], 'name' => 'Asha Heart Hospital', 'approval_status' => 'APPROVED']);

        $link = $this->setupLinkIn($this->bodyOf($this->sentTo('asha.doc@example.test')[0]));
        $this->assertNotNull($link);
        $this->freshRequest(true);
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertRedirect(route('login.show', 'doctor'));

        $out = app(\App\Services\Auth\LoginService::class)->attemptDoctor($cr['doctor_code'], $cr['clinic_code'], 'N3w-Strong#Pass99');
        $this->assertSame('doctor', $out->role);

        $this->get(route('clinics.index'))->assertOk()->assertSee('Asha Heart Hospital');
    }
}
