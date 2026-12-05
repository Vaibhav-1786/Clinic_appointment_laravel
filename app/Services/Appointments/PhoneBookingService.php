<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\FamilyMember;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Patients\PatientCodeGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Receptionist-initiated (phone / in-person) booking. It adds NO booking logic of its own:
 * every appointment is created by BookingService (locked, interval-overlap-checked, with status history).
 *
 * The original application had no such flow (receptionists could only approve patient requests), so the
 * rules here are new:
 *  - the receptionist chooses explicitly: CONFIRM NOW (request + reservation + approval in one transaction) or
 *    SAVE AS PENDING (a normal request that still goes through review). Nothing is confirmed implicitly;
 *  - the booking method (phone / in person) is recorded in the status history note and the audit log, because the
 *    original schema has no booking-source column (and none was added);
 *  - the doctor must be inside the receptionist's clinic AND doctor-access scope (ALL / DEPARTMENT / SPECIFIC).
 */
class PhoneBookingService
{
    public const METHODS = ['phone' => 'Phone call', 'in_person' => 'In person'];

    public function __construct(
        private readonly BookingService $booking,
        private readonly ReceptionistScope $scope,
        private readonly PatientCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Minimal-exposure patient look-up. The original returned up to 50 full patient rows (name, phone, ...) to any
     * receptionist for any query. Here: at least 3 characters, 10 results, no e-mail, phone masked to its last 4 digits,
     * birth YEAR only. The search term is never written to the audit log.
     *
     * @return list<array{id:int,full_name:string,patient_code:string,phone:string,birth_year:?int}>
     */
    public function searchPatients(User $actor, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 3) {
            throw new BookingException('Type at least 3 characters to search.');
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        $rows = Patient::query()->leftJoin('users', 'users.id', '=', 'patients.user_id')
            ->where(fn ($w) => $w->where('patients.full_name', 'like', $like)->orWhere('patients.patient_code', 'like', $like)->orWhere('users.phone', 'like', $like))
            ->where(fn ($w) => $w->whereNull('users.id')->orWhere('users.is_active', 1))
            ->orderBy('patients.full_name')->limit(10)
            ->get(['patients.id', 'patients.full_name', 'patients.patient_code', 'patients.dob', 'users.phone']);
        $this->audit->log($actor->id, 'receptionist', 'PATIENT_SEARCHED', 'results='.$rows->count());

        return $rows->map(fn ($p) => [
            'id' => $p->id, 'full_name' => $p->full_name, 'patient_code' => $p->patient_code,
            'phone' => $this->maskPhone($p->phone), 'birth_year' => $p->dob ? (int) substr((string) $p->dob, 0, 4) : null,
        ])->all();
    }

    /** Active family members of one patient (names + relationship only), for the "who is it for" choice. */
    public function familyOf(Patient $patient): array
    {
        return FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->orderBy('full_name')
            ->get(['id', 'full_name', 'relationship'])->map(fn ($f) => $f->only(['id', 'full_name', 'relationship']))->all();
    }

    /**
     * Register a walk-in / phone patient. The receptionist NEVER chooses or sees a password: the account gets a random
     * unusable one and the patient receives a password-reset link by e-mail (the original asked the receptionist to type one).
     * An existing e-mail is never duplicated.
     *
     * @throws BookingException when the e-mail already belongs to an account, or the phone matches (unless confirmed)
     */
    public function registerPatient(User $actor, array $d): Patient
    {
        $email = trim((string) $d['email']);
        $phone = trim((string) $d['mobile']);

        if (User::query()->where('email', $email)->exists()) {
            throw new BookingException('An account with this e-mail already exists. Search for the patient and select them instead of registering again.', BookingException::CONFLICT);
        }
        if (empty($d['confirm_new_person']) && User::query()->where('role', User::ROLE_PATIENT)->where('phone', $phone)->exists()) {
            throw new BookingException('A patient with this mobile number already exists. Search for them first; if this is a different person sharing the number, tick the confirmation box.', BookingException::CONFLICT);
        }

        $patient = DB::transaction(function () use ($d, $email, $phone) {
            $user = new User(['email' => $email, 'phone' => $phone]);
            $user->role = User::ROLE_PATIENT;
            $user->password_hash = Hash::make(Str::random(48));       // unusable until the patient sets one via the e-mailed link
            $user->is_active = true;
            $user->save();

            return Patient::create([
                'user_id' => $user->id, 'patient_code' => $this->codes->generate(), 'full_name' => trim($d['full_name']),
                'dob' => $d['dob'] ?? null, 'gender' => $d['gender'] ?? null, 'address' => $d['address'] ?? null,
            ]);
        });
        $this->audit->log($actor->id, 'receptionist', 'PATIENT_REGISTERED', "Patient {$patient->patient_code} registered by staff");

        try {
            Password::sendResetLink(['email' => $email, 'is_active' => 1]);
        } catch (Throwable $e) {
            Log::error('Walk-in patient reset e-mail failed', ['patient_id' => $patient->id, 'exception' => $e::class]);   // registration still stands
        }

        return $patient;
    }

    /**
     * @param  array{doctor_id:int,requested_date:string,requested_time:string,reason?:?string,family_member_id?:?int,consultation_mode?:?string}  $d
     * @return array{appointment: ?Appointment, request: ?AppointmentRequest}
     */
    public function book(User $actor, Receptionist $rec, int $clinicId, Patient $patient, array $d, bool $confirmNow, string $method): array
    {
        if (! isset(self::METHODS[$method])) {
            throw new BookingException('Please choose how the booking was received (phone or in person).');
        }
        if (! $this->scope->canManageDoctor($rec, $clinicId, (int) $d['doctor_id'])) {
            throw new BookingException('You are not allowed to book for this doctor.', BookingException::FORBIDDEN);
        }
        $data = $d + ['clinic_id' => $clinicId];
        $label = self::METHODS[$method];

        if ($confirmNow) {
            $appt = $this->booking->bookConfirmedForPatient($patient, $actor, $rec->id, $data, "Booked by receptionist ({$label}) and confirmed");

            return ['appointment' => $appt, 'request' => null];
        }
        $request = $this->booking->createRequest($patient, $actor, $data);
        $this->audit->log($actor->id, 'receptionist', 'APPOINTMENT_REQUEST_BY_STAFF', "Request #{$request->id} - received by {$label}, saved as pending");

        return ['appointment' => null, 'request' => $request];
    }

    private function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return $digits === '' ? '—' : '••••'.substr($digits, -4);
    }
}
