<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Models\AppointmentWaitlistEntry;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Appointments\WaitlistService;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WaitlistController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly WaitlistService $waitlist, private readonly ReceptionistScope $scope) {}

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());
        $status = in_array($request->query('status'), ['WAITING', 'NOTIFIED', 'BOOKED', 'CANCELLED', 'EXPIRED'], true) ? $request->query('status') : null;

        $entries = AppointmentWaitlistEntry::query()->where('clinic_id', $ctx->clinicId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->when($status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->whereIn('status', ['WAITING', 'NOTIFIED']))
            ->with(['patient:id,full_name,patient_code', 'doctor:id,full_name'])
            ->orderBy('preferred_date')->orderBy('created_at')->paginate(20)->withQueryString();

        return view('receptionist.waitlist', ['entries' => $entries, 'status' => $status]);
    }

    public function notify(AppointmentWaitlistEntry $entry, Request $request): RedirectResponse
    {
        $this->authorize('notify', $entry);

        return $this->attempt(fn () => $this->waitlist->notifyManually($entry, $request->user()), 'Patient notified.');
    }
}
