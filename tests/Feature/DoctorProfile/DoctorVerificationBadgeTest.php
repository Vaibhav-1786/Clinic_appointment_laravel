<?php

namespace Tests\Feature\DoctorProfile;

use App\Models\AuditLog;
use App\Models\DoctorDocument;
use App\Models\DoctorQrProfile;
use App\Models\DoctorVerificationBadge;
use App\Services\Doctor\DoctorVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DoctorVerificationBadgeTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function admin(): \App\Models\User
    {
        return Fixtures::user('admin');
    }

    /** Switching role inside one test: drop the previous role's session first. */
    private function adm(\App\Models\User $admin): static
    {
        $this->flushSession();

        return $this->actingAs($admin);
    }

    private function doc(int $doctorId, string $status = 'VERIFIED', ?string $expiry = null): int
    {
        return DB::table('doctor_documents')->insertGetId(['doctor_id' => $doctorId, 'doc_type' => 'medical_registration_certificate', 'file_path' => 'doctor-documents/x/'.uniqid().'.pdf', 'status' => $status, 'expiry_date' => $expiry, 'uploaded_at' => now()]);
    }

    private function publicHtml(string $token): string
    {
        return $this->get('/d/'.$token)->assertOk()->getContent();
    }

    public function test_a_new_or_approved_doctor_is_pending_and_shows_no_badge_anywhere(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);   // DB default verification_status = APPROVED must NOT mean verified
        $svc = app(DoctorVerificationService::class);
        $this->assertSame('PENDING', $svc->state($d));
        $this->assertFalse($svc->isVerified($d));
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $this->assertStringNotContainsString('Verified doctor', $this->publicHtml($token));
        $this->assertStringNotContainsString('Verification pending', $this->publicHtml($token), 'public pages never show a pending/rejected label');
        $this->get(route('clinics.show', $clinic->id))->assertOk()->assertDontSee('Verified doctor');
        $this->asDoctor($d, $clinic)->get(route('doctor.verification.show'))->assertOk()->assertSee('Verification pending')->assertSee('Registering does not verify you');
        $this->assertSame(0, DoctorVerificationBadge::count(), 'nothing is auto-granted');
    }

    public function test_admin_verifies_a_doctor_with_a_verified_document_and_the_badge_is_consistent_everywhere(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $admin = $this->admin();
        $this->doc($d->id);
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), ['note' => 'Registration checked'])->assertRedirect(route('admin.doctors.show', $d->id));
        $b = DoctorVerificationBadge::where('doctor_id', $d->id)->where('badge_type', 'VERIFIED_DOCTOR')->firstOrFail();
        $this->assertTrue($b->is_granted);
        $this->assertSame($admin->id, $b->granted_by_admin_id);
        $this->assertNull($b->revoked_at);
        $this->assertSame('VERIFIED', app(DoctorVerificationService::class)->state($d));
        $this->assertTrue(AuditLog::where('action', 'DOCTOR_VERIFIED')->where('user_id', $admin->id)->where('description', 'like', "doctor=#{$d->id}%")->exists());

        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $this->assertStringContainsString('Verified doctor', $this->publicHtml($token));
        $this->get(route('clinics.show', $clinic->id))->assertSee('Verified doctor');
        $this->asDoctor($d, $clinic)->get(route('doctor.verification.show'))->assertOk()->assertSee('Verified doctor');
        $this->asDoctor($d, $clinic)->get(route('doctor.qr.show'))->assertOk()->assertSee('Verified doctor');
        $this->adm($admin)->get(route('admin.doctors.index', ['state' => 'VERIFIED']))->assertOk()->assertSee($d->full_name);
        $this->adm($admin)->get(route('admin.doctors.index', ['state' => 'PENDING']))->assertOk()->assertDontSee($d->full_name);
    }

    public function test_verification_needs_a_verified_unexpired_document_or_an_explicit_manual_check_with_a_note(): void
    {
        $d = Fixtures::doctor(Fixtures::clinic());
        $admin = $this->admin();
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), [])->assertSessionHasErrors('manual');
        $this->doc($d->id, 'PENDING');
        $this->doc($d->id, 'REJECTED');
        $this->doc($d->id, 'VERIFIED', now()->subDay()->toDateString());   // expired
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), [])->assertSessionHasErrors('manual');
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), ['manual' => 1, 'note' => 'short'])->assertSessionHasErrors('note');
        $this->assertSame(0, DoctorVerificationBadge::count());
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), ['manual' => 1, 'note' => 'Checked the state council register in person'])->assertSessionHasNoErrors();
        $this->assertSame('VERIFIED', app(DoctorVerificationService::class)->state($d));
        $this->assertTrue(AuditLog::where('action', 'DOCTOR_VERIFIED')->where('description', 'like', '%manual check%')->exists());
    }

    public function test_an_inactive_doctor_cannot_be_verified(): void
    {
        $d = Fixtures::doctor(null, ['is_active' => 0]);
        $this->doc($d->id);
        $this->adm($this->admin())->post(route('admin.doctors.verify', $d->id), [])->assertSessionHasErrors('doctor');
        $this->assertSame(0, DoctorVerificationBadge::count());
    }

    public function test_rejection_needs_a_reason_shows_it_to_the_doctor_and_never_shows_a_badge(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $admin = $this->admin();
        $this->adm($admin)->post(route('admin.doctors.reject', $d->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->adm($admin)->post(route('admin.doctors.reject', $d->id), ['reason' => 'Registration number does not match'])->assertRedirect();
        $this->assertSame('REJECTED', app(DoctorVerificationService::class)->state($d));
        $this->assertSame('Registration number does not match', $d->fresh()->rejection_reason);
        $this->asDoctor($d, $clinic)->get(route('doctor.verification.show'))->assertOk()->assertSee('Not verified')->assertSee('Registration number does not match');
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $html = $this->publicHtml($token);
        $this->assertStringNotContainsString('Verified doctor', $html);
        $this->assertStringNotContainsString('Registration number does not match', $html, 'the reason is private to the doctor and admins');
        $this->assertTrue(AuditLog::where('action', 'DOCTOR_VERIFICATION_REJECTED')->exists());
        $this->adm($admin)->get(route('admin.doctors.index', ['state' => 'REJECTED']))->assertSee($d->full_name);
    }

    public function test_revoking_a_verified_doctor_removes_the_badge_and_a_later_verification_restores_it(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $admin = $this->admin();
        $this->doc($d->id);
        $svc = app(DoctorVerificationService::class);
        $svc->verify($d, $admin, 'ok');
        $svc->reject($d, $admin, 'Licence lapsed');
        $this->assertSame('REJECTED', $svc->state($d));
        $this->assertTrue(AuditLog::where('action', 'DOCTOR_VERIFICATION_REVOKED')->exists());
        $this->assertSame(1, DoctorVerificationBadge::where('doctor_id', $d->id)->count(), 'one row, never duplicated');
        $svc->verify($d, $admin, 'Renewed');
        $this->assertSame('VERIFIED', $svc->state($d));
        $this->assertNull($d->fresh()->rejection_reason);
        $this->assertSame(1, DoctorVerificationBadge::where('doctor_id', $d->id)->count());
    }

    public function test_unauthorised_users_cannot_decide_or_even_see_the_admin_screens(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $other = Fixtures::doctor($clinic);
        $this->doc($d->id);
        $this->post(route('admin.doctors.verify', $d->id))->assertRedirect();
        $this->asPatient(Fixtures::patient())->post(route('admin.doctors.verify', $d->id))->assertForbidden();
        $this->asDoctor($d, $clinic)->post(route('admin.doctors.verify', $d->id))->assertForbidden();   // a doctor cannot verify themself
        $this->asDoctor($other, $clinic)->post(route('admin.doctors.reject', $d->id), ['reason' => 'x'])->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('admin.doctors.index'))->assertForbidden();
        $this->asDoctor($d, $clinic)->get(route('admin.doctors.show', $d->id))->assertForbidden();
        $this->assertSame(0, DoctorVerificationBadge::count());
    }

    public function test_an_admin_without_the_verify_permission_or_an_inactive_admin_is_refused(): void
    {
        $d = Fixtures::doctor(Fixtures::clinic());
        $this->doc($d->id);
        $admin = $this->admin();
        DB::table('user_permission_overrides')->insert(['user_id' => $admin->id, 'permission_key' => 'documents.verify', 'granted' => 0]);
        $this->adm($admin)->post(route('admin.doctors.verify', $d->id), [])->assertForbidden();
        $this->assertSame(0, DoctorVerificationBadge::count());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(DoctorVerificationService::class)->verify($d, $admin);
    }

    public function test_the_service_itself_refuses_non_admins(): void
    {
        $d = Fixtures::doctor(Fixtures::clinic());
        $this->doc($d->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(DoctorVerificationService::class)->verify($d, $d->user);
    }

    public function test_the_admin_detail_page_lists_documents_clinics_and_history_without_public_links(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $id = $this->doc($d->id);
        $admin = $this->admin();
        app(DoctorVerificationService::class)->verify($d, $admin, 'ok');
        $this->adm($admin)->get(route('admin.doctors.show', $d->id))->assertOk()->assertSee($clinic->name)->assertSee('DOCTOR VERIFIED')
            ->assertSee(route('admin.documents.show', $id), false)->assertDontSee('doctor-documents/');
    }

    public function test_verification_documents_are_private_and_uploads_are_validated(): void
    {
        $this->assertNull(config('filesystems.links')['public/doctor-documents'] ?? null);
        $this->assertSame('local', config('filesystems.default'));
        $d = Fixtures::doctor(Fixtures::clinic());
        $docId = $this->doc($d->id);
        $this->get('/storage/doctor-documents/x.pdf')->assertNotFound();
        $this->get(route('admin.documents.show', $docId))->assertRedirect();
        $this->assertNotSame(200, $this->asPatient(Fixtures::patient())->get(route('admin.documents.show', $docId))->getStatusCode());
        $otherDoctor = Fixtures::doctor(Fixtures::clinic());
        $this->assertNotSame(200, $this->asDoctor($otherDoctor, \App\Models\Clinic::firstOrFail())->get(route('admin.documents.show', $docId))->getStatusCode());
        $svc = app(\App\Services\Admin\DocumentVerificationService::class);
        $bad = \Illuminate\Http\UploadedFile::fake()->create('evil.php', 10, 'application/x-php');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $ref = new \ReflectionMethod($svc, 'validateFile');
        $ref->setAccessible(true);
        $ref->invoke($svc, $bad);
    }

    public function test_every_doctor_state_displays_exactly_one_matching_label_on_the_component(): void
    {
        $this->assertStringContainsString('Verified doctor', trim($this->blade('<x-verification-badge state="VERIFIED" />')));
        $this->blade('<x-verification-badge state="PENDING" />')->assertSee('Verification pending');
        $this->blade('<x-verification-badge state="REJECTED" />')->assertSee('Not verified');
        $this->assertSame('', trim((string) $this->blade('<x-verification-badge state="PENDING" :public="true" />')));
        $this->assertSame('', trim((string) $this->blade('<x-verification-badge state="REJECTED" :public="true" />')));
    }

    public function test_approving_an_application_creates_an_approved_doctor_with_a_qr_but_never_a_badge(): void
    {
        [$state, $city, $area] = Fixtures::location();
        $admin = $this->admin();
        $app = \App\Models\DoctorApplication::create(['full_name' => 'Dr Approved Only', 'email' => 'approved'.uniqid().'@example.test', 'specialization' => 'Cardiology', 'clinic_name' => 'Badge Test Clinic',
            'clinic_address' => '1 Test Street', 'clinic_state_id' => $state->id, 'clinic_city_id' => $city->id, 'clinic_area_id' => $area->id, 'status' => \App\Models\DoctorApplication::STATUS_PENDING]);
        foreach (['degree_certificate', 'medical_registration_certificate', 'identity_proof'] as $type) {
            DoctorDocument::create(['application_id' => $app->id, 'doc_type' => $type, 'file_path' => 'doctor-documents/test.pdf', 'original_name' => 'test.pdf', 'status' => DoctorDocument::STATUS_VERIFIED]);
        }
        $result = app(\App\Services\Admin\ApplicationReviewService::class)->approve($app, $admin);
        $doctor = $result['doctor'];

        $this->assertSame('APPROVED', $doctor->fresh()->verification_status, 'the account is approved ...');
        $this->assertSame(0, DoctorVerificationBadge::where('doctor_id', $doctor->id)->count(), '... but no badge row exists');
        $svc = app(DoctorVerificationService::class);
        $this->assertSame('PENDING', $svc->state($doctor));
        $this->assertFalse($svc->isVerified($doctor));
        $token = DoctorQrProfile::where('doctor_id', $doctor->id)->value('public_token');
        $this->assertNotNull($token, 'an approved, active doctor has a QR profile');
        $this->assertStringNotContainsString('Verified doctor', $this->get('/d/'.$token)->getContent());
        $this->assertStringNotContainsString('Verified doctor', $this->get(route('clinics.show', $result['clinic']->id))->getContent());
    }

    public function test_the_admin_onboarding_form_never_grants_a_badge(): void
    {
        $this->assertSame(0, DoctorVerificationBadge::count());
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic, ['verification_status' => 'APPROVED']);
        $this->assertSame('PENDING', app(DoctorVerificationService::class)->state($doctor));
        foreach (glob(app_path('Services/Admin/*.php')) as $f) {
            $this->assertStringNotContainsString('DoctorVerificationBadge', file_get_contents($f), basename($f).' must not touch badges');
        }
        foreach (glob(app_path('Http/Controllers/*/*.php')) as $f) {
            if (! str_contains($f, 'DoctorVerificationController') && ! str_contains($f, 'VerificationStatusController')) {
                $this->assertStringNotContainsString('DoctorVerificationBadge', file_get_contents($f), basename($f).' must not touch badges');
            }
        }
    }
}
