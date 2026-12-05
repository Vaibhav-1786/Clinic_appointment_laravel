<?php

namespace Tests\Feature\AdminManagement;

use App\Models\AdminAlert;
use App\Models\DoctorApplication;
use App\Services\Admin\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class AlertCenterTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_raising_the_same_alert_twice_does_not_duplicate_it(): void
    {
        $service = app(AlertService::class);

        $first = $service->raise('ATTENTION', 'DOCUMENT_PENDING_VERIFICATION', 'Doc pending', null, 'doctor_document', 42);
        $second = $service->raise('ATTENTION', 'DOCUMENT_PENDING_VERIFICATION', 'Doc pending', null, 'doctor_document', 42);

        $this->assertNotNull($first);
        $this->assertNull($second); // idempotent: no duplicate unresolved alert for the same entity
        $this->assertSame(1, AdminAlert::where('alert_type', 'DOCUMENT_PENDING_VERIFICATION')->where('entity_id', 42)->count());
    }

    public function test_a_new_alert_can_be_raised_again_after_the_previous_one_is_resolved(): void
    {
        $admin = Fixtures::user('admin');
        $service = app(AlertService::class);

        $first = $service->raise('ATTENTION', 'DOCUMENT_PENDING_VERIFICATION', 'Doc pending', null, 'doctor_document', 99);
        $service->resolve($first, $admin);
        $second = $service->raise('ATTENTION', 'DOCUMENT_PENDING_VERIFICATION', 'Doc pending again', null, 'doctor_document', 99);

        $this->assertNotNull($second);
        $this->assertSame(2, AdminAlert::where('alert_type', 'DOCUMENT_PENDING_VERIFICATION')->where('entity_id', 99)->count());
    }

    public function test_generate_operational_alerts_raises_one_alert_per_pending_application(): void
    {
        DoctorApplication::create(['full_name' => 'A', 'clinic_name' => 'C1', 'status' => DoctorApplication::STATUS_PENDING]);
        DoctorApplication::create(['full_name' => 'B', 'clinic_name' => 'C2', 'status' => DoctorApplication::STATUS_APPROVED]); // should NOT get an alert

        $created = app(AlertService::class)->generateOperationalAlerts();

        $this->assertSame(1, AdminAlert::where('alert_type', 'DOCTOR_APPLICATION_PENDING')->count());
        $this->assertGreaterThanOrEqual(1, $created);

        // Running it again must not create a second alert for the same still-pending application.
        app(AlertService::class)->generateOperationalAlerts();
        $this->assertSame(1, AdminAlert::where('alert_type', 'DOCTOR_APPLICATION_PENDING')->count());
    }

    public function test_only_admin_can_resolve_an_alert(): void
    {
        $alert = AdminAlert::create(['severity' => 'ATTENTION', 'alert_type' => 'TEST', 'title' => 'T']);
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);

        $this->asReceptionist($receptionist)->post(route('admin.alerts.resolve', $alert))->assertStatus(403);
    }
}
