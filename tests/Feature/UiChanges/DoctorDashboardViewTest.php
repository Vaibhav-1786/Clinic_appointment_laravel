<?php

namespace Tests\Feature\UiChanges;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Services\Clinics\FrontDesk;
use Illuminate\Support\Facades\Gate;
use Mockery;
use Tests\TestCase;

/**
 * Doctor dashboard markup from the real Blade view with in-memory models (no database, no HTTP).
 * Doctor access boundaries and data scoping live in the controller and are covered by DoctorDashboardAccessTest (MySQL).
 */
class DoctorDashboardViewTest extends TestCase
{
    private bool $clinicalAllowed = true;
    private bool $gateHooked = false;

    private function appt(int $id, string $time, string $status, string $mode, string $patient): Appointment
    {
        $a = (new Appointment)->forceFill(['id' => $id, 'appointment_date' => now()->toDateString(), 'appointment_time' => $time, 'status' => $status, 'consultation_mode' => $mode]);
        $a->setRelation('patient', (new Patient)->forceFill(['id' => $id, 'full_name' => $patient]));

        return $a;
    }

    private function render(array $over = [], bool $desk = false, bool $clinical = true, string $locale = 'en', string $name = 'Meera Shah'): string
    {
        app()->setLocale($locale);
        $this->clinicalAllowed = $clinical;   // one before-callback per test; it reads the flag so each render can flip it
        if (! $this->gateHooked) {
            Gate::before(fn () => $this->clinicalAllowed);
            $this->gateHooked = true;
        }
        $fd = Mockery::mock(FrontDesk::class);
        $fd->shouldReceive('isDeskDoctor')->andReturn($desk);
        app()->instance(FrontDesk::class, $fd);

        $doctor = (new Doctor)->forceFill(['id' => 2, 'full_name' => $name, 'doctor_code' => 'DOC-2']);
        $user = (new User)->forceFill(['id' => 8, 'email' => 'd@example.test', 'role' => 'doctor', 'theme_preference' => 'light']);
        $user->setRelation('doctor', $doctor);
        $this->actingAs($user);

        $data = $over + [
            'doctor' => $doctor, 'clinic' => (new Clinic)->forceFill(['id' => 1, 'name' => 'Sunrise Clinic', 'clinic_code' => 'CLN-1']),
            'today' => 0, 'todayList' => collect(), 'waitingNow' => 0, 'waitingList' => collect(), 'completedToday' => 0, 'onlineToday' => 0,
            'pendingRequests' => 0, 'unreadNotifications' => 0,
        ];

        return view('dashboards.doctor', $data)->render();
    }

    public function test_hero_shows_dr_prefix_once_and_the_two_primary_destinations(): void
    {
        $html = $this->render();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('<h1>Dr. Meera Shah</h1>', $html);
        $this->assertStringContainsString('<h1>Dr Arjun Rao</h1>', $this->render(name: 'Dr Arjun Rao'));
        $this->assertStringContainsString('>M</span>', $html);
        $this->assertStringContainsString(route('doctor.queue'), $html);
        $this->assertStringContainsString(route('doctor.appointments.index'), $html);
    }

    public function test_six_real_kpis_and_pending_requests_is_a_link_only_for_a_desk_doctor(): void
    {
        $html = $this->render(['today' => 4, 'waitingNow' => 2, 'completedToday' => 3, 'onlineToday' => 1, 'pendingRequests' => 5, 'unreadNotifications' => 7]);
        $this->assertSame(6, substr_count($html, 'class="cc-kpi-value"'));
        $this->assertStringContainsString('cc-kpi-row cc-kpi-row--6', $html);
        $this->assertStringNotContainsString(route('doctor.desk.requests.index'), $html);
        $this->assertStringContainsString(__('dashboard.handled_by_reception'), $html);

        $desk = $this->render(['pendingRequests' => 5], desk: true);
        $this->assertStringContainsString(route('doctor.desk.requests.index'), $desk);
        $this->assertStringNotContainsString(__('dashboard.handled_by_reception'), $desk);
    }

