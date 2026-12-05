<?php

namespace Tests\Feature\AdminManagement;

use App\Services\Admin\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_appointment_totals_are_correct_for_the_given_range_and_clinic(): void
    {
        $clinic = Fixtures::clinic();
        $otherClinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();

        Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        Fixtures::appointment($patient, $doctor, $clinic, '2030-01-16', '10:00:00', 'CANCELLED');
        Fixtures::appointment($patient, $doctor, $otherClinic, '2030-01-16', '11:00:00', 'COMPLETED'); // different clinic, must not be counted

        $summary = app(AnalyticsService::class)->summary(now()->subDay(), now()->addDay(), $clinic->id, null);

        $this->assertSame(2, $summary['appointments']['total']);
        $this->assertSame(1, $summary['appointments']['completed']);
        $this->assertSame(1, $summary['appointments']['cancelled']);
    }

    public function test_analytics_dashboard_is_admin_only(): void
    {
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);
        $this->asReceptionist($receptionist)->get(route('admin.analytics.index'))->assertStatus(403);

        $this->freshRequest(true);
        $admin = Fixtures::user('admin');
        $this->actingAs($admin)->get(route('admin.analytics.index'))->assertOk();
    }

}
