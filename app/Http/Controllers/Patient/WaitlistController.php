<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\JoinWaitlistRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\FamilyMember;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\WaitlistService;
use App\Services\Patients\PatientLocationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WaitlistController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly WaitlistService $waitlist, private readonly PatientLocationScope $location) {}

    public function index(Request $request): View
    {
        $patient = $request->user()->patient;

        return view('patient.waitlist.index', [
            'hasCity' => $this->location->hasCity($patient),
            'entries' => AppointmentWaitlistEntry::query()->where('patient_id', $patient->id)->with(['doctor:id,full_name', 'clinic:id,name'])
                ->orderByDesc('preferred_date')->orderByDesc('id')->paginate(10)->withQueryString(),
            'family' => FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->orderBy('full_name')->get(['id', 'full_name']),
        ]);
    }

    public function store(JoinWaitlistRequest $request): RedirectResponse
    {
        return $this->attempt(fn () => $this->waitlist->join($request->user()->patient, $request->user(), $request->validated()), "You're on the waitlist. We'll notify you when a slot opens.");
    }

    public function cancel(AppointmentWaitlistEntry $entry, Request $request): RedirectResponse
    {
        $this->authorize('cancel', $entry);

        return $this->attempt(fn () => $this->waitlist->cancel($entry, $request->user()), 'You left the waitlist.');
    }

    public function claim(AppointmentWaitlistEntry $entry, Request $request): RedirectResponse
    {
        $this->authorize('claim', $entry);
        try {
            $appointment = $this->waitlist->claim($entry, $request->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! $appointment) {
            return back()->with('error', 'Sorry, that slot was just taken. You are back on the waitlist.');
        }

        return redirect()->route('appointments.show', $appointment)->with('status', 'Slot claimed - your appointment is confirmed.');
    }
}
