<?php

namespace App\Services\Doctor;

use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\Receptionist;
use App\Models\ReceptionistDoctorAccess;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Clinics\ClinicWorkflow;
use App\Services\Identity\CredentialGenerator;
use App\Services\Onboarding\OnboardingMailer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A DOCTOR appoints a receptionist for their own clinic/hospital (the admin is never the actor). Receptionist ID is
 * generated here; the clinic comes from the doctor's server-side session (never the form) and the doctor must be an
 * active, approved member of an active, approved clinic that uses receptionists. No password is generated or shown:
 * the receptionist receives a welcome e-mail with a one-time password-setup link, sent only after the commit.
 */
class ReceptionistProvisioningService
{
    public function __construct(
        private readonly CredentialGenerator $ids,
        private readonly AuditLogger $audit,
        private readonly OnboardingMailer $mailer,
        private readonly ClinicWorkflow $workflow,
    ) {}

    /** @return array{receptionist: Receptionist, credentials: array<string,string>, onboarding_email: \ArrayObject} */
    public function create(User $doctorUser, int $doctorId, int $clinicId, array $data): array
    {
        $this->assertDoctorMayAppoint($doctorUser, $doctorId);

        $member = ClinicDoctor::query()->where('clinic_id', $clinicId)->where('doctor_id', $doctorId)->where('status', 'active')->exists();
        $clinic = $member ? Clinic::query()->where('status', 'active')->where('approval_status', 'APPROVED')->find($clinicId) : null;
        if (! $clinic) {
            throw ValidationException::withMessages(['full_name' => 'You can only add receptionists to an active, approved clinic or hospital you belong to.']);
        }

        // Backend rule (not just a hidden button): a clinic configured as "no receptionist" cannot get new receptionist accounts.
        if ($this->workflow->isDoctorManaged((int) $clinic->id)) {
            throw ValidationException::withMessages(['full_name' => __('clinic.msg_receptionists_disabled')]);
        }

        $email = strtolower(trim($data['email']));

        try {
            return DB::transaction(function () use ($doctorUser, $doctorId, $clinic, $data, $email) {
                if (! $clinic->clinic_code) {
                    $clinic->clinic_code = $this->ids->clinicCode();
                    $clinic->save();
                }

                $user = new User(['email' => $email]);
                $user->role = User::ROLE_RECEPTIONIST;
                $user->phone = $data['mobile'];
                // Random, never-revealed hash: the account cannot be used until the receptionist sets a password via the e-mailed link.
                $user->password_hash = Hash::make(Str::random(64));
                $user->is_active = 1;
                $user->save();

                $rec = Receptionist::create([
                    'user_id' => $user->id,
                    'receptionist_code' => $this->ids->receptionistCode(),
                    'full_name' => trim($data['full_name']),
                    'qualification' => $data['qualification'] ?? null,
                    'experience_years' => $data['experience_years'] ?? null,
                    'clinic_id' => $clinic->id,
                    'access_type' => 'SPECIFIC',
                    'added_by_doctor_id' => $doctorId,
                    'mobile' => $data['mobile'],
                    'address' => $data['address'] ?? null,
                    'gender' => $data['gender'] ?? null,
                    'dob' => $data['dob'] ?? null,
                    'joining_date' => $data['joining_date'] ?? now()->toDateString(),
                    'emergency_contact' => $data['emergency_contact'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'is_active' => true,
                ]);
                ReceptionistDoctorAccess::create(['receptionist_id' => $rec->id, 'doctor_id' => $doctorId]);
                $this->audit->log($doctorUser->id, 'doctor', 'RECEPTIONIST_CREATED', "Receptionist #{$rec->id} created for clinic #{$clinic->id} by doctor #{$doctorId}", $clinic->id);

                // Runs only after the outermost commit; discarded if anything above (or an outer caller) rolls back.
                $outcome = $this->mailer->receptionistWelcome((int) $user->id, (int) $doctorUser->id, $rec->full_name, $rec->receptionist_code, (string) $clinic->clinic_code, (string) $clinic->name);

                return ['receptionist' => $rec, 'credentials' => [
                    'receptionist_code' => $rec->receptionist_code,
                    'clinic_code' => $clinic->clinic_code,
                    'clinic_name' => $clinic->name,
                    'email' => $user->email,
                ], 'onboarding_email' => $outcome];
            });
        } catch (QueryException $e) {
            // users.email UNIQUE is the final guard against a duplicate / double-submitted appointment.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages(['email' => 'An account with this e-mail already exists.']);
            }
            throw $e;
        }
    }

    /** Doctor role + active login + existing, approved, active Doctor profile that belongs to this login. */
    private function assertDoctorMayAppoint(User $doctorUser, int $doctorId): void
    {
        $doctor = Doctor::query()->whereKey($doctorId)->where('user_id', $doctorUser->id)->first();
        $ok = $doctorUser->role === User::ROLE_DOCTOR && $doctorUser->is_active
            && $doctor && $doctor->is_active && $doctor->verification_status === 'APPROVED';
        if (! $ok) {
            throw ValidationException::withMessages(['full_name' => 'Only an active, approved doctor can appoint receptionists.']);
        }
    }
}
