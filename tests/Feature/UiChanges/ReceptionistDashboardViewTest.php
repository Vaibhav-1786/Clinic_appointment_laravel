<?php

namespace Tests\Feature\UiChanges;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\User;
use Tests\TestCase;

/** Receptionist dashboard markup from the real Blade view with in-memory models (no database, no HTTP). */
class ReceptionistDashboardViewTest extends TestCase
{
    private function render(array $over = [], string $locale = 'en'): string
    {
        app()->setLocale($locale);
        $rec = (new Receptionist)->forceFill(['id' => 4, 'full_name' => 'Ravi Kumar', 'receptionist_code' => 'REC-4']);
        $user = (new User)->forceFill(['id' => 9, 'email' => 'r@example.test', 'role' => 'receptionist', 'theme_preference' => 'light']);
        $user->setRelation('receptionist', $rec);
        $this->actingAs($user);

        $data = $over + [
            'rec' => $rec, 'clinic' => (new Clinic)->forceFill(['id' => 1, 'name' => 'Sunrise Clinic', 'clinic_code' => 'CLN-1']),
            'today' => 0, 'waitlist' => 0, 'openRequests' => 0, 'todayList' => collect(), 'waitingNow' => 0, 'pendingList' => collect(),
            'doctorsToday' => collect(), 'completedToday' => 0, 'unreadNotifications' => 0,
        ];

        return view('dashboards.receptionist', $data)->render();
    }

    private function request(int $id, string $patient): AppointmentRequest
    {
        $r = (new AppointmentRequest)->forceFill(['id' => $id, 'status' => 'PENDING', 'requested_date' => '2026-03-05', 'requested_time' => '11:00:00']);
        $r->setRelation('patient', (new Patient)->forceFill(['id' => $id, 'full_name' => $patient]));
        $r->setRelation('doctor', (new Doctor)->forceFill(['id' => 2, 'full_name' => 'Dr M']));
        $r->setRelation('familyMember', null);

        return $r;
    }

    public function test_hero_kpis_and_empty_states(): void
    {
        $html = $this->render();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('Ravi Kumar', $html);
        $this->assertStringContainsString(route('receptionist.book.create'), $html);
        $this->assertStringContainsString(route('receptionist.queue'), $html);
        $this->assertSame(6, substr_count($html, 'class="cc-kpi-value"'));
        $this->assertStringContainsString(__('dashboard.no_pending'), $html);
        $this->assertStringContainsString(__('dashboard.no_today'), $html);
        $this->assertStringContainsString(__('dashboard.no_doctors_today'), $html);
        $this->assertStringNotContainsString('cc-card-count', $html);
    }

    public function test_pending_requests_show_a_review_action_a_count_badge_and_localized_dates(): void
    {
        $html = $this->render(['openRequests' => 2, 'pendingList' => collect([$this->request(71, 'Asha Patel')])]);
        $this->assertStringContainsString('Asha Patel', $html);
        $this->assertStringContainsString('Thu, 05 Mar', $html);
        $this->assertStringContainsString('cc-card-count cc-card-count--warn">2<', $html);
        $this->assertStringContainsString('btn btn-primary btn-sm" href="'.route('receptionist.requests.index'), $html);

        $hi = $this->render(['pendingList' => collect([$this->request(71, 'Asha Patel')])], 'hi');
        $this->assertStringNotContainsString('Thu, 05 Mar', $hi);
        app()->setLocale('en');
    }

    public function test_today_table_lists_patient_doctor_status_and_a_details_link(): void
    {
        $a = (new Appointment)->forceFill(['id' => 81, 'appointment_date' => now()->toDateString(), 'appointment_time' => '09:30:00', 'status' => 'CHECKED_IN', 'consultation_mode' => 'IN_PERSON']);
        $a->setRelation('patient', (new Patient)->forceFill(['id' => 1, 'full_name' => 'Patient One']));
        $a->setRelation('doctor', (new Doctor)->forceFill(['id' => 2, 'full_name' => 'Dr First']));
        $d = (new Appointment)->forceFill(['doctor_id' => 2, 'total' => 3]);
        $d->setRelation('doctor', (new Doctor)->forceFill(['id' => 2, 'full_name' => 'Dr First', 'specialization' => 'Cardiology']));

        $html = $this->render(['today' => 1, 'todayList' => collect([$a]), 'doctorsToday' => collect([$d])]);
        foreach (['Patient One', 'Dr First', 'Cardiology', '09:30'] as $s) {
            $this->assertStringContainsString($s, $html);
        }
        $this->assertStringContainsString('d-none d-md-table-cell">'.__('dashboard.col_doctor'), $html);
        $this->assertStringContainsString(route('appointments.show', 81), $html);
    }

    public function test_every_existing_destination_is_still_linked(): void
    {
        $html = $this->render();
        foreach (['receptionist.requests.index', 'receptionist.appointments.index', 'receptionist.reminders.index', 'receptionist.queue',
            'receptionist.billing.dashboard', 'receptionist.waitlist.index', 'receptionist.sos.index', 'notifications.index'] as $r) {
            $this->assertStringContainsString(route($r), $html, $r);
        }
    }

    public function test_names_are_escaped_and_hi_gu_render_without_raw_keys(): void
    {
        $html = $this->render(['pendingList' => collect([$this->request(72, '<script>alert(1)</script>')])]);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        foreach (['hi', 'gu'] as $loc) {
            $out = $this->render([], $loc);
            $this->assertDoesNotMatchRegularExpression('/\bdashboard\.[a-z_]+\b/', strip_tags($out), "{$loc}: raw translation key");
        }
        app()->setLocale('en');
    }
}
