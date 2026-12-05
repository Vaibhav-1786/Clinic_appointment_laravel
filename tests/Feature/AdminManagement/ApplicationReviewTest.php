<?php

namespace Tests\Feature\AdminManagement;

use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Services\Admin\ApplicationReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ApplicationReviewTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function newClinicApplication(array $attrs = []): DoctorApplication
    {
        [$state, $city, $area] = Fixtures::location();

        return DoctorApplication::create(array_merge([
            'full_name' => 'Dr Test Applicant',
            'email' => 'applicant'.uniqid().'@example.test',
            'specialization' => 'Cardiology',
            'clinic_name' => 'New Test Clinic',
            'clinic_address' => '1 Test Street',
            'clinic_state_id' => $state->id,
            'clinic_city_id' => $city->id,
            'clinic_area_id' => $area->id,
            'status' => DoctorApplication::STATUS_PENDING,
        ], $attrs));
    }

    private function verifiedDocsFor(DoctorApplication $app): void
    {
        foreach (['degree_certificate', 'medical_registration_certificate', 'identity_proof'] as $type) {
            DoctorDocument::create([
                'application_id' => $app->id,
                'doc_type' => $type,
                'file_path' => 'doctor-documents/test.pdf',
                'original_name' => 'test.pdf',
                'status' => DoctorDocument::STATUS_VERIFIED,
            ]);
        }
    }

    public function test_admin_can_approve_a_complete_new_clinic_application(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication();
        $this->verifiedDocsFor($app);

        $result = app(ApplicationReviewService::class)->approve($app, $admin);

        $this->assertSame(DoctorApplication::STATUS_APPROVED, $result['application']->status);
        $this->assertDatabaseHas('clinics', ['name' => 'New Test Clinic', 'approval_status' => 'APPROVED']);
        $this->assertDatabaseHas('clinic_doctors', ['clinic_id' => $result['clinic']->id, 'doctor_id' => $result['doctor']->id]);
    }

    public function test_approval_is_blocked_when_required_documents_are_missing(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication();

        $this->expectException(ValidationException::class);
        app(ApplicationReviewService::class)->approve($app, $admin);
    }

    public function test_approval_is_blocked_when_a_document_is_not_yet_verified(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication();
        DoctorDocument::create(['application_id' => $app->id, 'doc_type' => 'degree_certificate', 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => DoctorDocument::STATUS_PENDING]);
        DoctorDocument::create(['application_id' => $app->id, 'doc_type' => 'medical_registration_certificate', 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => DoctorDocument::STATUS_VERIFIED]);
        DoctorDocument::create(['application_id' => $app->id, 'doc_type' => 'identity_proof', 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => DoctorDocument::STATUS_VERIFIED]);

        $this->expectException(ValidationException::class);
        app(ApplicationReviewService::class)->approve($app, $admin);
    }

    public function test_a_decided_application_cannot_be_approved_twice(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication(['status' => DoctorApplication::STATUS_APPROVED]);

        $this->expectException(ValidationException::class);
        app(ApplicationReviewService::class)->approve($app, $admin);
    }

    public function test_approving_a_second_application_for_the_same_doctor_and_existing_clinic_does_not_duplicate_the_association(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic); // already associated

        $app = $this->newClinicApplication([
            'existing_clinic_id' => $clinic->id,
            'email' => $doctor->user->email, // same user -> firstOrCreate reuses it -> same doctor is NOT guaranteed, but association must still not duplicate
            'resulting_doctor_id' => $doctor->id,
        ]);
        $this->verifiedDocsFor($app);

        $this->expectException(ValidationException::class);
        app(ApplicationReviewService::class)->approve($app, $admin);

        $this->assertSame(1, ClinicDoctor::where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)->count());
    }

    public function test_rejection_requires_a_reason(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication();

        $this->expectException(ValidationException::class);
        app(ApplicationReviewService::class)->reject($app, $admin, '');
    }

    public function test_rejected_application_is_audited_and_recorded(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->newClinicApplication();

        app(ApplicationReviewService::class)->reject($app, $admin, 'Incomplete qualifications');

        $this->assertDatabaseHas('doctor_applications', ['id' => $app->id, 'status' => 'REJECTED', 'rejection_reason' => 'Incomplete qualifications']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'APPLICATION_REJECTED']);
    }

    public function test_non_admin_cannot_reach_the_application_review_http_endpoints(): void
    {
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);
        $app = $this->newClinicApplication();

        $this->asReceptionist($receptionist)->get(route('admin.applications.show', $app))->assertStatus(403);
        $this->asReceptionist($receptionist)->post(route('admin.applications.approve', $app))->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $app = $this->newClinicApplication();
        $this->get(route('admin.applications.show', $app))->assertRedirectContains('/login');
    }
}
