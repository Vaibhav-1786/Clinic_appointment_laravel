<?php

namespace Tests\Feature\Onboarding;

use App\Models\Clinic;
use App\Models\Receptionist;
use App\Models\ReceptionistDoctorAccess;
use App\Models\User;
use App\Services\Clinics\ClinicWorkflow;
use App\Services\Doctor\ReceptionistProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsRoles;
use Tests\Support\CapturesOnboardingMail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ReceptionistAppointmentEmailTest extends TestCase
{
    use ActsAsRoles, CapturesOnboardingMail, RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge(['full_name' => 'Nina Desk', 'email' => 'nina.desk@example.test', 'mobile' => '9876543210', 'qualification' => 'B.Com', 'experience_years' => 2], $over);
    }

    private function approvedDoctor(?Clinic $clinic = null, array $doctorAttrs = [], array $userAttrs = []): array
    {
        $clinic ??= Fixtures::clinic(['status' => 'active', 'approval_status' => 'APPROVED', 'clinic_code' => 'CLN-7'.str_pad((string) Fixtures::next(), 5, '0', STR_PAD_LEFT)]);
        $doctor = Fixtures::doctor($clinic, array_merge(['verification_status' => 'APPROVED', 'is_active' => 1], $doctorAttrs), $userAttrs);
        ClinicDoctorStatus::active($clinic, $doctor);

        return [$doctor, $clinic];
    }

    public function test_approved_doctor_appoints_receptionist_and_one_secure_email_follows_the_commit(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor(Fixtures::clinic(['status' => 'active', 'approval_status' => 'APPROVED', 'clinic_code' => 'CLN-700001']));

        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload())
            ->assertSessionHasNoErrors()->assertRedirect(route('doctor.receptionists.index'));

        $rec = Receptionist::where('full_name', 'Nina Desk')->firstOrFail();
        $this->assertMatchesRegularExpression('/^REC-\d{6}$/', $rec->receptionist_code);
        $this->assertSame($clinic->id, (int) $rec->clinic_id);
        $this->assertSame($doctor->id, (int) $rec->added_by_doctor_id);
        $this->assertSame('receptionist', $rec->user->role);
        $this->assertSame('9876543210', $rec->user->phone);
        $this->assertTrue((bool) $rec->user->is_active);
        $this->assertDatabaseHas('receptionist_doctor_access', ['receptionist_id' => $rec->id, 'doctor_id' => $doctor->id]);

        $mails = $this->sentTo('nina.desk@example.test');
        $this->assertCount(1, $mails);
        $body = $this->bodyOf($mails[0]);
        $this->assertStringContainsString($rec->receptionist_code, $body);
        $this->assertStringContainsString('CLN-700001', $body);
        $this->assertStringContainsString($clinic->name, $body);
        $this->assertStringContainsString(route('login.show', 'receptionist'), $body);
        $link = $this->setupLinkIn($body);
        $this->assertNotNull($link);

        // Flash holds IDs only.
        $this->assertArrayNotHasKey('password', session('credentials'));
        $this->assertStringNotContainsString($link['token'], json_encode(session()->all()));

        // The stored password is a hash nobody knows; it is replaced when the receptionist uses the link.
        $this->freshRequest(true);
        $new = 'N3w-Strong#Pass99';
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => $new, 'password_confirmation' => $new])->assertRedirect(route('login.show', 'receptionist'));
        $this->assertTrue(Hash::check($new, $rec->user->fresh()->password_hash));
        $this->assertSame('receptionist', app(\App\Services\Auth\LoginService::class)->attemptReceptionist($rec->receptionist_code, 'CLN-700001', $new)->role);
    }

    public function test_clinic_comes_from_the_server_session_never_from_the_browser(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();
        $other = Fixtures::clinic(['status' => 'active', 'approval_status' => 'APPROVED', 'clinic_code' => 'CLN-700002']);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload(['clinic_id' => $other->id, 'clinic_code' => 'CLN-700002']))->assertSessionHasNoErrors();

        $this->assertSame($clinic->id, (int) Receptionist::where('full_name', 'Nina Desk')->value('clinic_id'));
    }

    public function test_doctor_who_is_not_a_member_of_the_session_clinic_cannot_appoint(): void
    {
        [$doctor] = $this->approvedDoctor();
        $foreign = Fixtures::clinic(['status' => 'active', 'approval_status' => 'APPROVED']);

        $res = $this->asDoctor($doctor, $foreign)->post(route('doctor.receptionists.store'), $this->payload());
        $this->assertContains($res->status(), [302, 403]);     // refused by middleware (redirect) or by the controller (403)
        $this->assertNotSame(route('doctor.receptionists.index'), $res->headers->get('Location'));
        $this->assertSame(0, Receptionist::count());
        $this->assertSame([], $this->sentMail());
    }

    public function test_patient_and_receptionist_cannot_appoint(): void
    {
        [, $clinic] = $this->approvedDoctor();

        $this->asPatient(Fixtures::patient())->post(route('doctor.receptionists.store'), $this->payload())->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->post(route('doctor.receptionists.store'), $this->payload())->assertForbidden();
        $this->assertSame(1, Receptionist::count());     // only the fixture
        $this->assertSame([], $this->sentMail());
    }

    public function test_inactive_or_unapproved_doctor_cannot_appoint(): void
    {
        [$inactiveUser, $clinicA] = $this->approvedDoctor(null, [], ['is_active' => false]);
        $res = $this->asDoctor($inactiveUser, $clinicA)->post(route('doctor.receptionists.store'), $this->payload());
        $this->assertContains($res->status(), [302, 403]);
        $this->assertNotSame(route('doctor.receptionists.index'), $res->headers->get('Location'));

        [$inactiveProfile, $clinicB] = $this->approvedDoctor(null, ['is_active' => 0]);
        [$pending, $clinicC] = $this->approvedDoctor(null, ['verification_status' => 'PENDING']);

        foreach ([[$inactiveProfile, $clinicB], [$pending, $clinicC]] as $i => [$d, $c]) {
            try {
                app(ReceptionistProvisioningService::class)->create($d->user, $d->id, $c->id, $this->payload(['email' => "x{$i}@example.test"]));
                $this->fail('expected refusal');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Receptionist::count());
        $this->assertSame([], $this->sentMail());
    }

    public function test_inactive_or_unapproved_clinic_is_rejected(): void
    {
        foreach ([['status' => 'inactive', 'approval_status' => 'APPROVED'], ['status' => 'active', 'approval_status' => 'PENDING']] as $i => $attrs) {
            [$d, $c] = $this->approvedDoctor(Fixtures::clinic($attrs));
            try {
                app(ReceptionistProvisioningService::class)->create($d->user, $d->id, $c->id, $this->payload(['email' => "c{$i}@example.test"]));
                $this->fail('expected refusal');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Receptionist::count());
        $this->assertSame([], $this->sentMail());
    }

    public function test_doctor_managed_clinic_still_refuses_new_receptionists(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();
        Clinic::whereKey($clinic->id)->update(['requires_receptionist' => false]);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, Receptionist::count());
        $this->assertSame([], $this->sentMail());

        try {
            app(ReceptionistProvisioningService::class)->create($doctor->user, $doctor->id, $clinic->id, $this->payload());
            $this->fail('expected refusal');
        } catch (ValidationException) {
        }
    }

    public function test_duplicate_email_and_double_submission_create_one_account_and_one_email(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();

        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload())->assertSessionHasNoErrors();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload())->assertSessionHasErrors('email');
        // Even if form validation were bypassed (race), the service turns the unique-index violation into a clean error.
        try {
            app(ReceptionistProvisioningService::class)->create($doctor->user, $doctor->id, $clinic->id, $this->payload());
            $this->fail('expected refusal');
        } catch (\Throwable $e) {
            $this->assertTrue($e instanceof ValidationException || $e instanceof \Illuminate\Database\QueryException);
        }

        $this->assertSame(1, User::where('email', 'nina.desk@example.test')->count());
        $this->assertSame(1, Receptionist::where('full_name', 'Nina Desk')->count());
        $this->assertCount(1, $this->sentTo('nina.desk@example.test'));
    }

    public function test_failed_transaction_sends_no_email_and_leaves_nothing_behind(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();
        // Make the access-row insert fail after the user + receptionist rows were written.
        \App\Models\ReceptionistDoctorAccess::creating(function () {
            throw new \RuntimeException('boom');
        });

        try {
            app(ReceptionistProvisioningService::class)->create($doctor->user, $doctor->id, $clinic->id, $this->payload());
            $this->fail('expected failure');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, User::where('email', 'nina.desk@example.test')->count());
        $this->assertSame(0, Receptionist::count());
        $this->assertSame([], $this->sentMail());
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
        ReceptionistDoctorAccess::flushEventListeners();
    }

    public function test_email_failure_does_not_roll_back_the_appointment(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('smtp down'));
        Log::spy();

        $res = $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload());

        $res->assertSessionHasNoErrors()->assertRedirect(route('doctor.receptionists.index'));
        $this->assertSame(1, Receptionist::where('full_name', 'Nina Desk')->count());
        $this->assertStringContainsString('could not be sent', session('status'));
        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => $m === 'Onboarding e-mail failed' && ! str_contains(json_encode($c), 'reset-password'))->once();
        $this->assertDatabaseHas('audit_logs', ['action' => 'RECEPTIONIST_WELCOME_EMAIL_FAILED']);
    }

    public function test_receptionist_stays_scoped_to_the_assigned_doctor_and_own_clinic(): void
    {
        [$doctor, $clinic] = $this->approvedDoctor();
        $mate = Fixtures::doctor($clinic, ['verification_status' => 'APPROVED', 'is_active' => 1]);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.receptionists.store'), $this->payload())->assertSessionHasNoErrors();
        $rec = Receptionist::where('full_name', 'Nina Desk')->firstOrFail();

        $allowed = app(\App\Services\Appointments\ReceptionistScope::class)->allowedDoctorIds($rec);
        $this->assertSame([$doctor->id], array_map('intval', $allowed));
        $this->assertNotContains($mate->id, $allowed);
    }
}

/** Fixtures::doctor() links with the column default; make the intent explicit. */
final class ClinicDoctorStatus
{
    public static function active(Clinic $clinic, $doctor): void
    {
        \App\Models\ClinicDoctor::where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)->update(['status' => 'active']);
    }
}
