<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\VitalsRequest;
use App\Models\Diagnosis;
use App\Models\Prescription;
use App\Services\Clinical\ClinicalException;
use App\Services\Clinical\VitalsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A patient's own health records. There is no patient id in any URL: the account decides whose data this is. */
class HealthRecordsController extends Controller
{
    public function __construct(private readonly VitalsService $vitals) {}

    public function index(Request $request): View
    {
        $patient = $request->user()->patient;
        $this->authorize('viewClinical', $patient);

        // M6c: one person at a time. Default = the account holder; `?member=` must be a family member OWNED by this account.
        $members = \App\Models\FamilyMember::query()->where('patient_id', $patient->id)->orderBy('full_name')->get(['id', 'full_name', 'allergies']);
        $memberId = null;
        $subject = $patient;
        if ($request->filled('member')) {
            $subject = $members->firstWhere('id', (int) $request->query('member'));
            abort_unless(ctype_digit((string) $request->query('member')) && $subject, 404);
            $memberId = $subject->id;
        }

        return view('patient.records.index', [
            'patient' => $patient, 'subject' => $subject, 'memberId' => $memberId, 'members' => $members,
            'vitals' => $patient->vitals()->where('family_member_id', $memberId)->orderByDesc('recorded_at')->orderByDesc('id')->limit(30)->get(),
            'diagnoses' => Diagnosis::query()->where('patient_id', $patient->id)->where('family_member_id', $memberId)->with(['appointment:id,appointment_date,booking_code', 'appointment.doctor:id,full_name'])->orderByDesc('id')->limit(50)->get(),
            'prescriptions' => Prescription::query()->where('patient_id', $patient->id)->where('family_member_id', $memberId)->where('status', '!=', 'draft')->with(['prescriptionItems:id,prescription_id,medicine_name', 'doctor:id,full_name'])->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function storeVitals(VitalsRequest $request): RedirectResponse
    {
        $patient = $request->user()->patient;
        $this->authorize('recordOwnVitals', $patient);
        try {
            $this->vitals->record($patient, null, $request->user(), $request->validated(), $request->filled('member') ? (int) $request->input('member') : null);
        } catch (ClinicalException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Reading saved.');
    }
}
