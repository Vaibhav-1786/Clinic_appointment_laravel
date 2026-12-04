<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\UpdateConsultationFeeRequest;
use App\Services\Clinics\DoctorFeeService;
use Illuminate\Http\RedirectResponse;

/** A doctor edits their own consultation fee (doctors.consultation_fee, the single authoritative fee). No id is accepted from the client. */
class ConsultationFeeController extends Controller
{
    public function __construct(private readonly DoctorFeeService $fees) {}

    public function update(UpdateConsultationFeeRequest $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;           // the signed-in doctor's own profile, never a request parameter
        abort_if($doctor === null, 403);

        [$old, $new] = $this->fees->update($doctor, $request->user(), (string) $request->validated('consultation_fee'));

        if ($old === $new) {
            return redirect()->route('doctor.dashboard')->with('status', 'Your consultation fee is already '.DoctorFeeService::label($new).'. Nothing was changed.');
        }
        $shown = DoctorFeeService::usable($new) === null ? 'not set (patients will see "Fee not available")' : DoctorFeeService::label($new);

        return redirect()->route('doctor.dashboard')->with('status', 'Consultation fee updated: '.$shown.'. Patient screens and new billing suggestions use it right away; existing invoices are not changed.');
    }
}
