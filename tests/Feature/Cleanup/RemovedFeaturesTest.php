<?php

namespace Tests\Feature\Cleanup;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Feedback Management, Medicine Reminders, No-show Risk Prediction, Recurring Appointments, Lab Management, Vaccination Management,
 * Patient Triage and Appointment Forecasting are gone - and the features that share code with them still work.
 */
class RemovedFeaturesTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const CLASSES = [
        'App\Models\Feedback', 'App\Models\MedicineReminderLog', 'App\Models\MedicineReminderSchedule', 'App\Models\NoShowRiskSnapshot',
        'App\Models\RecurringAppointmentPlan', 'App\Models\RecurringAppointmentOccurrence', 'App\Models\LabOrder', 'App\Models\LabReport', 'App\Models\LabTest',
        'App\Models\Vaccination', 'App\Models\PatientTriage', 'App\Models\AppointmentForecast',
        'App\Http\Controllers\PatientExtras\MedicineReminderController', 'App\Services\PatientExtras\MedicineReminderService', 'App\Console\Commands\RunMedicineReminders',
        'App\Http\Controllers\Staff\NoShowRiskController', 'App\Services\Risk\NoShowRiskService',
        'App\Http\Controllers\Patient\RecurringPlanController', 'App\Http\Requests\Patient\RecurringPlanRequest', 'App\Policies\RecurringAppointmentPlanPolicy',
        'App\Services\Appointments\RecurringPlanService', 'App\Services\Appointments\RecurringPlanException',
        'App\Http\Controllers\Admin\ForecastController', 'App\Services\Admin\ForecastService',
    ];

    public function test_removed_classes_views_and_commands_are_gone(): void
    {
        foreach (self::CLASSES as $c) {
            $this->assertFalse(class_exists($c), "{$c} should be gone");
        }
        foreach (['patient-extras.reminders.index', 'patient-extras.reminders.form', 'patient-extras.reminders.history', 'staff.no-show-risk', 'patient.recurring.index',
            'patient.recurring.create', 'patient.recurring.preview', 'patient.recurring.show', 'admin.forecast.index'] as $v) {
            $this->assertFalse(view()->exists($v), "view {$v} should be gone");
        }
        $this->assertArrayNotHasKey('medicine-reminders:run', Artisan::all());
        Artisan::call('schedule:list');
        $this->assertStringNotContainsString('medicine-reminders', Artisan::output());
        $this->assertNotNull(app(Schedule::class));
    }

    public function test_no_route_name_or_uri_belongs_to_a_removed_feature(): void
    {
        foreach (Route::getRoutes() as $r) {
            $this->assertDoesNotMatchRegularExpression('#no-show-risk|forecast|recurring|vaccinat|triage|/feedback|lab-(orders|reports|tests)|medicine-reminder#i', $r->uri(), 'leftover URI '.$r->uri());
            $this->assertDoesNotMatchRegularExpression('#(^|\.)(risk|forecast|recurring|vaccinations|triage|feedback)\.#', (string) $r->getName(), 'leftover route name '.$r->getName());
            $this->assertDoesNotMatchRegularExpression('#(^|\.)patient\.reminders\.#', (string) $r->getName(), 'leftover route name '.$r->getName());
        }
        foreach (['patient.reminders.index', 'patient.reminders.store', 'patient.recurring.index', 'doctor.risk.index', 'receptionist.risk.index', 'doctor.desk.risk.index', 'admin.forecast.index', 'admin.forecast.generate'] as $n) {
            $this->assertFalse(Route::has($n), $n);
        }
    }

    public function test_direct_urls_are_404_for_every_role(): void
    {
        $clinic = Fixtures::clinic();
        $patient = Fixtures::patient();
        $doctor = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic);
        $urls = ['/patient/reminders', '/patient/reminders/create', '/patient/recurring', '/patient/recurring/create', '/patient/recurring/1', '/patient/vaccinations', '/patient/feedback',
            '/doctor/no-show-risk', '/doctor/desk/no-show-risk', '/receptionist/no-show-risk', '/admin/forecast', '/admin/feedback', '/admin/labs', '/doctor/triage', '/receptionist/triage', '/patient/triage'];
        $actors = [
            fn () => $this->asPatient($patient),
            fn () => $this->asDoctor($doctor, $clinic),
            fn () => $this->asReceptionist($rec),
            fn () => $this->actingAs(Fixtures::user('admin')),
        ];
        foreach ($actors as $actor) {
            foreach ($urls as $u) {
                $actor()->get($u)->assertNotFound();
            }
        }
        $actors[0]()->post('/patient/recurring/preview')->assertNotFound();
        $actors[0]()->post('/patient/reminders')->assertNotFound();
        $actors[3]()->post('/admin/forecast/generate')->assertNotFound();
    }

    public function test_dashboards_and_sidebars_show_no_link_to_a_removed_feature(): void
    {
        $clinic = Fixtures::clinic();
        $patient = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $doctor = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic);
        $pages = [
            [fn () => $this->asPatient($patient), 'patient.dashboard'], [fn () => $this->asDoctor($doctor, $clinic), 'doctor.dashboard'],
            [fn () => $this->asReceptionist($rec), 'receptionist.dashboard'], [fn () => $this->actingAs(Fixtures::user('admin')), 'admin.dashboard'],
        ];
        foreach ($pages as [$actor, $route]) {
            $this->flushSession();
            $html = $actor()->get(route($route))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('#no-show-risk|/forecast|/recurring|/patient/reminders|vaccinat|triage|Medicine reminders|No-show risk|Recurring|Forecast#i', $html, "{$route} still shows a removed feature");
        }
    }

    public function test_shared_features_are_still_routed(): void
    {
        foreach (['doctor.reminders.index', 'receptionist.reminders.index', 'admin.analytics.index', 'patient.sos.index', 'patient.timeline', 'patient.records.index',
            'patient.appointments.create', 'patient.appointments.index', 'patient.family.index', 'admin.medicines.index', 'patient.waitlist.index', 'notifications.index'] as $n) {
            $this->assertTrue(Route::has($n), "{$n} must still exist");
        }
    }

    public function test_general_analytics_still_renders_attendance_counts(): void
    {
        $this->actingAs(Fixtures::user('admin'))->get(route('admin.analytics.index'))->assertOk()->assertSee('Appointments');
    }

    public function test_translation_files_have_no_removed_feature_keys(): void
    {
        foreach (['en', 'hi', 'gu'] as $l) {
            foreach (['nav', 'dashboard'] as $f) {
                $a = require base_path("lang/{$l}/{$f}.php");
                foreach (['no_show_risk', 'forecast', 'recurring', 'recurring_plans', 'medicine_reminders'] as $k) {
                    $this->assertArrayNotHasKey($k, $a, "lang/{$l}/{$f}.php still has [{$k}]");
                }
            }
        }
    }
}
