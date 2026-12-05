<?php

namespace Tests\Feature\AdminManagement;

use App\Services\Admin\StaffManagementService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class StaffPermissionsTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_admin_can_grant_a_permission_override_to_a_receptionist(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);

        app(StaffManagementService::class)->setPermission($admin, $receptionist->user, 'documents.verify', true);

        $this->assertTrue(app(PermissionService::class)->has($receptionist->user, 'documents.verify'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'STAFF_PERMISSION_CHANGED']);
    }

    public function test_admin_cannot_change_their_own_permissions(): void
    {
        $admin = Fixtures::user('admin');

        $this->expectException(ValidationException::class);
        app(StaffManagementService::class)->setPermission($admin, $admin, 'audit.view', true);
    }

    public function test_clearing_an_override_falls_back_to_the_role_default(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);
        $service = app(StaffManagementService::class);
        $permissions = app(PermissionService::class);

        $service->setPermission($admin, $receptionist->user, 'documents.verify', true);
        $this->assertTrue($permissions->has($receptionist->user, 'documents.verify'));

        $service->setPermission($admin, $receptionist->user, 'documents.verify', null);
        // Receptionists are not seeded with documents.verify in role_permissions, so the fallback is "not granted".
        $this->assertFalse($permissions->has($receptionist->user, 'documents.verify'));
    }

    public function test_admin_can_deactivate_and_reactivate_a_receptionist(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);

        $this->actingAs($admin)->post(route('admin.staff.receptionists.toggle', $receptionist))->assertRedirect();
        $this->assertDatabaseHas('receptionists', ['id' => $receptionist->id, 'is_active' => 0]);

        // The now-deactivated receptionist's own session would be invalidated by EnsureAccountActive;
        // the admin continues to act here, which is realistic (an admin re-activating someone else's account).
        $this->actingAs($admin)->post(route('admin.staff.receptionists.toggle', $receptionist))->assertRedirect();
        $this->assertDatabaseHas('receptionists', ['id' => $receptionist->id, 'is_active' => 1]);
    }

    public function test_receptionist_cannot_reach_the_staff_management_http_endpoints(): void
    {
        $clinic = Fixtures::clinic();
        $receptionist = Fixtures::receptionist($clinic);
        $otherReceptionist = Fixtures::receptionist($clinic);

        $this->asReceptionist($receptionist)->get(route('admin.staff.index'))->assertStatus(403);
        $this->asReceptionist($receptionist)->post(route('admin.staff.receptionists.toggle', $otherReceptionist))->assertStatus(403);
    }

    public function test_doctor_cannot_be_granted_an_override_by_impersonating_through_a_patient_role_target(): void
    {
        $admin = Fixtures::user('admin');
        $patient = Fixtures::patient();

        $this->expectException(ValidationException::class);
        app(StaffManagementService::class)->setPermission($admin, $patient->user, 'documents.verify', true);
    }
}
