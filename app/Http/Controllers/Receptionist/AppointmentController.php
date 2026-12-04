<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\FiltersAppointments;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\AppointmentFilterRequest;
use App\Http\Requests\Appointments\ChangeStatusRequest;
use App\Http\Requests\Appointments\ReasonRequest;
use App\Http\Requests\Appointments\RescheduleAppointmentRequest;
use App\Models\Appointment;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use App\Services\Appointments\ReceptionistScope;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    use FiltersAppointments, HandlesBookingErrors;

    public function __construct(private readonly BookingService $booking, private readonly ReceptionistScope $scope) {}

    public function index(AppointmentFilterRequest $request): View
    {
        $ctx = ActorContext::from($request);
        $defaultSort = null;
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());

        $q = Appointment::query()->where('clinic_id', $ctx->clinicId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->with(['patient:id,full_name,patient_code', 'doctor:id,full_name', 'familyMember:id,full_name']);
        if (! $request->hasAny(['from', 'to', 'status', 'q', 'doctor_id', 'sort'])) {
            $q->whereDate('appointment_date', ClinicTime::today()->toDateString());     // default: today at this clinic
            $defaultSort = 'date_asc';
        }
        $appointments = $this->filterQuery($q, $request, true, 'appointment_date', $defaultSort)->paginate(20)->withQueryString();

        return view('receptionist.appointments.index', [
            'appointments' => $appointments,
            'doctors' => Doctor::query()->whereIn('id', ClinicDoctor::query()->where('clinic_id', $ctx->clinicId)->where('status', 'active')->select('doctor_id'))
                ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('full_name')->get(['id', 'full_name']),
            'today' => ClinicTime::today()->toDateString(),
        ]);
    }

    public function status(ChangeStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('changeStatus', $appointment);

        return $this->attempt(fn () => $this->booking->changeStatus($appointment, $request->validated('status'), $request->user()), 'Status updated.');
    }

    public function cancel(ReasonRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('cancel', $appointment);

        return $this->attempt(fn () => $this->booking->cancel($appointment, $request->user(), $request->validated('reason')), 'Appointment cancelled.');
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('reschedule', $appointment);
        $d = $request->validated();

        return $this->attempt(fn () => $this->booking->reschedule($appointment, $d['new_date'], $d['new_time'], $request->user(), $d['note'] ?? null), 'Appointment rescheduled.');
    }
}
