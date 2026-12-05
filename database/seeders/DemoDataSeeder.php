<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\City;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictional demo data for local development (all names/emails are made up; @example.test).
 * Refuses to run in production. Passwords are random and printed ONCE, or taken from
 * SEED_DEMO_PASSWORD if you set it. Re-running is safe (rows are looked up by unique keys).
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoDataSeeder must never run in production.');
        }

        $password = config('clinicconnect.seed_demo_password') ?: Str::password(16, symbols: false);

        DB::transaction(function () use ($password) {
            $state = State::firstOrCreate(['name' => 'Demo State']);
            $city = City::firstOrCreate(['state_id' => $state->id, 'name' => 'Demo City']);
            $area = Area::firstOrCreate(['city_id' => $city->id, 'name' => 'Demo Area']);

            $clinic = Clinic::firstOrCreate(
                ['clinic_code' => 'CLN-000001'],
                ['name' => 'Demo Clinic', 'state_id' => $state->id, 'city_id' => $city->id, 'area_id' => $area->id],
            );

            $admin = $this->user('admin', 'admin@example.test', $password);

            $docUser = $this->user('doctor', 'doctor@example.test', $password);
            $doctor = Doctor::firstOrCreate(['doctor_code' => 'DOC-000001'], ['user_id' => $docUser->id, 'full_name' => 'Dr. Demo Doctor', 'specialization' => 'General Medicine']);
            ClinicDoctor::firstOrCreate(['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id]);
            $doctor->forceFill(['appointment_duration_minutes' => 15, 'verification_status' => 'APPROVED'])->save();
            foreach (range(0, 6) as $dow) {       // demo only: open 09:00-13:00 every day so a local install can book immediately
                DoctorAvailability::firstOrCreate(['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'day_of_week' => $dow, 'start_time' => '09:00:00'], ['end_time' => '13:00:00']);
            }

            $recUser = $this->user('receptionist', 'receptionist@example.test', $password);
            Receptionist::firstOrCreate(['receptionist_code' => 'REC-000001'], ['user_id' => $recUser->id, 'full_name' => 'Demo Receptionist', 'clinic_id' => $clinic->id]);

            $patUser = $this->user('patient', 'patient@example.test', $password);
            Patient::firstOrCreate(['patient_code' => 'PAT000001'], ['user_id' => $patUser->id, 'full_name' => 'Demo Patient']);
        });

        $this->command?->warn('Demo logins (fictional). Password for every account: '.$password);
        $this->command?->table(['Role', 'Login'], [
            ['patient', 'patient@example.test'],
            ['doctor', 'Doctor ID DOC-000001 + Clinic ID CLN-000001'],
            ['receptionist', 'Receptionist ID REC-000001 + Clinic ID CLN-000001'],
            ['admin', 'admin@example.test'],
        ]);
    }

    private function user(string $role, string $email, string $password): User
    {
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = new User(['email' => $email]);
            $user->role = $role;
            $user->password_hash = Hash::make($password);
            $user->is_active = true;
            $user->save();
        }

        return $user;
    }
}
