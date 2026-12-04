<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\VitalsRequest;
use App\Models\Appointment;
use App\Services\Clinical\VitalsService;
use Illuminate\Http\RedirectResponse;

/** Staff (doctor / receptionist) recording vitals for an appointment they may access. The patient comes from the appointment, never from input. */
class VitalsController extends Controller
{
    public function __construct(private readonly VitalsService $vitals) {}

    public function store(VitalsRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('recordVitals', $appointment);
        $user = $request->user();

        try {
            $this->vitals->record($appointment->patient, $appointment, $user, $request->validated());
        } catch (\App\Services\Clinical\ClinicalException $e) {
            return $this->back($user, $appointment)->withInput()->with('error', $e->getMessage());
        }

        return $this->back($user, $appointment)->with('status', 'Vitals recorded.');
    }

    private function back($user, Appointment $appointment): RedirectResponse
    {
        return $user->role === 'doctor' ? redirect()->route('doctor.consultation.show', $appointment)->withFragment('vitals') : redirect()->route('appointments.show', $appointment);
    }
}
