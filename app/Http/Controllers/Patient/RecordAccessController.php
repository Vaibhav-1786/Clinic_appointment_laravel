<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\CrossClinicAccessLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The patient can see who looked at their records across clinics (own account only). */
class RecordAccessController extends Controller
{
    public function index(Request $request): View
    {
        $patient = $request->user()->patient;
        abort_unless($patient, 403);

        return view('patient.record-access', ['logs' => CrossClinicAccessLog::query()->with(['viewerDoctor:id,full_name', 'sourceClinic:id,name', 'viewerClinic:id,name'])
            ->where('patient_id', $patient->id)->orderByDesc('id')->paginate(30)]);
    }
}
