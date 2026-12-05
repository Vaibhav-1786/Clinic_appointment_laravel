<?php

namespace App\Services\Auth;

use App\Exceptions\LoginException;
use App\Models\City;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Clinics\ClinicWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Credential checks for the four roles. Every rule, and the ORDER of checks (password first,
 * then account/clinic state), is preserved from the original Flask auth.py so that error
 * messages never reveal more than they did before.
 */
class LoginService
{
    public function __construct(
        private readonly PasswordService $passwords,
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
        private readonly ClinicWorkflow $workflow,
    ) {}

    public function attemptPatient(string $email, string $password, ?int $cityId = null): LoginOutcome
    {
        $user = User::query()->where('email', trim($email))->where('role', User::ROLE_PATIENT)->first();
        $this->checkPassword($user, $password, __('auth.msg_invalid_credentials'));
        $this->requireActive($user, __('auth.msg_account_disabled'));

        $patient = Patient::query()->where('user_id', $user->id)->first();
        if (! $patient) {
            throw new LoginException(__('auth.msg_invalid_credentials'));
        }
        if ($cityId) {                                    // optional city on the login form (original behaviour)
            if (! City::query()->whereKey($cityId)->exists()) {
                throw new LoginException(__('auth.msg_invalid_city'), 400);
            }
            if ($patient->city_id !== $cityId) {
                $patient->city_id = $cityId;
                $patient->area_id = null;                 // a legacy Area id belongs to one city only
                $patient->save();
                $this->audit->log($user->id, 'patient', 'LOCATION_CHANGED_AT_LOGIN', "-> city {$cityId}");
            }
        }

        return $this->outcome($user, 'patient', ['profile_id' => $patient->id, 'clinic_id' => null]);
    }

    public function attemptAdmin(string $email, string $password): LoginOutcome
    {
        $user = User::query()->where('email', trim($email))->where('role', User::ROLE_ADMIN)->first();
        $this->checkPassword($user, $password, __('auth.msg_invalid_credentials'));
        $this->requireActive($user, __('auth.msg_account_disabled'));

        return $this->outcome($user, 'admin', ['profile_id' => $user->id, 'clinic_id' => null]);
    }

    public function attemptDoctor(string $doctorCode, string $clinicCode, string $password): LoginOutcome
    {
        $bad = __('auth.msg_bad_staff_doctor');
        $doctor = Doctor::query()->where('doctor_code', trim($doctorCode))->first();
        $user = $doctor ? User::query()->whereKey($doctor->user_id)->where('role', User::ROLE_DOCTOR)->first() : null;
        $this->checkPassword($user, $password, $bad);

        if (! $user->is_active || ! $doctor->is_active || $doctor->verification_status !== 'APPROVED') {
            throw new LoginException(__('auth.msg_doctor_inactive'), 403);
        }
        $clinic = $this->activeClinic($clinicCode, $bad);
        $linked = ClinicDoctor::query()->where('doctor_id', $doctor->id)->where('clinic_id', $clinic->id)->where('status', 'active')->exists();
        if (! $linked) {
            throw new LoginException(__('auth.msg_doctor_not_linked'), 403);
        }

        return $this->outcome($user, 'doctor', ['profile_id' => $doctor->id, 'clinic_id' => $clinic->id], $clinic->clinic_code);
    }

    public function attemptReceptionist(string $receptionistCode, string $clinicCode, string $password): LoginOutcome
    {
        $bad = __('auth.msg_bad_staff_receptionist');
        $rec = Receptionist::query()->where('receptionist_code', trim($receptionistCode))->first();
        $user = $rec ? User::query()->whereKey($rec->user_id)->where('role', User::ROLE_RECEPTIONIST)->first() : null;
        $this->checkPassword($user, $password, $bad);

        if (! $user->is_active || ! $rec->is_active) {
            throw new LoginException(__('auth.msg_receptionist_inactive'), 403);
        }
        $clinic = $this->activeClinic($clinicCode, $bad);
        if ((int) $rec->clinic_id !== (int) $clinic->id) {
            throw new LoginException(__('auth.msg_receptionist_not_linked'), 403);
        }
        // A receptionist created by a doctor must still belong to that doctor's clinic/hospital (same Clinic ID on both sides).
        if ($rec->added_by_doctor_id && ! ClinicDoctor::query()->where('doctor_id', $rec->added_by_doctor_id)->where('clinic_id', $clinic->id)->where('status', 'active')->exists()) {
            throw new LoginException(__('auth.msg_receptionist_not_linked'), 403);
        }

        // Checked only AFTER the password and the clinic link are proven, so the message never tells a stranger anything about a clinic.
        $this->assertReceptionistLoginAllowed('receptionist', (int) $clinic->id);

        return $this->outcome($user, 'receptionist', ['profile_id' => $rec->id, 'clinic_id' => $clinic->id], $clinic->clinic_code);
    }

    /** A clinic configured as "no receptionist" refuses receptionist sign-in. Only that clinic; the receptionist role itself stays enabled elsewhere. */
    public function assertReceptionistLoginAllowed(string $role, ?int $clinicId): void
    {
        if ($role === 'receptionist' && $this->workflow->isDoctorManaged($clinicId)) {
            throw new LoginException(__('auth.msg_receptionist_clinic_disabled'), 403);
        }
    }

    /** Finish a login: new session id (anti-fixation), role/clinic context, audit. */
    public function complete(Request $request, User $user, string $role, array $claims, string $auditAction = 'LOGIN', string $auditNote = ''): void
    {
        Auth::login($user);                                // no remember-me by design
        $request->session()->regenerate();
        $request->session()->put([
            'auth.role' => $role,
            'auth.profile_id' => $claims['profile_id'] ?? null,
            'auth.clinic_id' => $claims['clinic_id'] ?? null,
        ]);
        $this->audit->log($user->id, $role, $auditAction, $auditNote, $claims['clinic_id'] ?? null);
    }

    // ------------------------------------------------------------------ internals

    private function checkPassword(?User $user, string $password, string $message): void
    {
        if (! $user) {
            $this->passwords->dummyVerify($password);
            throw new LoginException($message);
        }
        if (! $this->passwords->verify($password, $user->password_hash)) {
            throw new LoginException($message);
        }
        if ($this->passwords->needsRehash($user->password_hash)) {
            $user->password_hash = $this->passwords->make($password);   // upgrade legacy Werkzeug hash on first login
            $user->save();
        }
    }

    private function requireActive(User $user, string $message): void
    {
        if (! $user->is_active) {
            throw new LoginException($message, 403);
        }
    }

    private function activeClinic(string $clinicCode, string $badMessage): Clinic
    {
        $clinic = Clinic::query()->where('clinic_code', trim($clinicCode))->first();
        if (! $clinic || $clinic->status !== 'active' || $clinic->approval_status !== 'APPROVED') {
            throw new LoginException($badMessage);
        }

        return $clinic;
    }

    private function outcome(User $user, string $role, array $claims, string $note = ''): LoginOutcome
    {
        if ($this->otp->isEnabled($user->id)) {
            $claims['note'] = $note;
            return new LoginOutcome($user, $role, $claims, $this->otp->start($user, $role, $claims));
        }

        return new LoginOutcome($user, $role, $claims);
    }
}
