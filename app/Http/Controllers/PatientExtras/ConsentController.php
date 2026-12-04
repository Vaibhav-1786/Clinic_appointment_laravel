<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\PatientConsent;
use App\Services\PatientExtras\ConsentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConsentController extends Controller
{
    public function __construct(private readonly ConsentService $svc) {}

    public function index(Request $request): View
    {
        return view('patient-extras.consents.index', ['consents' => PatientConsent::query()->where('patient_id', $request->user()->patient->id)->with('doctor')->orderByDesc('id')->paginate(15)]);
    }

    public function create(): View
    {
        return view('patient-extras.consents.create', ['doctors' => Doctor::query()->where('is_active', 1)->where('verification_status', 'APPROVED')->orderBy('full_name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['purpose' => ['required', 'string'], 'categories' => ['required', 'array'], 'categories.*' => ['string'], 'recipient_doctor_id' => ['required', 'integer'], 'expires_at' => ['nullable', 'date']]);
        $this->svc->grant($request->user()->patient, $request->user(), $d);

        return redirect()->route('patient.consents.index')->with('status', 'Consent recorded. You can withdraw it at any time.');
    }

    public function show(Request $request, PatientConsent $consent): View
    {
        abort_unless((int) $consent->patient_id === (int) $request->user()->patient->id, 403);

        return view('patient-extras.consents.show', ['consent' => $consent->load('doctor'), 'events' => $consent->events()->orderBy('id')->get()]);
    }

    public function withdraw(Request $request, PatientConsent $consent): RedirectResponse
    {
        abort_unless((int) $consent->patient_id === (int) $request->user()->patient->id, 403);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:250']]);
        $this->svc->withdraw($consent, $request->user(), $d['reason'] ?? null);

        return redirect()->route('patient.consents.show', $consent)->with('status', 'Consent withdrawn. Future access under it is blocked; the history is kept.');
    }
}
