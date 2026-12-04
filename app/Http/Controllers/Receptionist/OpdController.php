<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Queue\PriorityRequest;
use App\Http\Requests\Queue\TransitionRequest;
use App\Http\Requests\Queue\WalkInRequest;
use App\Models\Appointment;
use App\Models\OpdQueueEntry;
use App\Models\Patient;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Queue\OpdQueueService;
use App\Services\Queue\WalkInNoSlotException;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Receptionist OPD actions: walk-in registration, check-in, status/priority changes, token detail and slip. */
class OpdController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly OpdQueueService $queue, private readonly ReceptionistScope $scope) {}

    public function walkIn(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $selected = null;
        if ($id = $request->session()->get('selected_patient_id')) {
            $p = Patient::query()->find($id, ['id', 'full_name', 'patient_code']);
            $selected = $p ? ['id' => $p->id, 'full_name' => $p->full_name, 'patient_code' => $p->patient_code] : null;
        }

        return view('receptionist.opd.walk-in', [
            'doctors' => QueueController::doctorOptionsFor($ctx->clinicId, $this->scope->allowedDoctorIds($ctx->desk())),
            'priorities' => (array) config('clinicconnect.opd.priorities'), 'selected' => $selected,
            'slots' => session('walkin_slots', []),
        ]);
    }

    public function store(WalkInRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        $d['allow_unbooked'] = $request->boolean('allow_unbooked');
        $d['confirm_new_person'] = $request->boolean('confirm_new_person');
        try {
            $r = $this->queue->registerWalkIn($request->user(), $ctx->desk(), (int) $ctx->clinicId, $d);
        } catch (WalkInNoSlotException $e) {
            $slots = $this->queue->freeSlotsToday((int) $d['doctor_id'], (int) $ctx->clinicId);

            return back()->withInput()->with('no_slot', true)->with('walkin_slots', $slots)->with('error', $e->getMessage().' Choose another free slot today, keep the visitor as an unbooked walk-in, or book another day.');
        } catch (BookingException $e) {
            abort_if($e->status === BookingException::FORBIDDEN, 403, $e->getMessage());

            return back()->withInput()->with('error', $e->getMessage());
        }
        $msg = $r['booked']
            ? "Token {$r['entry']->tokenLabel()} issued. Appointment {$r['appointment']->booking_code} booked and checked in."
            : "Token {$r['entry']->tokenLabel()} issued as an UNBOOKED walk-in (no appointment yet, so it cannot be invoiced until scheduling is resolved).";

        return redirect()->to(desk_route('opd.show', $r['entry']))->with('status', $msg);
    }

    public function checkIn(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('changeStatus', $appointment);
        $f = $request->validate(['priority' => ['nullable', 'string', 'in:'.implode(',', array_keys((array) config('clinicconnect.opd.priorities')))], 'reason' => ['nullable', 'string', 'max:255']]);
        try {
            $e = $this->queue->checkIn($appointment, $request->user(), $f['priority'] ?? 'normal', $f['reason'] ?? null);
        } catch (BookingException $ex) {
            return back()->with('error', $ex->getMessage());
        }

        return back()->with('status', "Checked in. Token {$e->tokenLabel()}.");
    }

    public function show(OpdQueueEntry $entry): View
    {
        $this->authorize('view', $entry);
        $entry->load(['patient:id,full_name,patient_code', 'doctor:id,full_name', 'clinic:id,name,clinic_code', 'appointment', 'history.actor:id,role']);
        $ctx = ActorContext::from(request());

        return view('receptionist.opd.show', [
            'entry' => $entry, 'priorities' => (array) config('clinicconnect.opd.priorities'),
            'allowedTo' => OpdQueueService::transitionsFor(request()->user())[$entry->status] ?? [],
            'slots' => $entry->appointment_id === null && $entry->patient_id && $entry->isActive() ? $this->queue->freeSlotsToday($entry->doctor_id, (int) $ctx->clinicId) : [],
        ]);
    }

    public function slip(OpdQueueEntry $entry): View
    {
        $this->authorize('view', $entry);
        $entry->load(['doctor:id,full_name', 'clinic:id,name,clinic_code', 'appointment:id,booking_code,appointment_time']);

        return view('receptionist.opd.slip', ['entry' => $entry]);
    }

    public function transition(TransitionRequest $request, OpdQueueEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $entry);

        return $this->attempt(fn () => $this->queue->transition($entry, $request->validated('status'), $request->user(), $request->validated('reason')), 'Queue updated.');
    }

    public function priority(PriorityRequest $request, OpdQueueEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $entry);

        return $this->attempt(fn () => $this->queue->changePriority($entry, $request->validated('priority'), $request->validated('reason'), $request->user()), 'Priority updated and recorded.');
    }

    public function resolve(Request $request, OpdQueueEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $entry);
        $f = $request->validate(['slot_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/']]);
        $ctx = ActorContext::from($request);
        try {
            $this->queue->resolveUnbooked($entry, $request->user(), $ctx->desk(), $f['slot_time'] ?? null);
        } catch (WalkInNoSlotException $e) {
            return back()->with('error', $e->getMessage().' Use "Book for a patient" for another day, then cancel this unbooked visit.');
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Appointment booked and linked. The visit can now be started and invoiced.');
    }
}
