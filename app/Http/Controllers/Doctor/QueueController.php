<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Queue\PriorityRequest;
use App\Http\Requests\Queue\TransitionRequest;
use App\Models\OpdQueueEntry;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\ClinicTime;
use App\Services\Queue\OpdQueueService;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The doctor's own queue for today at the clinic they logged in to. */
class QueueController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly OpdQueueService $queue) {}

    public function index(Request $request): View
    {
        return view('doctor.queue', $this->data($request) + ['pollSeconds' => (int) config('clinicconnect.opd.poll_seconds', 15)]);
    }

    public function board(Request $request): View
    {
        return view('doctor.queue._board', $this->data($request));
    }

    private function data(Request $request): array
    {
        $ctx = ActorContext::from($request);
        $entries = $this->queue->board((int) $ctx->clinicId, [(int) $ctx->profileId], ClinicTime::today()->toDateString());

        return [
            'entries' => $entries, 'priorities' => (array) config('clinicconnect.opd.priorities'),
            'current' => $entries->firstWhere('status', 'In Consultation') ?? $entries->firstWhere('status', 'Called'),
            'waitingCount' => $entries->where('status', 'Waiting')->count(),
        ];
    }

    public function callNext(Request $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        try {
            $e = $this->queue->callNext($ctx->user->doctor, (int) $ctx->clinicId, $request->user());
        } catch (BookingException $ex) {
            return back()->with('error', $ex->getMessage());
        }

        return back()->with('status', "Token {$e->tokenLabel()} called.");
    }

    public function transition(TransitionRequest $request, OpdQueueEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $entry);
        try {
            $e = $this->queue->transition($entry, $request->validated('status'), $request->user(), $request->validated('reason'));
        } catch (BookingException $ex) {
            return back()->with('error', $ex->getMessage());
        }
        if ($e->status === 'In Consultation' && $e->appointment_id) {
            return redirect()->route('doctor.consultation.show', $e->appointment_id)->with('status', "Consultation started for token {$e->tokenLabel()}.");
        }

        return back()->with('status', 'Queue updated.');
    }

    public function priority(PriorityRequest $request, OpdQueueEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $entry);

        return $this->attempt(fn () => $this->queue->changePriority($entry, $request->validated('priority'), $request->validated('reason'), $request->user()), 'Priority updated and recorded.');
    }
}
