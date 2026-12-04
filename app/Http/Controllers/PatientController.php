<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only patient record summary. Authorization is enforced by PatientPolicy (never by hiding links). */
class PatientController extends Controller
{
    public function show(Request $request, Patient $patient, AuditLogger $audit): View
    {
        $this->authorize('view', $patient);

        if ((int) $patient->user_id !== (int) $request->user()->id) {
            $audit->log($request->user()->id, $request->user()->role, 'PATIENT_RECORD_VIEWED', "patient_id={$patient->id}");   // ids only, no medical content
        }

        return view('patients.show', ['patient' => $patient->load('user:id,email,phone')]);
    }
}
