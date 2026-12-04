<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClinicFilterRequest;
use App\Models\Patient;
use App\Services\Clinics\ClinicDiscoveryService;
use App\Services\Patients\PatientLocationScope;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Clinic discovery: State -> City, free-text Area, search, specialisation, clinic detail.
 * Visitors (not logged in) keep the public, all-cities behaviour. A signed-in PATIENT is always scoped to the city saved in their
 * profile: the city/state in the query string are ignored and a clinic of another city is a 404 (same as an unknown clinic).
 */
class ClinicController extends Controller
{
    public function __construct(private readonly ClinicDiscoveryService $discovery, private readonly PatientLocationScope $location) {}

    public function index(ClinicFilterRequest $request): View|RedirectResponse
    {
        $f = $request->validated();
        $patient = $this->patientOf($request);

        if ($patient !== null) {
            $city = $this->location->city($patient);
            if ($city === null) {
                return $this->completeLocation();
            }
            // Server-side scope: whatever the browser sent for state/city is replaced by the patient's own saved location.
            $f['state_id'] = (int) $city->state_id;
            $f['city_id'] = (int) $city->id;

            return view('clinics.index', [
                'clinics' => $this->discovery->search($f),
                'states' => collect(),
                'cities' => collect(),
                'specializations' => $this->discovery->specializations((int) $city->id),
                'filters' => $f,
                'patientCity' => $city,
            ]);
        }

        return view('clinics.index', [
            'clinics' => $this->discovery->search($f),
            'states' => $this->discovery->states(),
            'cities' => $this->discovery->cities($f['state_id'] ?? null),
            'specializations' => $this->discovery->specializations(),
            'filters' => $f,
            'patientCity' => null,
        ]);
    }

    public function show(Request $request, int $clinic): View|RedirectResponse
    {
        $patient = $this->patientOf($request);
        if ($patient !== null && ! $this->location->hasCity($patient)) {
            return $this->completeLocation();
        }
        $found = $this->discovery->find($clinic);
        abort_if($found === null, 404);          // inactive, unapproved and unknown clinics look identical
        abort_if($patient !== null && (int) $found[0]->city_id !== $this->location->cityId($patient), 404);   // another city: indistinguishable from "does not exist"

        return view('clinics.show', ['clinic' => $found[0], 'doctors' => $found[1]]);
    }

    /** The signed-in patient of this request, or null for visitors and for every other role. */
    private function patientOf(Request $request): ?Patient
    {
        $user = $request->user();

        return $user !== null && $user->role === 'patient' ? ($user->patient ?? null) : null;
    }

    private function completeLocation(): RedirectResponse
    {
        return redirect()->route('patient.profile.edit')->with('error', PatientLocationScope::MESSAGE_NO_CITY);
    }
}
