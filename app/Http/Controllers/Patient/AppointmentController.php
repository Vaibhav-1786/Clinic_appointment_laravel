<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\FiltersAppointments;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\AppointmentFilterRequest;
use App\Http\Requests\Appointments\ReasonRequest;
use App\Http\Requests\Appointments\RescheduleAppointmentRequest;
use App\Http\Requests\Appointments\StoreAppointmentRequestRequest;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\FamilyMember;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    use FiltersAppointments, HandlesBookingErrors;

    public function __construct(private readonly BookingService $booking) {}

    public function index(AppointmentFilterRequest $request): View
    {
        $patient = $request->user()->patient;
        $tab = $request->validated('tab') ?? 'appointments';

        $appointments = $this->filterQuery(
            Appointment::query()->where('patient_id', $patient->id)->with(['doctor:id,full_name,specialization', 'clinic:id,name']),
            $request, false,
        )->paginate(10, ['*'], 'appointments_page')->withQueryString();

        $requests = AppointmentRequest::query()->where('patient_id', $patient->id)
            ->when($request->validated('status'), fn ($q, $s) => $q->where('status', $s))
            ->with(['doctor:id,full_name,specialization', 'clinic:id,name'])
            ->orderByDesc('requested_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'requests_page')->withQueryString();

        return view('patient.appointments.index', compact('appointments', 'requests', 'tab'));
    }

    public function create(Request $request): View
    {
        $patient = $request->user()->patient;

        return view('patient.appointments.create', [
            'family' => FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->orderBy('full_name')->get(['id', 'full_name', 'relationship']),
            'horizon' => (int) config('clinicconnect.appointments.horizon_days'),
        ]);
    }

    public function storeRequest(StoreAppointmentRequestRequest $request): RedirectResponse
    {
        try {
            $this->booking->createRequest($request->user()->patient, $request->user(), $request->validated());
        } catch (BookingException $e) {
            return back()->withInput()->withErrors(['requested_time' => $e->getMessage()]);
        }

        return redirect()->route('patient.appointments.index', ['tab' => 'requests'])
            ->with('status', 'Your appointment request was sent. The clinic will confirm it shortly.');
    }

    public function cancelRequest(ReasonRequest $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $this->authorize('cancel', $appointmentRequest);

        return $this->attempt(fn () => $this->booking->cancelRequest($appointmentRequest, $request->user(), $request->validated('reason')), 'Your request was cancelled.');
    }

    public function cancel(ReasonRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('cancel', $appointment);

        return $this->attempt(fn () => $this->booking->cancel($appointment, $request->user(), $request->validated('reason')), 'Your appointment was cancelled.');
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('reschedule', $appointment);
        $d = $request->validated();

        return $this->attempt(fn () => $this->booking->reschedule($appointment, $d['new_date'], $d['new_time'], $request->user(), $d['note'] ?? null), 'Your appointment was rescheduled.');
    }
}
