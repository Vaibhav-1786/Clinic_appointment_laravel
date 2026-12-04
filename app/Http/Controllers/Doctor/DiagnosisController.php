<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\DiagnosisRequest;
use App\Models\Appointment;
use App\Models\Diagnosis;
use App\Services\Clinical\DiagnosisService;
use Illuminate\Http\RedirectResponse;

class DiagnosisController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly DiagnosisService $service) {}

    public function store(DiagnosisRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('clinical', $appointment);

        return $this->attempt(fn () => $this->service->add($appointment, $request->user()->doctor, $request->user(), $request->validated()), 'Diagnosis added.')->withFragment('diagnoses');
    }

    public function update(DiagnosisRequest $request, Diagnosis $diagnosis): RedirectResponse
    {
        $this->authorize('manage', $diagnosis);

        return $this->attempt(fn () => $this->service->update($diagnosis, $request->user()->doctor, $request->user(), $request->validated()), 'Diagnosis updated.')->withFragment('diagnoses');
    }

    public function destroy(Diagnosis $diagnosis): RedirectResponse
    {
        $this->authorize('manage', $diagnosis);

        return $this->attempt(fn () => $this->service->remove($diagnosis, request()->user()->doctor, request()->user()), 'Diagnosis removed.')->withFragment('diagnoses');
    }
}
