<?php

namespace App\Services\Admin;

use App\Models\ApplicationTimelineEvent;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\DoctorApplication;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\CredentialGenerator;
use App\Services\Onboarding\OnboardingMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Clinic + doctor onboarding review (Phase 3 + 4).
 *
 * `doctor_applications` is the single application record the original schema
 * already provides for both flows: a new clinic is created when
 * `existing_clinic_id` is null (clinic_* columns describe it); an existing
 * clinic is joined when `existing_clinic_id` is set. We do not invent a
 * second "clinic application" table — this matches the existing schema and
 * avoids a parallel, conflicting lifecycle.
 *
 * Nothing here auto-activates a doctor or clinic: approval requires an
 * explicit admin decision, is transaction-safe, and is audited.
 */
class ApplicationReviewService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CredentialGenerator $ids,
        private readonly OnboardingMailer $mailer,
    ) {}

    /** Reviewer picks the application up; prevents two admins silently colliding. */
    public function startReview(DoctorApplication $application, User $admin): DoctorApplication
    {
        if ($application->status !== DoctorApplication::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Only a PENDING application can be moved to review.']);
        }

        return DB::transaction(function () use ($application, $admin) {
            $application->update([
                'status' => DoctorApplication::STATUS_UNDER_REVIEW,
                'reviewed_by_admin_id' => $admin->id,
            ]);
            $this->timeline($application, 'ADMIN_REVIEW', 'IN_PROGRESS', $admin, 'Review started');
            $this->audit->log($admin->id, 'admin', 'APPLICATION_REVIEW_STARTED', "Application #{$application->id}");

            return $application->fresh();
        });
    }

    public function requestMoreInformation(DoctorApplication $application, User $admin, string $note): DoctorApplication
    {
        if (in_array($application->status, [DoctorApplication::STATUS_APPROVED, DoctorApplication::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['status' => 'A decided application cannot be reopened for more information.']);
        }

        return DB::transaction(function () use ($application, $admin, $note) {
            $application->update([
                'status' => DoctorApplication::STATUS_MORE_INFO,
                'reviewed_by_admin_id' => $admin->id,
                'info_requested_at' => now(),
                'info_requested_note' => $note,
            ]);
            $this->timeline($application, 'ADMIN_REVIEW', 'PENDING', $admin, 'More information requested: '.$note);
            $this->audit->log($admin->id, 'admin', 'APPLICATION_INFO_REQUESTED', "Application #{$application->id}: {$note}");

            return $application->fresh();
        });
    }

    /**
     * Approve: creates/updates the clinic (if new), creates the doctor row and
     * the clinic_doctor association, marks the application resolved. Everything
     * happens in one transaction; required documents are checked first.
     *
     * @throws ValidationException if required documents are missing or a
     *         duplicate clinic-doctor association would be created.
     */
    public function approve(DoctorApplication $application, User $admin, array $requiredDocTypes = ['degree_certificate', 'medical_registration_certificate', 'identity_proof']): array
    {
        if (in_array($application->status, [DoctorApplication::STATUS_APPROVED, DoctorApplication::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['status' => 'This application was already decided.']);
        }

        $uploaded = $application->doctorDocuments()->pluck('doc_type')->all();
        $missing = array_diff($requiredDocTypes, $uploaded);
        if ($missing !== []) {
            throw ValidationException::withMessages(['documents' => 'Missing required document(s): '.implode(', ', $missing)]);
        }
        $unverified = $application->doctorDocuments()->where('status', '!=', 'VERIFIED')->exists();
        if ($unverified) {
            throw ValidationException::withMessages(['documents' => 'All documents must be verified before approval.']);
        }

        return DB::transaction(function () use ($application, $admin) {
            $clinic = $application->existing_clinic_id
                ? Clinic::lockForUpdate()->findOrFail($application->existing_clinic_id)
                : $this->createClinicFromApplication($application, $admin);

            // Clinics created before codes were generated still need a Clinic ID for staff login.
            if (! $clinic->clinic_code) {
                $clinic->clinic_code = $this->ids->clinicCode();
                $clinic->save();
            }

            // Duplicate-association guard: the unique(clinic_id, doctor_id) index is the
            // final guarantee, but we check first so the admin gets a clear message
            // instead of a raw SQL error.
            [$doctor, $newAccount] = $this->createDoctorFromApplication($application, $admin);

            if (ClinicDoctor::where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)->exists()) {
                throw ValidationException::withMessages(['clinic' => 'This doctor is already associated with this clinic.']);
            }

            // The exists() check above narrows the race window but is not itself atomic; the
            // table's own unique(clinic_id, doctor_id) index (uq_clinic_doctor) is the final,
            // database-enforced guarantee against a duplicate association under concurrency.
            try {
                ClinicDoctor::create(['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'status' => 'active']);
            } catch (\Illuminate\Database\QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw ValidationException::withMessages(['clinic' => 'This doctor is already associated with this clinic.']);
                }
                throw $e;
            }

            $application->update([
                'status' => DoctorApplication::STATUS_APPROVED,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'resulting_doctor_id' => $doctor->id,
                'resulting_clinic_id' => $clinic->id,
            ]);

            $application->doctorDocuments()->update(['doctor_id' => $doctor->id]);

            $this->timeline($application, 'APPROVED', 'DONE', $admin, 'Application approved');
            $this->timeline($application, 'DOCTOR_ACTIVE', 'DONE', $admin, 'Doctor record activated (pending its own verification_status)');
            $this->audit->log($admin->id, 'admin', 'APPLICATION_APPROVED', "Application #{$application->id} -> doctor #{$doctor->id}, clinic #{$clinic->id}", $clinic->id);

            // Queued for AFTER the outermost commit (this method also runs inside DoctorOnboardingService's transaction).
            // A rollback anywhere discards it; a mail failure never undoes the approval. Never carries a password.
            $email = $this->mailer->doctorApproved((int) $doctor->user_id, (int) $admin->id, (string) $doctor->full_name, (string) $doctor->doctor_code, (string) $clinic->clinic_code, (string) $clinic->name, $newAccount);

            return [
                'application' => $application->fresh(),
                'clinic' => $clinic,
                'doctor' => $doctor,
                'credentials' => [
                    'doctor_code' => $doctor->doctor_code,
                    'clinic_code' => $clinic->clinic_code,
                    'clinic_name' => $clinic->name,
                    'new_account' => $newAccount,
                    'email' => $doctor->user?->email,
                ],
                'onboarding_email' => $email,      // ['status' => pending|sent|failed], final once the outer transaction ends
            ];
        });
    }

    public function reject(DoctorApplication $application, User $admin, string $reason): DoctorApplication
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }
        if (in_array($application->status, [DoctorApplication::STATUS_APPROVED, DoctorApplication::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['status' => 'This application was already decided.']);
        }

        return DB::transaction(function () use ($application, $admin, $reason) {
            $application->update([
                'status' => DoctorApplication::STATUS_REJECTED,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);
            $this->timeline($application, 'REJECTED', 'DONE', $admin, $reason);
            $this->audit->log($admin->id, 'admin', 'APPLICATION_REJECTED', "Application #{$application->id}: {$reason}");

            return $application->fresh();
        });
    }

    private function createClinicFromApplication(DoctorApplication $a, User $admin): Clinic
    {
        // A resubmission that already produced a clinic must not create a second one.
        if ($a->resulting_clinic_id) {
            return Clinic::findOrFail($a->resulting_clinic_id);
        }

        return Clinic::create([
            'clinic_code' => $this->ids->clinicCode(),
            'name' => $a->clinic_name,
            'org_type' => $a->org_type ?? 'clinic',
            'address' => $a->clinic_address,
            'pincode' => $a->clinic_pincode,
            'map_location' => $a->map_location,
            'state_id' => $a->clinic_state_id,
            'city_id' => $a->clinic_city_id,
            'area_id' => $a->clinic_area_id,          // legacy id (pre-migration applications) is carried over unchanged
            'area_name' => $a->clinic_area_name,
            'contact_number' => $a->clinic_phone,
            'emergency_contact' => $a->clinic_emergency_contact,
            'email' => $a->clinic_email,
            'website' => $a->clinic_website,
            'opening_time' => $a->opening_time,
            'closing_time' => $a->closing_time,
            'working_days' => $a->working_days,
            'emergency_service' => (bool) $a->emergency_service,
            'consultation_rooms' => $a->consultation_rooms,
            'beds' => $a->beds,
            'facilities' => $a->facilities,
            'about' => $a->about,
            'status' => 'active',
            'approval_status' => 'APPROVED',
            'created_by_admin_id' => $admin->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * @return array{0: Doctor, 1: bool}  the doctor profile and whether a brand-new login was created for it
     */
    private function createDoctorFromApplication(DoctorApplication $a, User $admin): array
    {
        if ($a->resulting_doctor_id) {
            return [Doctor::findOrFail($a->resulting_doctor_id), false];
        }

        // Account rules: never duplicate a user, never touch an existing password, never turn a patient /
        // receptionist / admin account into a doctor. users.email is unique in the schema.
        // role/password_hash/is_active are deliberately NOT mass-assignable on User (privileged columns).
        $email = strtolower(trim((string) $a->email));
        $user = User::where('email', $email)->lockForUpdate()->first();
        $newAccount = false;

        if ($user) {
            if ($user->role !== User::ROLE_DOCTOR) {
                throw ValidationException::withMessages(['email' => 'This e-mail already belongs to a '.$user->role.' account and cannot be converted into a doctor account. Use a different e-mail.']);
            }
            if (! $user->is_active) {
                throw ValidationException::withMessages(['email' => 'The existing doctor account for this e-mail is inactive. Reactivate it first.']);
            }
            $existing = Doctor::where('user_id', $user->id)->first();
            if ($existing) {
                // Valid existing doctor identity: reuse the profile (doctors.user_id is unique) and only add the clinic link.
                if ($existing->verification_status !== 'APPROVED' || ! $existing->is_active) {
                    throw ValidationException::withMessages(['email' => 'The existing doctor profile for this e-mail is not an active, approved profile.']);
                }

                return [$existing, false];
            }
            // Doctor-role login without a profile: attach a new profile; password and login stay exactly as they were.
        } else {
            $user = new User(['email' => $email]);
            $user->role = User::ROLE_DOCTOR;
            // No usable password exists until the doctor chooses one through the one-time setup link: a random, never-revealed hash.
            $user->password_hash = Hash::make(Str::random(64));
            $user->is_active = 1;
            try {
                $user->save();
            } catch (\Illuminate\Database\QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw ValidationException::withMessages(['email' => 'An account with this e-mail was just created. Please retry.']);
                }
                throw $e;
            }
            $newAccount = true;
        }

        $doctor = Doctor::create([
            'user_id' => $user->id,
            'doctor_code' => $this->ids->doctorCode(),
            'full_name' => $a->full_name,
            'first_name' => $a->first_name,
            'middle_name' => $a->middle_name,
            'last_name' => $a->last_name,
            'dob' => $a->dob,
            'gender' => $a->gender,
            'mobile' => $a->mobile,
            'address' => $a->address,
            'state_id' => $a->state_id,
            'city_id' => $a->city_id,
            'area_id' => $a->area_id,
            'area_name' => $a->area_name,
            'specialization' => $a->specialization,
            'qualification' => $a->qualification,
            'university' => $a->university,
            'registration_number' => $a->registration_number,
            'registration_authority' => $a->registration_authority,
            'registration_year' => $a->registration_year,
            'experience_years' => $a->experience_years,
            'consultation_fee' => $a->consultation_fee,
            'appointment_duration_minutes' => $a->appointment_duration_minutes,
            'bio' => $a->bio,
            'languages_known' => $a->languages_known,
            // Manual administrative verification only — never claimed as an external-authority check.
            'verification_status' => 'APPROVED',
            'is_active' => 1,
            'created_by_admin_id' => $admin->id,
            'approved_at' => now(),
            'photo_path' => $a->photo_path,
        ]);

        $doctor->setRelation('user', $user);

        return [$doctor, $newAccount];
    }

    private function timeline(DoctorApplication $a, string $step, string $status, User $admin, string $comment): void
    {
        ApplicationTimelineEvent::create([
            'application_id' => $a->id,
            'step_key' => $step,
            'status' => $status,
            'performed_by_admin_id' => $admin->id,
            'comment' => $comment,
        ]);
    }
}
