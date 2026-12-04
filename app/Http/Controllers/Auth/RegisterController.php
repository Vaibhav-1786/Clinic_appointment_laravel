<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterPatientRequest;
use App\Models\Patient;
use App\Models\State;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Auth\PasswordService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['states' => State::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(RegisterPatientRequest $request, PasswordService $passwords, LoginService $login, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        [$user, $patient] = DB::transaction(function () use ($data, $passwords) {
            $user = new User(['email' => $data['email'], 'phone' => $data['mobile']]);
            $user->role = User::ROLE_PATIENT;               // fixed: never taken from input
            $user->password_hash = $passwords->make($data['password']);
            $user->is_active = true;
            $user->save();

            $patient = Patient::create([
                'user_id' => $user->id,
                'patient_code' => $this->newPatientCode(),
                'full_name' => $data['full_name'],
                'dob' => $data['dob'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'state_id' => $data['state_id'] ?? null,
                'city_id' => $data['city_id'] ?? null,
                'area_name' => $data['area_name'] ?? null,
                'blood_group' => $data['blood_group'] ?? null,
                'allergies' => $data['allergies'] ?? null,
                'emergency_contact' => $data['emergency_contact'] ?? null,
            ]);

            return [$user, $patient];
        });

        $audit->log($user->id, 'patient', 'REGISTER', "Patient {$patient->patient_code} registered");
        $login->complete($request, $user, 'patient', ['profile_id' => $patient->id, 'clinic_id' => null]);

        return redirect()->route('dashboard')->with('status', 'Welcome to ClinicConnect! Your patient ID is '.$patient->patient_code.'.');
    }

    /** Same "PAT" + 6 digits format as the original, with a collision check. */
    private function newPatientCode(): string
    {
        do {
            $code = 'PAT'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Patient::query()->where('patient_code', $code)->exists());

        return $code;
    }
}
