<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\OpdQueueEntry;
use App\Services\Appointments\ClinicTime;
use App\Services\Queue\OpdQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A patient sees ONLY their own token(s): number, status, patients ahead and the number being served. Never another patient's identity. */
class QueueController extends Controller
{
    public function __construct(private readonly OpdQueueService $queue) {}

    public function index(Request $request): View
    {
        return view('patient.queue', ['items' => $this->items($request), 'pollSeconds' => (int) config('clinicconnect.opd.poll_seconds', 15)]);
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->items($request));
    }

    private function items(Request $request): array
    {
        $patient = $request->user()->patient;
        if (! $patient) {
            return [];
        }

        return OpdQueueEntry::query()->where('patient_id', $patient->id)->where('queue_date', ClinicTime::today()->toDateString())->with('doctor:id,full_name')->orderBy('id')->get()
            ->map(fn ($e) => $this->queue->statusFor($e))->all();
    }
}
