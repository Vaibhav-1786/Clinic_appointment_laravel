<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\UpdateProfileRequest;
use App\Models\Appointment;
use App\Models\FamilyMember;
use App\Models\State;
use App\Services\Appointments\ClinicTime;
use App\Services\Clinics\ClinicDiscoveryService;
use App\Services\Patients\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The patient's OWN profile. There is no id in the URL: the patient is always the authenticated user's. */
class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles, private readonly ClinicDiscoveryService $locations) {}

    public function show(Request $request): View
    {
        $patient = $request->user()->patient()->with(['state:id,name', 'city:id,name', 'area:id,name'])->firstOrFail();
        $this->authorize('view', $patient);
        $today = ClinicTime::today()->toDateString();

        $byStatus = Appointment::query()->where('patient_id', $patient->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $next = Appointment::query()->where('patient_id', $patient->id)->whereIn('status', ['CONFIRMED', 'CHECKED_IN'])->whereDate('appointment_date', '>=', $today)
            ->with(['doctor:id,full_name', 'clinic:id,name'])->orderBy('appointment_date')->orderBy('appointment_time')->first();
        $recent = Appointment::query()->where('patient_id', $patient->id)->with(['doctor:id,full_name', 'clinic:id,name', 'familyMember:id,full_name'])
            ->orderByDesc('appointment_date')->orderByDesc('appointment_time')->limit(5)->get();

        return view('patient.profile.show', [
            'patient' => $patient, 'user' => $request->user(), 'byStatus' => $byStatus, 'total' => $byStatus->sum(), 'next' => $next, 'recent' => $recent,
            'familyCount' => FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->count(),
        ]);
    }

    public function edit(Request $request): View
    {
        $patient = $request->user()->patient()->with('area:id,name')->firstOrFail();   // legacy fallback for area_label
        $this->authorize('update', $patient);
        $stateId = (int) old('state_id', $patient->state_id);
        $cityId = (int) old('city_id', $patient->city_id);   // cities are state-dependent; Area is free text

        return view('patient.profile.edit', [
            'patient' => $patient, 'user' => $request->user(), 'bloodGroups' => UpdateProfileRequest::BLOOD_GROUPS,
            'states' => $this->locations->states(), 'cities' => $this->locations->cities($stateId ?: null)
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $patient = $request->user()->patient()->firstOrFail();
        $this->authorize('update', $patient);
        $this->profiles->update($patient, $request->user(), $request->validated());

        return redirect()->route('patient.profile.show')->with('status', 'Your profile was updated.');
    }
}
