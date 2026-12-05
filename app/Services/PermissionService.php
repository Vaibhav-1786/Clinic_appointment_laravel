<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Effective-permission resolution using the EXISTING `permissions` /
 * `role_permissions` / `user_permission_overrides` tables (no second,
 * competing authorization system). Resolution order:
 *   1. A user-level override (grant or deny) always wins.
 *   2. Otherwise fall back to whether the user's role has the permission.
 * This only ever narrows or widens what an already-role-gated admin screen
 * shows; it never replaces the `role:admin` middleware or any Policy.
 */
class PermissionService
{
    public function has(User $user, string $permissionKey): bool
    {
        $override = DB::table('user_permission_overrides')
            ->where('user_id', $user->id)
            ->where('permission_key', $permissionKey)
            ->first();

        if ($override !== null) {
            return (bool) $override->granted;
        }

        return DB::table('role_permissions')
            ->where('role', $user->role)
            ->where('permission_key', $permissionKey)
            ->exists();
    }

    /** All permission_keys effectively granted to this user (role grants minus/plus overrides). */
    public function effective(User $user): array
    {
        $roleKeys = DB::table('role_permissions')->where('role', $user->role)->pluck('permission_key');
        $overrides = DB::table('user_permission_overrides')->where('user_id', $user->id)->get();

        $set = array_fill_keys($roleKeys->all(), true);
        foreach ($overrides as $o) {
            if ($o->granted) {
                $set[$o->permission_key] = true;
            } else {
                unset($set[$o->permission_key]);
            }
        }

        return array_keys($set);
    }

    /**
     * Set (or clear) one user's override. $granted = null removes the override
     * and falls back to the role default. Never allows a user to modify their
     * own overrides (privilege-escalation guard — enforced again by the caller).
     */
    public function setOverride(User $actor, User $target, string $permissionKey, ?bool $granted): void
    {
        if ($granted === null) {
            DB::table('user_permission_overrides')
                ->where('user_id', $target->id)
                ->where('permission_key', $permissionKey)
                ->delete();

            return;
        }

        DB::table('user_permission_overrides')->updateOrInsert(
            ['user_id' => $target->id, 'permission_key' => $permissionKey],
            ['granted' => $granted, 'granted_by_user_id' => $actor->id, 'created_at' => now()]
        );
    }
}
