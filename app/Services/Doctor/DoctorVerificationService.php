<?php

namespace App\Services\Doctor;

use App\Models\Doctor;
use App\Models\DoctorDocument;
use App\Models\DoctorVerificationBadge;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Doctor verification badge. ONE source of truth: the VERIFIED_DOCTOR row of doctor_verification_badges.
 *
 *   no row                           -> PENDING   (a doctor is never verified because they registered or were approved)
 *   row with is_granted = 1          -> VERIFIED  (an authorised Admin decided, granted_by_admin_id says who)
 *   row with is_granted = 0          -> REJECTED  (an authorised Admin declined or revoked; doctors.rejection_reason says why)
 *
 * Only an active Admin holding the `documents.verify` permission can change it. There is no automatic path.
 */
class DoctorVerificationService
{
    public const BADGE = 'VERIFIED_DOCTOR';
    public const VERIFIED = 'VERIFIED';
    public const PENDING = 'PENDING';
    public const REJECTED = 'REJECTED';

    public function __construct(private readonly AuditLogger $audit, private readonly PermissionService $permissions) {}

    private function badge(int $doctorId): ?DoctorVerificationBadge
    {
        return DoctorVerificationBadge::query()->where('doctor_id', $doctorId)->where('badge_type', self::BADGE)->first();
    }

    private function stateOf(?DoctorVerificationBadge $b): string
    {
        if (! $b) {
            return self::PENDING;
        }

        return $b->is_granted && $b->revoked_at === null ? self::VERIFIED : self::REJECTED;
    }

    public function state(Doctor $doctor): string
    {
        return $this->stateOf($this->badge($doctor->id));
    }

    public function isVerified(Doctor $doctor): bool
    {
        return $this->state($doctor) === self::VERIFIED;
    }

    /** @param list<int> $doctorIds @return array<int,string> id => state (every id present) */
    public function states(array $doctorIds): array
    {
        $out = array_fill_keys($doctorIds, self::PENDING);
        if ($doctorIds === []) {
            return $out;
        }
        foreach (DoctorVerificationBadge::query()->whereIn('doctor_id', $doctorIds)->where('badge_type', self::BADGE)->get() as $b) {
            $out[$b->doctor_id] = $this->stateOf($b);
        }

        return $out;
    }

    /** Does the doctor have at least one VERIFIED, unexpired document? (Document verification itself stays in DocumentVerificationService.) */
    public function hasVerifiedDocument(Doctor $doctor): bool
    {
        return DoctorDocument::query()->where('doctor_id', $doctor->id)->where('status', DoctorDocument::STATUS_VERIFIED)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', now()->toDateString()))->exists();
    }

    private function assertAdmin(User $admin): void
    {
        abort_unless($admin->is_active && $admin->role === User::ROLE_ADMIN && $this->permissions->has($admin, 'documents.verify'), 403);
    }

    /**
     * @param  bool  $manual  the Admin confirms they checked the credentials outside the system; then a note is mandatory
     */
    public function verify(Doctor $doctor, User $admin, ?string $note = null, bool $manual = false): Doctor
    {
        $this->assertAdmin($admin);
        $note = $note === null ? null : trim($note);

        return DB::transaction(function () use ($doctor, $admin, $note, $manual) {
            $d = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            $errors = [];
            if (! $d->is_active) {
                $errors['doctor'] = 'An inactive doctor cannot be verified.';
            }
            if (! $this->hasVerifiedDocument($d)) {
                if (! $manual) {
                    $errors['manual'] = 'No verified, unexpired document is on file. Verify a document first, or confirm that you checked the credentials yourself and add a note.';
                } elseif ($note === null || mb_strlen($note) < 10) {
                    $errors['note'] = 'Describe how the credentials were checked (at least 10 characters).';
                }
            }
            if ($note !== null && mb_strlen($note) > 500) {
                $errors['note'] = 'The note is too long (500 characters maximum).';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            DoctorVerificationBadge::query()->updateOrCreate(
                ['doctor_id' => $d->id, 'badge_type' => self::BADGE],
                ['is_granted' => true, 'granted_by_admin_id' => $admin->id, 'granted_at' => now(), 'revoked_at' => null],
            );
            $d->forceFill(['verification_note' => $note, 'rejection_reason' => null])->save();
            $this->audit->log($admin->id, 'admin', 'DOCTOR_VERIFIED', "doctor=#{$d->id}".($manual ? ' (manual check)' : '').($note ? ": {$note}" : ''));

            return $d->refresh();
        });
    }

    /** Declines a pending doctor or revokes an existing badge. A reason is mandatory. */
    public function reject(Doctor $doctor, User $admin, string $reason): Doctor
    {
        $this->assertAdmin($admin);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required (255 characters maximum).']);
        }

        return DB::transaction(function () use ($doctor, $admin, $reason) {
            $d = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            $existing = $this->badge($d->id);
            $wasVerified = $this->stateOf($existing) === self::VERIFIED;
            DoctorVerificationBadge::query()->updateOrCreate(
                ['doctor_id' => $d->id, 'badge_type' => self::BADGE],
                ['is_granted' => false, 'granted_by_admin_id' => $admin->id, 'granted_at' => $existing?->granted_at, 'revoked_at' => now()],
            );
            $d->forceFill(['rejection_reason' => $reason])->save();
            $this->audit->log($admin->id, 'admin', $wasVerified ? 'DOCTOR_VERIFICATION_REVOKED' : 'DOCTOR_VERIFICATION_REJECTED', "doctor=#{$d->id}: {$reason}");

            return $d->refresh();
        });
    }
}
