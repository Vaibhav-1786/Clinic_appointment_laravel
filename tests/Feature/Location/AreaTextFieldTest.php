<?php

namespace Tests\Feature\Location;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Area is free text (area_name / clinic_area_name); legacy area_id rows keep working. */
class AreaTextFieldTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function registration(array $o = []): array
    {
        return array_merge(['full_name' => 'Area Person', 'email' => 'area.person@example.test', 'mobile' => '9000000002',
            'password' => 'Str0ng#Passw0rd', 'password_confirmation' => 'Str0ng#Passw0rd'], $o);
    }

    public function test_registration_saves_trimmed_free_text_area_without_an_areas_row(): void
    {
        [$state, $city] = Fixtures::location();
        $this->post(route('register.store'), $this->registration(['state_id' => $state->id, 'city_id' => $city->id, 'area_name' => "  Nava   Vadaj \n"]))->assertRedirect(route('dashboard'));

        $p = Patient::firstOrFail();
        $this->assertSame('Nava Vadaj', $p->area_name);
        $this->assertNull($p->area_id);
    }

    public function test_registration_rejects_a_city_outside_the_state_and_overlong_area(): void
    {
        [$s1] = Fixtures::location();
        [, $c2] = Fixtures::location();

        $this->post(route('register.store'), $this->registration(['state_id' => $s1->id, 'city_id' => $c2->id]))->assertSessionHasErrors('city_id');
        $this->post(route('register.store'), $this->registration(['city_id' => $c2->id]))->assertSessionHasErrors('city_id');   // city without state
        $this->post(route('register.store'), $this->registration(['area_name' => str_repeat('x', 151)]))->assertSessionHasErrors('area_name');
        $this->assertSame(0, Patient::count());
    }

    public function test_register_form_has_a_text_area_and_no_area_select(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('name="area_name"', false)->assertDontSee('name="area_id"', false);
    }

    public function test_legacy_clinic_shows_and_filters_by_its_old_area_but_text_wins_when_present(): void
    {
        [$s, $c, $a] = Fixtures::location();
        $legacy = Clinic::create(['name' => 'Legacy Clinic', 'clinic_code' => 'CLN-LEG1', 'state_id' => $s->id, 'city_id' => $c->id, 'area_id' => $a->id]);
        $text = Clinic::create(['name' => 'Text Clinic', 'clinic_code' => 'CLN-TXT1', 'state_id' => $s->id, 'city_id' => $c->id, 'area_name' => 'Bodakdev']);

        $this->assertSame($a->name, $legacy->load('area')->area_label);
        $this->assertSame('Bodakdev', $text->area_label);
        $text->area_id = $a->id;
        $this->assertSame('Bodakdev', $text->load('area')->area_label, 'area_name is shown first');

        $names = fn ($q) => $this->get(route('clinics.index', $q))->viewData('clinics')->pluck('name')->sort()->values()->all();
        $this->assertSame(['Text Clinic'], $names(['area_name' => 'bodak']));
        $this->assertSame(['Legacy Clinic'], $names(['area_name' => $a->name]));
        $this->assertSame([], $names(['area_name' => '%']), 'wildcards are escaped');

        $this->get(route('clinics.show', $text))->assertOk()->assertSee('Bodakdev');
        $this->get(route('clinics.show', $legacy))->assertOk()->assertSee($a->name);
    }

    private function adminPayload(array $o = []): array
    {
        [$state, $city] = Fixtures::location();
        $pdf = fn ($n) => UploadedFile::fake()->create($n.'.pdf', 20, 'application/pdf');

        return array_merge([
            'first_name' => 'Meera', 'last_name' => 'Joshi', 'dob' => '1985-04-02', 'gender' => 'Female', 'mobile' => '9876543210',
            'email' => 'meera.doc@example.test', 'address' => '1 Main Rd', 'state_id' => $state->id, 'city_id' => $city->id, 'area_name' => 'Navrangpura',
            'specialization' => 'ENT', 'qualification' => 'MS', 'registration_number' => 'REG900', 'registration_authority' => 'State Council', 'experience_years' => 4,
            'degree_certificate' => $pdf('d'), 'medical_registration_certificate' => $pdf('m'), 'identity_proof' => $pdf('i'), 'documents_verified' => '1',
            'clinic_mode' => 'new', 'clinic_name' => 'Meera ENT', 'org_type' => 'clinic', 'clinic_state_id' => $state->id, 'clinic_city_id' => $city->id,
            'clinic_area_name' => 'Satellite', 'clinic_address' => '2 Hospital Rd', 'clinic_phone' => '0791234567',
        ], $o);
    }

    public function test_admin_creates_doctor_and_new_clinic_with_text_areas_and_no_areas_row(): void
    {
        Storage::fake('local');
        $this->actingAs(Fixtures::user('admin'))->post(route('admin.doctors.store'), $this->adminPayload())->assertSessionHasNoErrors()->assertRedirect();

        $clinic = Clinic::where('name', 'Meera ENT')->firstOrFail();
        $this->assertSame('Satellite', $clinic->area_name);
        $this->assertNull($clinic->area_id);
        $this->assertSame('Navrangpura', Doctor::where('full_name', 'Meera Joshi')->firstOrFail()->area_name);
        $this->assertDatabaseHas('doctor_applications', ['email' => 'meera.doc@example.test', 'area_name' => 'Navrangpura', 'clinic_area_name' => 'Satellite']);
    }

    public function test_new_clinic_requires_an_area_but_doctor_area_and_existing_clinic_do_not(): void
    {
        Storage::fake('local');
        $admin = Fixtures::user('admin');

        $this->actingAs($admin)->post(route('admin.doctors.store'), $this->adminPayload(['clinic_area_name' => '']))->assertSessionHasErrors('clinic_area_name');
        $this->actingAs($admin)->post(route('admin.doctors.store'), $this->adminPayload(['area_name' => '', 'email' => 'noarea.doc@example.test']))->assertSessionHasNoErrors();
        $this->assertNull(Doctor::where('full_name', 'Meera Joshi')->firstOrFail()->area_name);

        $this->actingAs($admin)->post(route('admin.doctors.store'), $this->adminPayload(['clinic_area_name' => str_repeat('x', 151), 'email' => 'long.doc@example.test']))->assertSessionHasErrors('clinic_area_name');
    }
}
