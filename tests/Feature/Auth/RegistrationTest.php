<?php

namespace Tests\Feature\Auth;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function valid(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Fictional Person',
            'email' => 'fictional.person@example.test',
            'mobile' => '9000000001',
            'password' => 'Str0ng#Passw0rd',
            'password_confirmation' => 'Str0ng#Passw0rd',
        ], $override);
    }

    public function test_registration_page_renders_with_states(): void
    {
        Fixtures::location();
        $this->get(route('register'))->assertOk()->assertSee('Create your patient account')->assertSee('Test State');
    }

    public function test_patient_registers_gets_a_patient_code_and_is_logged_in(): void
    {
        [$state, $city, $area] = Fixtures::location();

        $this->post(route('register.store'), $this->valid(['dob' => '1990-05-05', 'gender' => 'Female', 'state_id' => $state->id, 'city_id' => $city->id, 'area_name' => '  Navrangpura  ']))
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'fictional.person@example.test')->firstOrFail();
        $this->assertSame('patient', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('Str0ng#Passw0rd', $user->password_hash);
        $this->assertStringStartsWith('$2y$', $user->password_hash);

        $patient = Patient::where('user_id', $user->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^PAT\d{6}$/', $patient->patient_code);
        $this->assertSame($city->id, $patient->city_id);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'REGISTER']);
    }

    public function test_public_registration_can_never_create_a_privileged_account(): void
    {
        foreach (['admin', 'doctor', 'receptionist'] as $i => $role) {
            $this->post(route('register.store'), $this->valid([
                'email' => "attacker{$i}@example.test",
                'role' => $role, 'is_active' => 1, 'user_role' => $role, 'google_id' => 'x',
            ]))->assertRedirect(route('dashboard'));

            $user = User::where('email', "attacker{$i}@example.test")->firstOrFail();
            $this->assertSame('patient', $user->role, "role '{$role}' must be ignored");
            $this->assertNull($user->google_id);
            $this->post(route('logout'));
        }
        $this->assertSame(0, User::whereIn('role', ['admin', 'doctor', 'receptionist'])->count());
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $existing = Fixtures::patient();
        $this->post(route('register.store'), $this->valid(['email' => $existing->user->email]))->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
    }

    public function test_validation_rules(): void
    {
        $this->post(route('register.store'), [])->assertSessionHasErrors(['full_name', 'email', 'mobile', 'password']);
        $this->post(route('register.store'), $this->valid(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post(route('register.store'), $this->valid(['mobile' => 'abc']))->assertSessionHasErrors('mobile');
        $this->post(route('register.store'), $this->valid(['password' => 'short1A', 'password_confirmation' => 'short1A']))->assertSessionHasErrors('password');
        $this->post(route('register.store'), $this->valid(['password' => 'alllowercase123', 'password_confirmation' => 'alllowercase123']))->assertSessionHasErrors('password');
        $this->post(route('register.store'), $this->valid(['password_confirmation' => 'Different#Pass1']))->assertSessionHasErrors('password');
        $this->post(route('register.store'), $this->valid(['dob' => '2999-01-01']))->assertSessionHasErrors('dob');
        $this->post(route('register.store'), $this->valid(['city_id' => 999999]))->assertSessionHasErrors('city_id');
        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_registration_is_atomic_when_the_patient_row_fails(): void
    {
        // An invalid state id passes no validation here on purpose is not possible; force a DB failure instead.
        \App\Models\Patient::creating(fn () => throw new \RuntimeException('simulated failure'));

        try {
            $this->withoutExceptionHandling()->post(route('register.store'), $this->valid());
            $this->fail('exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated failure', $e->getMessage());
        }
        $this->assertSame(0, User::count(), 'transaction must roll the user row back');
        \App\Models\Patient::flushEventListeners();
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('register.store'), [])->assertSessionHasErrors();
        }
        $this->post(route('register.store'), $this->valid())->assertStatus(429);
    }

    public function test_location_lookups(): void
    {
        [$state, $city, $area] = Fixtures::location();
        $this->getJson(route('locations.cities', ['state_id' => $state->id]))->assertOk()->assertJsonFragment(['id' => $city->id]);
        $this->getJson(route('locations.areas', ['city_id' => $city->id]))->assertOk()->assertJsonFragment(['id' => $area->id]);
        $this->getJson(route('locations.cities'))->assertStatus(422);
    }
}
