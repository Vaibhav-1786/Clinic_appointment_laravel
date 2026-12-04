<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Diagnosis;
use App\Models\Prescription;
use App\Models\SecondOpinionRequest;
use App\Models\Vital;
use App\Services\PatientExtras\SecondOpinionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecondOpinionController extends Controller
{
    public function __construct(private readonly SecondOpinionService $svc) {}

    public function index(Request $request): View
    {
        return view('patient-extras.second-opinion.index', ['requests' => SecondOpinionRequest::query()->where('patient_id', $request->user()->patient->id)->with('targetDoctor')->orderByDesc('id')->paginate(15)]);
    }

    public function create(Request $request): View
    {
        $patient = $request->user()->patient;
        $appt = $request->query('appointment') ? Appointment::query()->where('patient_id', $patient->id)->with('doctor')->findOrFail((int) $request->query('appointment')) : null;
        $same = fn ($q) => $q->whereHas('appointment', fn ($a) => $a->where('patient_id', $patient->id)->where('family_member_id', $appt?->family_member_id)->when($appt && $appt->family_member_id === null, fn ($b) => $b->whereNull('family_member_id')));

        return view('patient-extras.second-opinion.create', [
            'appointments' => Appointment::query()->where('patient_id', $patient->id)->with('doctor')->orderByDesc('appointment_date')->limit(30)->get(), 'appointment' => $appt,
            'doctors' => $appt ? $this->svc->eligibleDoctors((int) $appt->doctor_id) : collect(),
            'diagnoses' => $appt ? $same(Diagnosis::query()->where('patient_id', $patient->id))->get() : collect(),
            'prescriptions' => $appt ? $same(Prescription::query()->where('patient_id', $patient->id)->where('status', 'finalized')->with('prescriptionItems'))->get() : collect(),
            'vitals' => $appt ? $same(Vital::query()->where('patient_id', $patient->id)->whereNotNull('appointment_id'))->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['appointment_id' => ['required', 'integer'], 'target_doctor_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:2000'],
            'records' => ['nullable', 'array'], 'records.*' => ['string', 'max:30'], 'consent' => ['accepted']]);
        $r = $this->svc->submit($request->user()->patient, $request->user(), $d);

        return redirect()->route('patient.second-opinions.show', $r)->with('status', 'Request sent. This is a record review, not an emergency service.');
    }

    public function show(Request $request, SecondOpinionRequest $secondOpinion): View
    {
        abort_unless((int) $secondOpinion->patient_id === (int) $request->user()->patient->id, 403);

        return view('patient-extras.second-opinion.show', ['r' => $secondOpinion->load('targetDoctor'), 'shared' => $secondOpinion->hasMany(\App\Models\SecondOpinionRecord::class, 'request_id')->get()]);
    }

    public function cancel(Request $request, SecondOpinionRequest $secondOpinion): RedirectResponse
    {
        $this->svc->cancel($request->user(), $secondOpinion);

        return redirect()->route('patient.second-opinions.index')->with('status', 'Request cancelled and its sharing consent withdrawn.');
    }
}
