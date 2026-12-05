<?php

namespace Tests\Feature\UiChanges;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Services\Appointments\ClinicTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Patient dashboard: who may open it, and that the "next appointment" panel, the visit lists and the clinic list only
 * ever contain this patient's own data. Needs the MySQL test database (see the PowerShell commands in the Stage 3a report).
 */
class PatientDashboardAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function inDays(int $n): string
    {
        return ClinicTime::today()->addDays($n)->toDateString();
    }

    private function online(Appointment $a): Appointment
    {
        $a->forceFill(['consultation_mode' => 'ONLINE'])->save();

        return $a->refresh();
    }

    public function test_guests_are_sent_to_login_and_other_roles_are_forbidden(): void
    {
        $this->get(route('patient.dashboard'))->assertRedirectContains('/login');

        $clinic = Fixtures::clinic();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('patient.dashboard'))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('patient.dashboard'))->assertForbidden();
        // A bare actingAs() carries no role-scoped session cookie, so under the patient URL it is treated as signed out
        // (IndependentSessionsTest covers that design). Either way no patient page is served to an admin.
        $this->actingAs(Fixtures::user('admin'))->get(route('patient.dashboard'))->assertRedirectContains('/login');
    }

    public function test_the_dashboard_entry_point_sends_a_patient_to_their_own_dashboard(): void
    {
        $this->asPatient(Fixtures::patient())->get(route('dashboard'))->assertRedirect(route('patient.dashboard'));
    }

    public function test_next_appointment_panel_never_shows_another_patients_visit(): void
    {
        $clinic = Fixtures::clinic();
        $mine = Fixtures::patient();
        $other = Fixtures::patient();
        $myDoctor = Fixtures::doctor($clinic, ['full_name' => 'Dr Mine Visible']);
        $otherDoctor = Fixtures::doctor($clinic, ['full_name' => 'Dr Intruder Hidden']);

        $later = Fixtures::appointment($mine, $myDoctor, $clinic, $this->inDays(5), '11:00:00');
        $soonest = Fixtures::appointment($mine, $myDoctor, $clinic, $this->inDays(2), '09:30:00');
        $theirs = $this->online(Fixtures::appointment($other, $otherDoctor, $clinic, $this->inDays(1), '08:00:00'));   // sooner than mine, but not mine

        $res = $this->asPatient($mine)->get(route('patient.dashboard'))->assertOk();
        $res->assertViewHas('nextAppointments', fn ($c) => $c->pluck('id')->all() === [$soonest->id, $later->id]);
        $res->assertSee('Dr Mine Visible')->assertSee(route('appointments.show', $soonest), false)->assertSee(route('appointments.show', $later), false);
        $res->assertDontSee('Dr Intruder Hidden');
        $res->assertDontSee(route('appointments.show', $theirs), false);
        $res->assertDontSee(route('video.room', $theirs), false);

        // and the other patient sees only theirs
        $this->asPatient($other)->get(route('patient.dashboard'))->assertOk()
            ->assertViewHas('nextAppointments', fn ($c) => $c->pluck('id')->all() === [$theirs->id])
            ->assertDontSee('Dr Mine Visible');
    }

    public function test_only_active_future_visits_reach_the_panel(): void
    {
        $clinic = Fixtures::clinic();
        $p = Fixtures::patient();
        $d = Fixtures::doctor($clinic);
        $active = Fixtures::appointment($p, $d, $clinic, $this->inDays(3), '10:00:00', 'CONFIRMED');
        Fixtures::appointment($p, $d, $clinic, $this->inDays(4), '10:00:00', 'CANCELLED');
        Fixtures::appointment($p, $d, $clinic, $this->inDays(-3), '10:00:00', 'CONFIRMED');   // already past
        Fixtures::appointment($p, $d, $clinic, $this->inDays(6), '10:00:00', 'COMPLETED');

        $this->asPatient($p)->get(route('patient.dashboard'))->assertOk()
            ->assertViewHas('nextAppointments', fn ($c) => $c->pluck('id')->all() === [$active->id])
            ->assertViewHas('upcoming', 1);
    }

    public function test_join_video_is_offered_for_my_online_visit_only(): void
    {
        $clinic = Fixtures::clinic();
        $mine = Fixtures::patient();
        $d = Fixtures::doctor($clinic);
        $online = $this->online(Fixtures::appointment($mine, $d, $clinic, $this->inDays(1), '09:00:00'));
        $inPerson = Fixtures::appointment($mine, $d, $clinic, $this->inDays(2), '09:00:00');

        $this->asPatient($mine)->get(route('patient.dashboard'))->assertOk()
            ->assertSee(route('video.room', $online), false)
            ->assertDontSee(route('video.room', $inPerson), false);
    }

    public function test_clinics_near_you_lists_only_approved_active_clinics_and_never_an_empty_location(): void
    {
        $shown = Fixtures::clinic(['name' => 'Approved Visible Clinic', 'address' => '12 Station Road']);
        $shown->forceFill(['status' => 'active', 'approval_status' => 'APPROVED'])->save();
        $hidden = Fixtures::clinic(['name' => 'Pending Hidden Clinic']);
        $hidden->forceFill(['status' => 'active', 'approval_status' => 'PENDING'])->save();

        // A patient's saved city is the default location scope: the patient lives where the approved clinic is.
        $res = $this->asPatient(Fixtures::livesWhereClinicIs(Fixtures::patient(), $shown))->get(route('patient.dashboard'))->assertOk();
        $res->assertSee('Approved Visible Clinic')->assertSee(route('clinics.show', $shown->id), false);
        $res->assertDontSee('Pending Hidden Clinic');
        $res->assertDontSee('<i class="bi bi-geo-alt" aria-hidden="true"></i></span>', false);   // no icon with empty text
    }

    public function test_the_dashboard_contains_no_open_kpis_and_keeps_token_and_records_reachable(): void
    {
        $html = $this->asPatient(Fixtures::patient())->get(route('patient.dashboard'))->assertOk()
            ->assertSee(route('patient.queue'), false)->assertSee(route('patient.records.index'), false)->getContent();

        $this->assertDoesNotMatchRegularExpression('/cc-kpi-value">\s*Open\s*</', $html);
        $this->assertSame(3, substr_count($html, 'class="cc-kpi-value"'));
    }
}
