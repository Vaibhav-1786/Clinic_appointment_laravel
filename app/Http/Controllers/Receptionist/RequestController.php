<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\FiltersAppointments;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\AppointmentFilterRequest;
use App\Http\Requests\Appointments\ReasonRequest;
use App\Http\Requests\Appointments\RescheduleAppointmentRequest;
use App\Models\AppointmentRequest;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ReceptionistScope;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RequestController extends Controller
{
    use FiltersAppointments, HandlesBookingErrors;

    public function __construct(private readonly BookingService $booking, private readonly ReceptionistScope $scope) {}

    public function index(AppointmentFilterRequest $request): View
    {
        $ctx = ActorContext::from($request);
        $defaultSort = null;
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());

        $q = AppointmentRequest::query()->where('clinic_id', $ctx->clinicId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->with(['patient:id,full_name,patient_code', 'doctor:id,full_name', 'familyMember:id,full_name']);
        if (! $request->hasAny(['status', 'from', 'to', 'q', 'doctor_id', 'sort'])) {
            $q->whereIn('status', BookingService::OPEN_REQUEST_STATUSES);      // default: the work queue
            $defaultSort = 'date_asc';
        }
        $requests = $this->filterQuery($q, $request, true, 'requested_date', $defaultSort)->paginate(15)->withQueryString();

        return view('receptionist.requests.index', ['requests' => $requests, 'doctors' => $this->doctorOptions($ctx, $allowed)]);
    }

    public function approve(AppointmentRequest $appointmentRequest, \Illuminate\Http\Request $request): RedirectResponse
    {
        $this->authorize('manage', $appointmentRequest);
        $ctx = ActorContext::from($request);
        try {
            $appt = $this->booking->approveRequest($appointmentRequest, $request->user(), $ctx->desk()->id);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Approved. Booking ID {$appt->booking_code}.");
    }

    public function reject(ReasonRequest $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $this->authorize('manage', $appointmentRequest);

        return $this->attempt(fn () => $this->booking->rejectRequest($appointmentRequest, $request->user(), ActorContext::from($request)->desk()->id, $request->validated('reason')), 'Request rejected.');
    }

    public function reschedule(RescheduleAppointmentRequest $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $this->authorize('manage', $appointmentRequest);
        $d = $request->validated();

        return $this->attempt(fn () => $this->booking->rescheduleRequest($appointmentRequest, $request->user(), ActorContext::from($request)->desk()->id, $d['new_date'], $d['new_time']), 'Request rescheduled. It still needs to be approved.');
    }

    public function cancel(ReasonRequest $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $this->authorize('cancel', $appointmentRequest);

        return $this->attempt(fn () => $this->booking->cancelRequest($appointmentRequest, $request->user(), $request->validated('reason')), 'Request cancelled.');
    }

    private function doctorOptions(ActorContext $ctx, ?array $allowed)
    {
        return \App\Models\Doctor::query()
            ->whereIn('id', \App\Models\ClinicDoctor::query()->where('clinic_id', $ctx->clinicId)->where('status', 'active')->select('doctor_id'))
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('full_name')->get(['id', 'full_name']);
    }
}
