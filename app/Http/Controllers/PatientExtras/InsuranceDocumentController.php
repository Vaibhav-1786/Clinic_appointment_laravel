<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\InsuranceProfile;
use App\Models\Patient;
use App\Services\PatientExtras\InsuranceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InsuranceDocumentController extends Controller
{
    public function __construct(private readonly InsuranceDocumentService $svc) {}

    public function index(Request $request): View
    {
        $p = $request->user()->patient;

        return view('patient-extras.insurance-docs.index', ['profiles' => InsuranceProfile::query()->where('patient_id', $p->id)->where('is_active', 1)->get(), 'types' => InsuranceDocumentService::TYPES,
            'docs' => Document::query()->where('patient_id', $p->id)->whereNotNull('insurance_profile_id')->with('insuranceProfile')->orderByDesc('is_latest')->orderByDesc('id')->paginate(15)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['insurance_profile_id' => ['required', 'integer'], 'doc_type' => ['required', 'string'], 'expires_on' => ['nullable', 'date'], 'file' => ['required', 'file'], 'replaces' => ['nullable', 'integer']]);
        $profile = InsuranceProfile::query()->where('patient_id', $request->user()->patient->id)->findOrFail($d['insurance_profile_id']);   // someone else's profile => 404
        $old = ! empty($d['replaces']) ? Document::query()->where('patient_id', $request->user()->patient->id)->findOrFail($d['replaces']) : null;
        $this->svc->upload($request->user(), $profile, $request->file('file'), $d['doc_type'], $d['expires_on'] ?? null, $old);

        return back()->with('status', $old ? 'Document replaced. The earlier version is kept in history.' : 'Document uploaded. This is a stored copy; it is not verified by the insurer.');
    }

    public function download(Request $request, Document $document)
    {
        return $this->svc->download($request->user(), $document);
    }

    /** Receptionist: documents of a patient who has visited the logged-in clinic (PatientPolicy::view). */
    public function forPatient(Request $request, Patient $patient): View
    {
        $this->authorize('viewForPatient', [InsuranceProfile::class, $patient]);

        return view('patient-extras.insurance-docs.staff', ['patient' => $patient, 'docs' => Document::query()->where('patient_id', $patient->id)->whereNotNull('insurance_profile_id')->where('is_latest', 1)->orderByDesc('id')->get()]);
    }
}
