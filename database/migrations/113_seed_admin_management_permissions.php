<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Milestone 9 — data-only, additive and idempotent. Seeds the permission_key
 * rows that the new admin staff/permissions screens assign, using the
 * existing `permissions` table (no new table). insertOrIgnore means reapplying
 * this migration, or a pre-existing identical row, never errors or duplicates.
 */
return new class extends Migration
{
    private array $keys = [
        ['permission_key' => 'staff.manage', 'description' => 'Add, edit, activate or deactivate clinic staff', 'category' => 'Staff'],
        ['permission_key' => 'staff.permissions.manage', 'description' => 'Change another staff member\'s permission overrides', 'category' => 'Staff'],
        ['permission_key' => 'documents.verify', 'description' => 'Verify or reject onboarding documents', 'category' => 'Verification'],
        ['permission_key' => 'applications.review', 'description' => 'Review and decide clinic/doctor applications', 'category' => 'Onboarding'],
        ['permission_key' => 'audit.view', 'description' => 'View the audit log viewer', 'category' => 'Audit'],
        ['permission_key' => 'analytics.view', 'description' => 'View analytics dashboards', 'category' => 'Analytics'],
        ['permission_key' => 'alerts.manage', 'description' => 'Acknowledge and resolve admin alerts', 'category' => 'Alerts'],
    ];

    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore($this->keys);

        // Admins keep every key by default; this is additive to role_permissions only.
        $rolePermissionRows = array_map(
            fn (array $k) => ['role' => 'admin', 'permission_key' => $k['permission_key']],
            $this->keys
        );
        DB::table('role_permissions')->insertOrIgnore($rolePermissionRows);
    }

    public function down(): void
    {
        $keys = array_column($this->keys, 'permission_key');
        DB::table('role_permissions')->where('role', 'admin')->whereIn('permission_key', $keys)->delete();
        DB::table('permissions')->whereIn('permission_key', $keys)->delete();
    }
};
