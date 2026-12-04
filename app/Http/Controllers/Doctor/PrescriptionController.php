<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\FinalizePrescriptionRequest;
use App\Http\Requests\Clinical\PrescriptionHeaderRequest;
use App\Http\Requests\Clinical\PrescriptionItemRequest;
use App\Http\Requests\Clinical\ReasonRequest;
use App\Models\Appointment;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PrescriptionController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly PrescriptionService $service) {}

    /** Start (or reuse) the draft for this appointment. */
    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('clinical', $appointment);

        return $this->attempt(fn () => $this->service->draftFor($appointment, $request->user()->doctor, $request->user()), 'Prescription draft ready.')->withFragment('prescription');
    }

    public function updateHeader(PrescriptionHeaderRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->authorize('edit', $prescription);

        return $this->attempt(fn () => $this->service->updateHeader($prescription, $request->user()->doctor, $request->validated()), 'Prescription details saved.')->withFragment('prescription');
    }

    public function addItem(PrescriptionItemRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->authorize('edit', $prescription);

        return $this->attempt(fn () => $this->service->addItem($prescription, $request->user()->doctor, $request->user(), $request->validated()), 'Medicine added.')->withFragment('prescription');
    }

    public function removeItem(Request $request, Prescription $prescription, PrescriptionItem $item): RedirectResponse
    {
        $this->authorize('edit', $prescription);

        return $this->attempt(fn () => $this->service->removeItem($prescription, $item, $request->user()->doctor), 'Medicine removed.')->withFragment('prescription');
    }

    public function discard(Request $request, Prescription $prescription): RedirectResponse
    {
        $this->authorize('edit', $prescription);
        try {
            $this->service->discardDraft($prescription, $request->user()->doctor, $request->user());
        } catch (\App\Services\Clinical\ClinicalException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('doctor.consultation.show', $prescription->appointment_id)->with('status', 'Draft discarded.');
    }

    public function finalize(FinalizePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->authorize('edit', $prescription);

        return $this->attempt(fn () => $this->service->finalize($prescription, $request->user()->doctor, $request->user(), $request->boolean('acknowledge'), $request->input('ack_reason')), 'Prescription finalized. It can no longer be edited.')->withFragment('prescription');
    }

    public function cancel(ReasonRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->authorize('cancel', $prescription);

        return $this->attempt(fn () => $this->service->cancel($prescription, $request->user()->doctor, $request->user(), $request->validated('reason')), 'Prescription cancelled.')->withFragment('prescription');
    }
}
