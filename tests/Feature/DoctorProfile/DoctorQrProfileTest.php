<?php

namespace Tests\Feature\DoctorProfile;

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorQrProfile;
use App\Services\Doctor\DoctorQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DoctorQrProfileTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function svc(): DoctorQrService
    {
        return app(DoctorQrService::class);
    }

    public function test_every_new_eligible_doctor_gets_exactly_one_valid_qr_profile(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $rows = DoctorQrProfile::where('doctor_id', $d->id)->get();
        $this->assertCount(1, $rows);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $rows[0]->public_token);
        $this->assertTrue($rows[0]->is_active);
        $this->assertSame($rows[0]->id, $this->svc()->ensure($d)->id, 'ensure() is idempotent');
        $this->assertSame(1, DoctorQrProfile::where('doctor_id', $d->id)->count());
        $other = Fixtures::doctor($clinic);
        $this->assertNotSame($rows[0]->public_token, DoctorQrProfile::where('doctor_id', $other->id)->value('public_token'));
    }

    public function test_an_inactive_doctor_or_account_gets_no_qr_and_the_backfill_fills_the_gaps(): void
    {
        $inactive = Fixtures::doctor(null, ['is_active' => 0]);
        $this->assertNull($this->svc()->ensure($inactive));
        $d = Fixtures::doctor(Fixtures::clinic());
        DoctorQrProfile::where('doctor_id', $d->id)->delete();
        $this->assertSame(1, $this->svc()->backfill());
        $this->assertSame(0, $this->svc()->backfill(), 'idempotent');
        $this->artisan('doctors:ensure-qr')->assertSuccessful();
        $this->assertSame(0, DoctorQrProfile::where('doctor_id', $inactive->id)->count());
    }

    public function test_the_doctor_page_shows_a_scannable_qr_with_the_public_url_and_downloads_it(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $r = $this->asDoctor($d, $clinic)->get(route('doctor.qr.show'))->assertOk()->assertSee('<svg', false)->assertSee('/d/'.$token, false);
        $r->assertDontSee('/doctor/_/d/', false);   // never a role-scoped session path inside the code
        $img = $this->asDoctor($d, $clinic)->get(route('doctor.qr.image', ['download' => 1]))->assertOk();
        $this->assertStringContainsString('image/svg+xml', $img->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $img->headers->get('Content-Disposition'));
        $this->assertStringContainsString('<svg', $img->getContent());
        $this->assertStringNotContainsString('attachment', (string) $this->asDoctor($d, $clinic)->get(route('doctor.qr.image'))->headers->get('Content-Disposition'));
    }

    public function test_the_public_profile_resolves_to_the_right_doctor_and_exposes_only_public_data(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic, ['full_name' => 'Asha Rao', 'specialization' => 'Cardiology', 'mobile' => '9876500000', 'registration_number' => 'REG-SECRET-1', 'address' => '12 Hidden Street', 'dob' => '1980-02-03']);
        $other = Fixtures::doctor($clinic, ['full_name' => 'Other Person']);
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $html = $this->get('/d/'.$token)->assertOk()->assertSee('Dr. Asha Rao')->assertSee('Cardiology')->assertSee($clinic->name)->assertDontSee('Other Person')->getContent();
        foreach ([$d->user->email, '9876500000', 'REG-SECRET-1', '12 Hidden Street', '1980-02-03', $d->doctor_code, $d->user->phone] as $private) {
            $this->assertStringNotContainsString((string) $private, $html);
        }
        $this->assertStringNotContainsString($token, $html, 'the token is not echoed back into the page');
    }

    public function test_unknown_malformed_disabled_inactive_and_clinicless_profiles_are_all_the_same_404(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $qr = DoctorQrProfile::where('doctor_id', $d->id)->firstOrFail();
        $this->get('/d/'.str_repeat('0', 48))->assertNotFound();
        $this->get('/d/short')->assertNotFound();
        $this->get('/d/'.strtoupper($qr->public_token))->assertNotFound();
        $this->get('/d/'.$qr->public_token)->assertOk();

        $qr->forceFill(['is_active' => 0])->save();
        $this->get('/d/'.$qr->public_token)->assertNotFound();
        $qr->forceFill(['is_active' => 1])->save();
        $this->get('/d/'.$qr->public_token)->assertOk();

        $d->forceFill(['is_active' => 0])->save();
        $this->get('/d/'.$qr->public_token)->assertNotFound();
        $d->forceFill(['is_active' => 1])->save();

        DB::table('clinic_doctors')->where('doctor_id', $d->id)->update(['status' => 'inactive']);
        $this->get('/d/'.$qr->public_token)->assertNotFound();
        DB::table('clinic_doctors')->where('doctor_id', $d->id)->update(['status' => 'active']);
        Clinic::whereKey($clinic->id)->update(['status' => 'inactive']);
        $this->get('/d/'.$qr->public_token)->assertNotFound();
    }

    public function test_the_qr_stays_valid_after_the_profile_is_edited(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic, ['full_name' => 'Before Name']);
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $d->forceFill(['full_name' => 'After Name', 'specialization' => 'Dermatology'])->save();
        $this->assertSame($token, DoctorQrProfile::where('doctor_id', $d->id)->value('public_token'));
        $this->get('/d/'.$token)->assertOk()->assertSee('Dr. After Name')->assertSee('Dermatology');
    }

    public function test_only_the_owner_regenerates_toggles_and_the_old_link_dies(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $intruder = Fixtures::doctor($clinic);
        $old = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');

        $this->asDoctor($d, $clinic)->post(route('doctor.qr.regenerate'))->assertRedirect(route('doctor.qr.show'));
        $new = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $this->assertNotSame($old, $new);
        $this->assertSame(1, DoctorQrProfile::where('doctor_id', $d->id)->value('regenerated_count'));
        $this->get('/d/'.$old)->assertNotFound();
        $this->get('/d/'.$new)->assertOk();
        $this->assertTrue(AuditLog::where('action', 'DOCTOR_QR_REGENERATED')->where('description', "doctor=#{$d->id}")->exists());

        // the intruder's own request only ever touches the intruder's own row (no id is accepted anywhere)
        $this->asDoctor($intruder, $clinic)->post(route('doctor.qr.regenerate'))->assertRedirect();
        $this->assertSame($new, DoctorQrProfile::where('doctor_id', $d->id)->value('public_token'));

        $this->asDoctor($d, $clinic)->post(route('doctor.qr.toggle'), ['active' => 0])->assertRedirect();
        $this->get('/d/'.$new)->assertNotFound();
        $this->asDoctor($d, $clinic)->get(route('doctor.qr.show'))->assertOk()->assertSee('Off');
        $this->asDoctor($d, $clinic)->post(route('doctor.qr.toggle'), ['active' => 1])->assertRedirect();
        $this->get('/d/'.$new)->assertOk();
    }

    public function test_other_roles_and_guests_cannot_reach_the_doctor_qr_screens_and_writes_need_csrf_session(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $this->get(route('doctor.qr.show'))->assertRedirect();
        $this->asPatient($patient)->get(route('doctor.qr.show'))->assertForbidden();
        $this->asPatient($patient)->post(route('doctor.qr.regenerate'))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('doctor.qr.image'))->assertForbidden();
    }

    public function test_the_service_refuses_a_non_owner(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $other = Fixtures::doctor($clinic);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->svc()->regenerate($d, $other->user);
    }

    public function test_a_deleted_doctor_cascades_the_qr_row_and_the_link_is_gone(): void
    {
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        DB::table('clinic_doctors')->where('doctor_id', $d->id)->delete();
        Doctor::whereKey($d->id)->delete();
        $this->assertSame(0, DoctorQrProfile::where('doctor_id', $d->id)->count());
        $this->get('/d/'.$token)->assertNotFound();
    }

    public function test_the_configured_public_base_url_is_used_inside_the_code(): void
    {
        config(['clinicconnect.public_base_url' => 'https://Clinic.Example.org/']);
        $d = Fixtures::doctor(Fixtures::clinic());
        $qr = DoctorQrProfile::where('doctor_id', $d->id)->firstOrFail();
        $this->assertSame('https://clinic.example.org/d/'.$qr->public_token, $this->svc()->publicUrl($qr));
    }

    public function test_a_spoofed_host_header_never_reaches_the_qr_code(): void
    {
        config(['clinicconnect.public_base_url' => 'https://clinic.example.org']);
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $token = DoctorQrProfile::where('doctor_id', $d->id)->value('public_token');
        $r = $this->asDoctor($d, $clinic)->withHeaders(['Host' => 'evil.test', 'X-Forwarded-Host' => 'evil.test'])->get(route('doctor.qr.show'))->assertOk();
        $r->assertSee('https://clinic.example.org/d/'.$token, false)->assertDontSee('evil.test', false);
        $this->assertStringNotContainsString('evil.test', $this->asDoctor($d, $clinic)->withHeaders(['Host' => 'evil.test'])->get(route('doctor.qr.image'))->getContent());
    }

    /** @dataProvider */
    public static function invalidBases(): array
    {
        return [['javascript:alert(1)'], ['ftp://clinic.example.org'], ['https://user:pw@clinic.example.org'], ['https://clinic.example.org/app'], ['https://clinic.example.org?x=1'],
            ['https://clinic.example.org#f'], ['https://'], ['clinic.example.org'], ['https://bad host.example.org'], ['https://exa_mple.org'], ['https://clinic.example.org:99999'],
            ["https://clinic.example.org\n.evil.test"], ['//evil.test']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBases')]
    public function test_an_invalid_public_base_url_fails_closed(string $bad): void
    {
        config(['clinicconnect.public_base_url' => $bad, 'app.url' => $bad]);
        $this->assertNull($this->svc()->baseUrl(), $bad);
        $clinic = Fixtures::clinic();
        $d = Fixtures::doctor($clinic);
        $qr = DoctorQrProfile::where('doctor_id', $d->id)->firstOrFail();
        $this->assertNull($this->svc()->publicUrl($qr));
        $this->assertNull($this->svc()->svg($qr));
        $this->asDoctor($d, $clinic)->get(route('doctor.qr.show'))->assertOk()->assertSee('PUBLIC_BASE_URL')->assertDontSee('<svg role="img"', false);
        $this->asDoctor($d, $clinic)->get(route('doctor.qr.image'))->assertStatus(503);
    }

    public function test_production_requires_https_and_a_public_host_but_local_allows_http(): void
    {
        config(['clinicconnect.public_base_url' => 'http://clinic.example.org']);
        $this->assertSame('http://clinic.example.org', $this->svc()->baseUrl(), 'testing env');
        $this->app['env'] = 'production';
        foreach (['http://clinic.example.org', 'https://localhost', 'https://127.0.0.1', 'https://192.168.1.5', 'https://intranet'] as $bad) {
            config(['clinicconnect.public_base_url' => $bad]);
            $this->assertNull($this->svc()->baseUrl(), $bad);
        }
        config(['clinicconnect.public_base_url' => 'https://clinic.example.org:8443']);
        $this->assertSame('https://clinic.example.org:8443', $this->svc()->baseUrl());
        config(['clinicconnect.public_base_url' => '']);
        config(['app.url' => 'https://app.example.org']);
        $this->assertSame('https://app.example.org', $this->svc()->baseUrl(), 'APP_URL is the fallback');
        $this->app['env'] = 'testing';
    }

    public function test_the_token_is_never_serialised_with_the_model(): void
    {
        $d = Fixtures::doctor(Fixtures::clinic());
        $this->assertArrayNotHasKey('public_token', DoctorQrProfile::where('doctor_id', $d->id)->firstOrFail()->toArray());
    }
}