    public function test_empty_states_and_no_waiting_badge(): void
    {
        $html = $this->render();
        $this->assertStringContainsString(__('dashboard.no_today'), $html);
        $this->assertStringContainsString(__('dashboard.no_waiting'), $html);
        $this->assertStringNotContainsString('cc-card-count', $html);
    }

    public function test_schedule_table_rows_actions_and_clinical_permission(): void
    {
        $list = collect([
            $this->appt(501, '09:30:00', 'CONFIRMED', 'ONLINE', 'Patient One'),
            $this->appt(502, '10:00:00', 'CHECKED_IN', 'IN_PERSON', 'Patient Two'),
            $this->appt(503, '10:30:00', 'CONFIRMED', 'ONLINE', 'Patient Three'),
        ]);
        $list[2]->status = 'COMPLETED';   // online but no longer joinable

        $html = $this->render(['today' => 3, 'todayList' => $list, 'waitingNow' => 1, 'waitingList' => collect([$list[1]])]);
        $this->assertStringContainsString('Patient One', $html);
        $this->assertStringContainsString('<th scope="col">'.__('dashboard.col_patient').'</th>', $html);
        $this->assertStringContainsString(route('video.room', 501), $html);
        $this->assertStringNotContainsString(route('video.room', 502), $html);
        $this->assertStringNotContainsString(route('video.room', 503), $html);
        foreach ([501, 502, 503] as $id) {
            $this->assertStringContainsString(route('doctor.consultation.show', $id), $html);
            $this->assertStringContainsString(route('appointments.show', $id), $html);
        }
        $this->assertStringContainsString('cc-card-count cc-card-count--warn">1<', $html);

        // @can('clinical') denied → no consultation link, the details link stays
        $denied = $this->render(['today' => 1, 'todayList' => collect([$list[0]])], clinical: false);
        $this->assertStringNotContainsString(route('doctor.consultation.show', 501), $denied);
        $this->assertStringContainsString(route('appointments.show', 501), $denied);
    }

    public function test_every_existing_destination_is_still_linked_and_desk_block_depends_on_desk_mode(): void
    {
        $base = ['doctor.appointments.index', 'doctor.schedule.show', 'doctor.queue', 'doctor.reminders.index', 'doctor.receptionists.index', 'doctor.settings.show',
            'doctor.second-opinions.index', 'doctor.cross-clinic.index', 'doctor.voice.index', 'doctor.billing.index', 'notifications.index'];
        $html = $this->render();
        foreach ($base as $r) {
            $this->assertStringContainsString(route($r), $html, $r);
        }
        $this->assertStringNotContainsString(route('doctor.desk.queue'), $html);

        $desk = $this->render(desk: true);
        foreach (['doctor.desk.requests.index', 'doctor.desk.book.create', 'doctor.desk.queue', 'doctor.desk.waitlist.index', 'doctor.desk.billing.dashboard',
            'doctor.desk.sos.index', 'doctor.desk.holidays.index'] as $r) {
            $this->assertStringContainsString(route($r), $desk, $r);
        }
        $this->assertStringNotContainsString(route('doctor.receptionists.index'), $desk, 'assign-receptionists is for non-desk doctors only');
    }

    public function test_patient_names_are_escaped_and_hi_gu_render_without_raw_keys(): void
    {
        $evil = $this->appt(601, '09:00:00', 'CONFIRMED', 'IN_PERSON', '<img src=x onerror=alert(1)>');
        $html = $this->render(['today' => 1, 'todayList' => collect([$evil])]);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);

        foreach (['hi', 'gu'] as $loc) {
            $out = $this->render(['today' => 1, 'todayList' => collect([$evil])], locale: $loc);
            $this->assertDoesNotMatchRegularExpression('/\bdashboard\.[a-z_]+\b/', strip_tags($out), "{$loc}: raw translation key");
        }
        app()->setLocale('en');
    }
}
