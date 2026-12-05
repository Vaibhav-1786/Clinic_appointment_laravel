<?php

namespace Tests\Feature\Onboarding;

use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Models\User;
use App\Services\Admin\ApplicationReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActsAsRoles;
use Tests\Support\CapturesOnboardingMail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DoctorApprovalEmailTest extends TestCase
{
    use ActsAsRoles, CapturesOnboardingMail, RefreshDatabase;

    private function application(array $attrs = []): DoctorApplication
    {
        [$state, $city, $area] = Fixtures::location();

        return DoctorApplication::create(array_merge([
            'full_name' => 'Dr Mail Test', 'email' => 'drmail'.uniqid().'@example.test', 'specialization' => 'Cardiology',
            'clinic_name' => 'Mail Test Clinic', 'clinic_address' => '1 Test Street', 'clinic_state_id' => $state->id, 'clinic_city_id' => $city->id,
            'clinic_area_id' => $area->id, 'status' => DoctorApplication::STATUS_PENDING,
        ], $attrs));
    }

    private function docs(DoctorApplication $app, string $status = DoctorDocument::STATUS_VERIFIED): void
    {
        foreach (['degree_certificate', 'medical_registration_certificate', 'identity_proof'] as $type) {
            DoctorDocument::create(['application_id' => $app->id, 'doc_type' => $type, 'file_path' => 'x.pdf', 'original_name' => 'x.pdf', 'status' => $status]);
        }
    }

    public function test_approval_creates_ids_account_and_sends_one_secure_email_after_commit(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $this->docs($app);

        $res = $this->actingAs($admin)->post(route('admin.applications.approve', $app));
        $res->assertSessionHasNoErrors();

        $app->refresh();
        $doctor = Doctor::findOrFail($app->resulting_doctor_id);
        $clinic = Clinic::findOrFail($app->resulting_clinic_id);
        $this->assertMatchesRegularExpression('/^DOC-\d{6}$/', $doctor->doctor_code);
        $this->assertMatchesRegularExpression('/^CLN-\d{6}$/', $clinic->clinic_code);
        $this->assertSame('doctor', $doctor->user->role);
        $this->assertSame('APPROVED', $doctor->verification_status);
        $this->assertTrue((bool) $doctor->user->is_active);
        $this->assertDatabaseHas('clinic_doctors', ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'status' => 'active']);

        $mails = $this->sentTo($app->email);
        $this->assertCount(1, $mails);
        $body = $this->bodyOf($mails[0]);
        $this->assertStringContainsString($doctor->doctor_code, $body);
        $this->assertStringContainsString($clinic->clinic_code, $body);
        $this->assertStringContainsString('Mail Test Clinic', $body);
        $this->assertStringContainsString(route('login.show', 'doctor'), $body);
        $this->assertStringContainsString('Dr Mail Test', $body);
        $this->assertNotNull($this->setupLinkIn($body));

        // Flash data carries IDs only: no password and no token.
        $cr = session('credentials');
        $this->assertArrayNotHasKey('password', $cr);
        $this->assertStringNotContainsString($this->setupLinkIn($body)['token'], json_encode(session()->all()));
    }

    public function test_setup_link_is_valid_hashed_single_use_and_lets_the_doctor_log_in(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $this->docs($app);
        $this->actingAs($admin)->post(route('admin.applications.approve', $app));
        $app->refresh();
        $doctor = Doctor::findOrFail($app->resulting_doctor_id);
        $clinic = Clinic::findOrFail($app->resulting_clinic_id);
        $link = $this->setupLinkIn($this->bodyOf($this->sentTo($app->email)[0]));

        // Only a hash is stored; the plain token is not in the database.
        $stored = DB::table('password_setup_tokens')->where('email', $app->email)->value('token');
        $this->assertNotSame($link['token'], $stored);
        $this->assertStringNotContainsString($link['token'], $stored);

        $this->freshRequest(true);
        $this->get($link['url'])->assertOk();
        $new = 'N3w-Strong#Pass99';
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => $new, 'password_confirmation' => $new])
            ->assertRedirect(route('login.show', 'doctor'));
        $hash = User::findOrFail($doctor->user_id)->password_hash;
        $this->assertNotSame($new, $hash);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($new, $hash));
        $this->assertSame('doctor', app(\App\Services\Auth\LoginService::class)->attemptDoctor($doctor->doctor_code, $clinic->clinic_code, $new)->role);

        // Used link cannot be reused.
        $this->freshRequest(true);
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => 'An0ther-Strong#Pw1', 'password_confirmation' => 'An0ther-Strong#Pw1'])->assertSessionHasErrors('email');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($new, User::findOrFail($doctor->user_id)->password_hash));
        $this->assertSame(0, DB::table('password_setup_tokens')->where('email', $app->email)->count());
    }

    public function test_expired_setup_link_is_rejected(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $this->docs($app);
        $this->actingAs($admin)->post(route('admin.applications.approve', $app));
        $link = $this->setupLinkIn($this->bodyOf($this->sentTo($app->email)[0]));

        $this->travel(config('auth.passwords.onboarding.expire') + 1)->minutes();
        $this->freshRequest(true);
        $this->post(route('password.update'), ['token' => $link['token'], 'email' => $link['email'], 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertSessionHasErrors('email');
    }

    public function test_an_ordinary_forgot_password_token_cannot_borrow_the_longer_onboarding_lifetime(): void
    {
        $user = Fixtures::user('doctor');
        $token = \Illuminate\Support\Facades\Password::broker('users')->createToken($user);
        $this->travel(61)->minutes();
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertSessionHasErrors('email');
    }

    public function test_existing_doctor_account_without_profile_is_reused_and_password_untouched(): void
    {
        $admin = Fixtures::user('admin');
        $existing = Fixtures::user('doctor');
        $before = $existing->password_hash;
        $app = $this->application(['email' => $existing->email]);
        $this->docs($app);

        $result = app(ApplicationReviewService::class)->approve($app, $admin);

        $this->assertSame($existing->id, (int) $result['doctor']->user_id);
        $this->assertSame(1, User::where('email', $existing->email)->count());
        $this->assertSame($before, $existing->fresh()->password_hash);
        $mails = $this->sentTo($existing->email);
        $this->assertCount(1, $mails);
        $body = $this->bodyOf($mails[0]);
        $this->assertNull($this->setupLinkIn($body), 'an existing account must not receive a setup link');
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
        $this->assertStringContainsString($result['doctor']->doctor_code, $body);
    }

    public function test_existing_approved_doctor_profile_joins_a_second_clinic_without_a_second_user(): void
    {
        $admin = Fixtures::user('admin');
        $first = Fixtures::clinic();
        $doctor = Fixtures::doctor($first, ['verification_status' => 'APPROVED', 'is_active' => 1]);
        $second = Fixtures::clinic();
        $before = $doctor->user->password_hash;
        $app = $this->application(['email' => $doctor->user->email, 'existing_clinic_id' => $second->id]);
        $this->docs($app);

        $result = app(ApplicationReviewService::class)->approve($app, $admin);

        $this->assertSame($doctor->id, $result['doctor']->id);
        $this->assertSame(1, Doctor::where('user_id', $doctor->user_id)->count());
        $this->assertDatabaseHas('clinic_doctors', ['clinic_id' => $second->id, 'doctor_id' => $doctor->id]);
        $this->assertSame($before, $doctor->user->fresh()->password_hash);
    }

    #[DataProvider('nonDoctorRoles')]
    public function test_existing_non_doctor_account_is_never_converted(string $role): void
    {
        $admin = Fixtures::user('admin');
        $other = Fixtures::user($role);
        $app = $this->application(['email' => $other->email]);
        $this->docs($app);
        $clinicsBefore = Clinic::count();

        try {
            app(ApplicationReviewService::class)->approve($app, $admin);
            $this->fail('approval should have been refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        $this->assertSame($role, $other->fresh()->role);
        $this->assertSame(0, Doctor::where('user_id', $other->id)->count());
        $this->assertSame($clinicsBefore, Clinic::count(), 'the whole approval must roll back');
        $this->assertSame(DoctorApplication::STATUS_PENDING, $app->fresh()->status);
        $this->assertSame([], $this->sentMail());
    }

    public static function nonDoctorRoles(): array
    {
        return ['patient' => ['patient'], 'receptionist' => ['receptionist'], 'admin' => ['admin']];
    }

    public function test_missing_or_unverified_documents_block_approval_and_send_nothing(): void
    {
        $admin = Fixtures::user('admin');
        $missing = $this->application();
        $unverified = $this->application();
        $this->docs($unverified, DoctorDocument::STATUS_PENDING);

        foreach ([$missing, $unverified] as $app) {
            try {
                app(ApplicationReviewService::class)->approve($app, $admin);
                $this->fail('expected refusal');
            } catch (ValidationException) {
            }
        }
        $this->assertSame([], $this->sentMail());
    }

    public function test_duplicate_clinic_doctor_link_is_refused_and_sends_nothing(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic, ['verification_status' => 'APPROVED', 'is_active' => 1]);
        $app = $this->application(['email' => $doctor->user->email, 'existing_clinic_id' => $clinic->id]);
        $this->docs($app);

        try {
            app(ApplicationReviewService::class)->approve($app, $admin);
            $this->fail('expected refusal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('clinic', $e->errors());
        }
        $this->assertSame(1, ClinicDoctor::where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)->count());
        $this->assertSame([], $this->sentMail());
    }

    public function test_non_admin_users_cannot_approve(): void
    {
        $app = $this->application();
        $this->docs($app);
        $clinic = Fixtures::clinic();

        $this->asPatient(Fixtures::patient())->post(route('admin.applications.approve', $app))->assertForbidden();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->post(route('admin.applications.approve', $app))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->post(route('admin.applications.approve', $app))->assertForbidden();
        $this->assertSame(DoctorApplication::STATUS_PENDING, $app->fresh()->status);
        $this->assertSame([], $this->sentMail());
    }

    public function test_email_failure_does_not_roll_back_the_approval_and_logs_no_secret(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $this->docs($app);
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('smtp down for '.$app->email));
        Log::spy();

        $result = app(ApplicationReviewService::class)->approve($app, $admin);

        $this->assertSame(DoctorApplication::STATUS_APPROVED, $app->fresh()->status);
        $this->assertDatabaseHas('doctors', ['id' => $result['doctor']->id]);
        $this->assertSame('failed', $result['onboarding_email']['status']);
        Log::shouldHaveReceived('error')->withArgs(function ($message, $context = []) use ($app) {
            $flat = $message.json_encode($context);

            return $message === 'Onboarding e-mail failed' && ! str_contains($flat, 'reset-password') && ! str_contains($flat, $app->email) && ! str_contains($flat, 'smtp down');
        })->once();
        $this->assertDatabaseHas('audit_logs', ['action' => 'DOCTOR_APPROVAL_EMAIL_FAILED']);
    }

    public function test_nested_transactions_mail_only_after_the_outermost_commit(): void
    {
        $admin = Fixtures::user('admin');

        // Outer transaction that rolls back after approve() succeeded -> no e-mail, no data.
        $a = $this->application();
        $this->docs($a);
        try {
            DB::transaction(function () use ($a, $admin) {
                app(ApplicationReviewService::class)->approve($a, $admin);
                $this->assertSame([], $this->sentMail(), 'nothing may be sent while the outer transaction is open');
                throw new \RuntimeException('outer failure');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->sentMail());
        $this->assertSame(DoctorApplication::STATUS_PENDING, $a->fresh()->status);

        // Outer transaction that commits -> exactly one e-mail, sent after the commit.
        $b = $this->application();
        $this->docs($b);
        DB::transaction(function () use ($b, $admin) {
            app(ApplicationReviewService::class)->approve($b, $admin);
            $this->assertSame([], $this->sentMail());
        });
        $this->assertCount(1, $this->sentTo($b->email));
    }

    public function test_admin_onboarding_form_sends_exactly_one_email(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = Fixtures::user('admin');
        [$state, $city, $area] = Fixtures::location();
        $pdf = fn ($n) => \Illuminate\Http\UploadedFile::fake()->create($n.'.pdf', 20, 'application/pdf');

        $this->actingAs($admin)->post(route('admin.doctors.store'), [
            'first_name' => 'Ravi', 'last_name' => 'Shah', 'dob' => '1985-04-02', 'gender' => 'Male', 'mobile' => '9876543210',
            'email' => 'ravi.doc@example.test', 'address' => '1 Main Rd', 'state_id' => $state->id, 'city_id' => $city->id,
            'specialization' => 'ENT', 'qualification' => 'MS', 'registration_number' => 'REG777', 'registration_authority' => 'State Council', 'experience_years' => 4,
            'degree_certificate' => $pdf('d'), 'medical_registration_certificate' => $pdf('m'), 'identity_proof' => $pdf('i'), 'documents_verified' => '1',
            'clinic_mode' => 'new', 'clinic_name' => 'Ravi ENT', 'org_type' => 'clinic', 'clinic_state_id' => $state->id, 'clinic_city_id' => $city->id, 'clinic_area_name' => 'Satellite',
            'clinic_address' => '2 Hospital Rd', 'clinic_phone' => '0791234567',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertCount(1, $this->sentTo('ravi.doc@example.test'));
    }

    public function test_generated_ids_are_sequential_and_never_repeat(): void
    {
        $ids = app(\App\Services\Identity\CredentialGenerator::class);
        $seen = [];
        for ($i = 0; $i < 5; $i++) {
            $c = $ids->doctorCode();
            Doctor::create(['user_id' => Fixtures::user('doctor')->id, 'doctor_code' => $c, 'full_name' => 'D'.$i]);
            $seen[] = $c;
        }
        $this->assertSame(5, count(array_unique($seen)));
        $this->assertSame('DOC-000001', $seen[0]);
        $this->assertSame('DOC-000005', $seen[4]);
        // Counter stays ahead even if a code was handed out but its transaction rolled back elsewhere: unique index still protects.
        $this->assertSame('DOC-000006', $ids->doctorCode());
    }
}
