<?php

namespace Tests\Feature\UiChanges;

use App\Models\Patient;
use App\Services\Appointments\ClinicTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Receptionist dashboard: role boundary and clinic scoping. Needs the MySQL test database. */
class ReceptionistDashboardAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function named(string $name): Patient
    {
        $p = Fixtures::patient();
        $p->forceFill(['full_name' => $name])->save();

        return $p;
    }

    public function test_guests_go_to_login_and_patients_and_doctors_are_forbidden(): void
    {
        $this->get(route('receptionist.dashboard'))->assertRedirectContains('/login');

        $clinic = Fixtures::clinic();
        $this->asPatient(Fixtures::patient())->get(route('receptionist.dashboard'))->assertForbidden();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('receptionist.dashboard'))->assertForbidden();
    }

    public function test_only_this_clinics_appointments_are_listed_and_counted(): void
    {
        $today = ClinicTime::today()->toDateString();
        $mine = Fixtures::clinic();
        $other = Fixtures::clinic();
        $rec = Fixtures::receptionist($mine);

        Fixtures::appointment($this->named('Our Patient'), Fixtures::doctor($mine), $mine, $today, '09:00:00', 'CONFIRMED');
        Fixtures::appointment($this->named('Waiting Ours'), Fixtures::doctor($mine), $mine, $today, '09:30:00', 'CHECKED_IN');
        Fixtures::appointment($this->named('Foreign Patient'), Fixtures::doctor($other), $other, $today, '10:00:00', 'CONFIRMED');
        Fixtures::appointment($this->named('Cancelled Ours'), Fixtures::doctor($mine), $mine, $today, '10:30:00', 'CANCELLED');

        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))
            ->assertOk()->assertSee('Our Patient')->assertSee('Waiting Ours')
            ->assertDontSee('Foreign Patient')->assertDontSee('Cancelled Ours')
            ->assertViewHas('today', 2)->assertViewHas('waitingNow', 1);
    }

    public function test_the_dashboard_entry_point_sends_a_receptionist_to_their_own_dashboard(): void
    {
        $clinic = Fixtures::clinic();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('dashboard'))->assertRedirect(route('receptionist.dashboard'));
    }
}
