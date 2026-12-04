<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\FiltersAppointments;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\AppointmentFilterRequest;
use App\Http\Requests\Appointments\ChangeStatusRequest;
use App\Models\Appointment;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    use FiltersAppointments, HandlesBookingErrors;

    public function __construct(private readonly BookingService $booking) {}

    /** The doctor's own appointments at the clinic they logged in to (never another doctor's, never another clinic's). */
    public function index(AppointmentFilterRequest $request): View
    {
        $ctx = ActorContext::from($request);
        $defaultSort = null;
        $base = Appointment::query()->where('doctor_id', $ctx->profileId)->where('clinic_id', $ctx->clinicId)
            ->with(['patient:id,full_name,patient_code', 'familyMember:id,full_name']);

        // Default view: today onwards, soonest first (a schedule), unless the doctor filters explicitly.
        if (! $request->hasAny(['from', 'to', 'status', 'q', 'sort'])) {
            $base->whereDate('appointment_date', '>=', ClinicTime::today()->toDateString());
            $defaultSort = 'date_asc';
        }
        $appointments = $this->filterQuery($base, $request, true, 'appointment_date', $defaultSort)->paginate(15)->withQueryString();

        return view('doctor.appointments.index', ['appointments' => $appointments, 'today' => ClinicTime::today()->toDateString()]);
    }

    public function status(ChangeStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('changeStatus', $appointment);

        return $this->attempt(fn () => $this->booking->changeStatus($appointment, $request->validated('status'), $request->user()), 'Status updated.');
    }
}
