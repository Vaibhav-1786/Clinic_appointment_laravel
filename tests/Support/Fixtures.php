<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\Area;
use App\Models\City;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\FamilyMember;
use App\Models\DoctorAvailability;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\State;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Builds minimal rows with obviously fake data (never real patient data).
 */
class Fixtures
{
    public const PASSWORD = 'Password#12345';

    private static int $n = 0;

    public static function next(): int
    {
        return ++self::$n;
    }

    public static function user(string $role = 'patient', array $attrs = [], string $password = 'Password#12345'): User
    {
        $n = self::next();
        $user = new User(['email' => "test{$n}@example.test", 'phone' => '90000'.str_pad((string) $n, 5, '0', STR_PAD_LEFT)]);
        $user->role = $role;                      // set explicitly: `role` is not mass-assignable
        $user->password_hash = Hash::make($password);
        $user->is_active = true;
        foreach ($attrs as $k => $v) {
            $user->{$k} = $v;
        }
        $user->save();

        return $user->refresh();
    }

    public static function location(): array
    {
        $state = State::create(['name' => 'Test State '.self::next()]);
        $city = City::create(['state_id' => $state->id, 'name' => 'Test City '.self::next()]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Test Area '.self::next()]);

        return [$state, $city, $area];
    }

    public static function clinic(array $attrs = []): Clinic
    {
        [$s, $c, $a] = self::location();
        $n = self::next();

        return Clinic::create(array_merge(
            ['name' => 'Test Clinic '.$n, 'clinic_code' => 'CLN-T'.$n, 'state_id' => $s->id, 'city_id' => $c->id, 'area_id' => $a->id],
            $attrs,
        ));
    }

    public static function patient(array $userAttrs = []): Patient
    {
        $user = self::user('patient', $userAttrs);

        return Patient::create(['user_id' => $user->id, 'patient_code' => 'PAT-T'.self::next(), 'full_name' => 'Test Patient '.self::next()]);
    }

    public static function doctor(?Clinic $clinic = null, array $attrs = [], array $userAttrs = []): Doctor
    {
        $user = self::user('doctor', $userAttrs);
        $doctor = Doctor::create(array_merge(['user_id' => $user->id, 'doctor_code' => 'DOC-T'.self::next(), 'full_name' => 'Test Doctor '.self::next()], $attrs));
        if ($clinic) {
            \App\Models\ClinicDoctor::create(['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id]);
        }

        return $doctor;
    }

    public static function receptionist(Clinic $clinic, array $attrs = [], array $userAttrs = []): Receptionist
    {
        $user = self::user('receptionist', $userAttrs);

        return Receptionist::create(array_merge(['user_id' => $user->id, 'receptionist_code' => 'REC-T'.self::next(), 'full_name' => 'Test Receptionist '.self::next(), 'clinic_id' => $clinic->id], $attrs));
    }

    public static function appointment(Patient $p, Doctor $d, Clinic $c, string $date = '2030-01-15', string $time = '10:00:00', string $status = 'CONFIRMED'): Appointment
    {
        $a = new Appointment(['patient_id' => $p->id, 'doctor_id' => $d->id, 'clinic_id' => $c->id, 'appointment_date' => $date, 'appointment_time' => $time]);
        $a->status = $status;
        $a->save();

        return $a->refresh();
    }

    /** A weekly window for a doctor at a clinic. day_of_week 0 = Monday. */
    public static function window(Doctor $d, Clinic $c, int $dow, string $from, string $to, array $extra = []): DoctorAvailability
    {
        return DoctorAvailability::create(array_merge(
            ['doctor_id' => $d->id, 'clinic_id' => $c->id, 'day_of_week' => $dow, 'start_time' => $from, 'end_time' => $to], $extra,
        ));
    }

    public static function duration(Doctor $d, int $minutes): void
    {
        $d->forceFill(['appointment_duration_minutes' => $minutes])->save();
    }

    /**
     * Clinic + approved doctor (15-minute slots) with a Monday 09:00-12:00 window, plus a patient.
     * Combine with $this->travelTo('2030-01-14 08:00', Asia/Kolkata): that day is a Monday.
     *
     * @return array{0: Clinic, 1: Doctor, 2: Patient}
     */
    public static function bookable(): array
    {
        $clinic = self::clinic();
        $doctor = self::doctor($clinic);
        self::duration($doctor, 15);
        self::window($doctor, $clinic, 0, '09:00:00', '12:00:00');

        return [$clinic, $doctor, self::livesWhereClinicIs(self::patient(), $clinic)];
    }

    /**
     * Patients may only book clinics of their own saved city (PatientLocationScope), so a patient who books in a test must live
     * in the clinic's city. Returns the same patient for chaining.
     */
    public static function livesWhereClinicIs(Patient $patient, Clinic $clinic): Patient
    {
        $patient->forceFill(['state_id' => $clinic->state_id, 'city_id' => $clinic->city_id])->save();

        return $patient;
    }

    /** Ownership (patient_id) is deliberately NOT mass-assignable, so fixtures set it explicitly. */
    public static function familyMember(Patient $patient, array $attrs = []): FamilyMember
    {
        $m = new FamilyMember(array_merge(['full_name' => 'Fictional Relative '.self::next(), 'relationship' => 'Child'], $attrs));
        $m->patient_id = $patient->id;
        $m->is_active = true;
        $m->save();

        return $m->refresh();
    }
}
