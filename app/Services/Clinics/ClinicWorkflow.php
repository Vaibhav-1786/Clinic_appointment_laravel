<?php

namespace App\Services\Clinics;

use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for the clinic-level "Does your clinic require a receptionist?" setting.
 *
 *   requires_receptionist = true  (default) -> receptionist workflow, unchanged.
 *   requires_receptionist = false           -> doctor-managed clinic.
 *
 * The setting belongs to the CLINIC (clinics.requires_receptionist), so every doctor of that clinic sees the same
 * configuration. The clinic id is always taken from the server-side session / a model, never from request input.
 *
 * Safe YES -> NO -> YES behaviour: nothing is deleted. Receptionist accounts, their doctor assignments and all
 * historical records stay in the database; while the clinic is doctor-managed those accounts simply cannot sign in or act,
 * and the moment the clinic returns to YES they work again exactly as before.
 */
class ClinicWorkflow
{
    /** @var array<int,bool> per-request memo; cleared whenever a setting is written */
    private array $memo = [];

    public function __construct(private readonly AuditLogger $audit) {}

    /** True when receptionists are used at this clinic. Unknown clinic / missing id => true (existing behaviour, never silently locks a clinic out). */
    public function requiresReceptionist(?int $clinicId): bool
    {
        if ($clinicId === null) {
            return true;
        }
        if (! array_key_exists($clinicId, $this->memo)) {
            $value = Clinic::query()->whereKey($clinicId)->value('requires_receptionist');
            $this->memo[$clinicId] = $value === null ? true : (bool) $value;
        }

        return $this->memo[$clinicId];
    }

    public function isDoctorManaged(?int $clinicId): bool
    {
        return $clinicId !== null && ! $this->requiresReceptionist($clinicId);
    }

    /** The doctor must be an ACTIVE member of the clinic (same rule used everywhere else). */
    public function doctorBelongs(int $doctorId, int $clinicId): bool
    {
        return ClinicDoctor::query()->where('clinic_id', $clinicId)->where('doctor_id', $doctorId)->where('status', 'active')->exists();
    }

    /**
     * Change the clinic setting. Only an active doctor of that very clinic may do it (checked here, in addition to routes/policies).
     * Writes one audit row; deletes nothing.
     */
    public function setRequiresReceptionist(Clinic $clinic, bool $requires, User $actor, int $actorDoctorId): bool
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_DOCTOR && $this->doctorBelongs($actorDoctorId, (int) $clinic->id), 403);

        $changed = DB::transaction(function () use ($clinic, $requires, $actor) {
            $row = Clinic::query()->whereKey($clinic->id)->lockForUpdate()->firstOrFail();
            if ((bool) $row->requires_receptionist === $requires) {
                return false;
            }
            $row->forceFill([
                'requires_receptionist' => $requires,
                'receptionist_setting_changed_at' => now(),
                'receptionist_setting_changed_by_user_id' => $actor->id,
            ])->save();
            $this->audit->log($actor->id, $actor->role, 'CLINIC_RECEPTIONIST_SETTING_CHANGED', 'requires_receptionist: '.($requires ? 'NO -> YES' : 'YES -> NO'), (int) $row->id);

            return true;
        });
        unset($this->memo[(int) $clinic->id]);

        return $changed;
    }

    public function forget(): void
    {
        $this->memo = [];
    }
}
