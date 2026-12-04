<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Controller;
use App\Models\InsuranceProfile;
use App\Models\Patient;
use Illuminate\View\View;

/** Read-only, masked view of a patient's policies for front-desk staff (patients with an appointment at the logged-in clinic only). */
class PatientInsuranceController extends Controller
{
    public function show(Patient $patient): View
    {
        $this->authorize('viewForPatient', [\App\Models\InsuranceProfile::class, $patient]);

        return view('billing.staff-insurance', ['patient' => $patient, 'profiles' => InsuranceProfile::query()->where('patient_id', $patient->id)->where('is_active', 1)->orderByDesc('is_primary')->get()]);
    }
}
