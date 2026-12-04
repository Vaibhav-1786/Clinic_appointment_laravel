<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Controller;
use App\Http\Requests\Receptionist\PhoneBookingRequest;
use App\Http\Requests\Receptionist\WalkInPatientRequest;
use App\Models\Patient;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\PhoneBookingService;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Receptionist-initiated booking (phone / in person). Not the check-in queue. */
class PhoneBookingController extends Controller
{
    public function __construct(private readonly PhoneBookingService $phone) {}

    public function create(Request $request): View
    {
        $selected = null;
        if ($id = $request->session()->get('selected_patient_id')) {   // set once by walk-in registration; not readable from the URL
            $p = Patient::query()->find($id, ['id', 'full_name', 'patient_code']);
            $selected = $p ? ['id' => $p->id, 'full_name' => $p->full_name, 'patient_code' => $p->patient_code, 'family' => $this->phone->familyOf($p)] : null;
        }

        return view('receptionist.book', [
            'methods' => PhoneBookingService::METHODS, 'selected' => $selected, 'clinicId' => ActorContext::from($request)->clinicId,
            'defaultOutcome' => config('clinicconnect.appointments.phone_booking_default', 'confirm'),
        ]);
    }

    public function store(PhoneBookingRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        $patient = Patient::query()->whereIn('user_id', \App\Models\User::query()->where('is_active', 1)->select('id'))->find($d['patient_id']);
        if (! $patient) {
            return back()->withInput()->withErrors(['patient_id' => 'Patient not found. Please search again.']);
        }
        try {
            $result = $this->phone->book($request->user(), $ctx->desk(), (int) $ctx->clinicId, $patient, [
                'doctor_id' => (int) $d['doctor_id'], 'requested_date' => $d['requested_date'], 'requested_time' => $d['requested_time'],
                'reason' => $d['reason'] ?? null, 'family_member_id' => $d['family_member_id'] ?? null, 'consultation_mode' => $d['consultation_mode'] ?? 'IN_PERSON',
            ], $d['outcome'] === 'confirm', $d['method']);
        } catch (BookingException $e) {
            abort_if($e->status === BookingException::FORBIDDEN, 403, $e->getMessage());

            return back()->withInput()->with('error', $e->getMessage())->with('selected_patient_id', $patient->id);
        }

        if ($result['appointment']) {
            return redirect()->route('appointments.show', $result['appointment'])->with('status', "Appointment confirmed. Booking ID {$result['appointment']->booking_code}.");
        }

        return redirect()->to(desk_route('requests.index'))->with('status', 'Saved as a pending request. It appears in the request queue for review.');
    }

    public function registerPatient(WalkInPatientRequest $request): RedirectResponse
    {
        try {
            $patient = $this->phone->registerPatient($request->user(), $request->validated());
        } catch (BookingException $e) {
            return redirect()->to(desk_route('book.create'))->withInput()->with('error', $e->getMessage())->with('open_walkin', true);
        }

        return redirect()->to(desk_route('book.create'))->with('selected_patient_id', $patient->id)
            ->with('status', "Patient {$patient->patient_code} registered. A password-setup e-mail was sent to them. Continue with the booking below.");
    }

    public function search(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'max:100']])['q'];
        try {
            return response()->json($this->phone->searchPatients($request->user(), $q));
        } catch (BookingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function family(Request $request, int $patient): JsonResponse
    {
        $p = Patient::query()->whereIn('user_id', \App\Models\User::query()->where('is_active', 1)->select('id'))->find($patient);
        abort_if($p === null, 404);

        return response()->json($this->phone->familyOf($p));
    }
}
