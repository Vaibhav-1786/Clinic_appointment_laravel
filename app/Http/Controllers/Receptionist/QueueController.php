<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\OpdQueueEntry;
use App\Services\Appointments\ClinicTime;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Queue\OpdQueueService;
use App\Support\ActorContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Receptionist OPD dashboard (Milestone 8 extends the Milestone 4 page; it is the same route and the same data).
 * Token queue = opd_queue rows of today. The appointment lists of Milestone 4 are still computed (waiting / inConsultation / upcoming)
 * because "Expected today" still needs the not-yet-checked-in appointments.
 */
class QueueController extends Controller
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly OpdQueueService $queue) {}

    public function index(Request $request): View
    {
        return view('receptionist.queue', $this->data($request) + ['pollSeconds' => (int) config('clinicconnect.opd.poll_seconds', 15)]);
    }

    /** HTML fragment for the live refresh (server-rendered, so every value is escaped by Blade). */
    public function board(Request $request): View
    {
        return view('receptionist.opd._board', $this->data($request));
    }

    private function data(Request $request): array
    {
        $ctx = ActorContext::from($request);
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());
        $today = ClinicTime::today()->toDateString();
        $f = $request->validate(['doctor_id' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:100']]);

        $base = Appointment::query()->where('clinic_id', $ctx->clinicId)->whereDate('appointment_date', $today)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->with(['patient:id,full_name,patient_code', 'doctor:id,full_name']);

        $entries = $this->queue->board($ctx->clinicId, $allowed, $today);
        if (! empty($f['doctor_id'])) {
            $entries = $entries->where('doctor_id', (int) $f['doctor_id']);
        }
        if (! empty($f['status'])) {
            $entries = $entries->where('status', $f['status']);
        }
        if (! empty($f['q'])) {
            $needle = mb_strtolower(trim($f['q']));
            $entries = $entries->filter(fn ($e) => str_contains(mb_strtolower($e->displayName()), $needle) || str_contains($e->tokenLabel(), ltrim($needle, '0')) || ($e->appointment && str_contains(mb_strtolower((string) $e->appointment->booking_code), $needle)));
        }
        $upcoming = (clone $base)->where('status', 'CONFIRMED')->orderBy('appointment_time')->get();
        $withEntry = OpdQueueEntry::query()->where('queue_date', $today)->whereIn('appointment_id', (clone $base)->where('status', 'CHECKED_IN')->select('id'))->pluck('appointment_id')->all();

        return [
            'entries' => $entries->values(), 'today' => $today, 'filters' => $f,
            'doctors' => $this->doctorOptions($ctx->clinicId, $allowed),
            'upcoming' => $upcoming,
            // Milestone 4 lists, kept for compatibility: appointments waiting / in consultation
            'waiting' => (clone $base)->where('status', 'CHECKED_IN')->orderBy('appointment_time')->get(),
            'inConsultation' => (clone $base)->where('status', 'IN_CONSULTATION')->orderBy('appointment_time')->get(),
            'untokened' => (clone $base)->where('status', 'CHECKED_IN')->whereNotIn('id', $withEntry)->orderBy('appointment_time')->get(),
            'priorities' => (array) config('clinicconnect.opd.priorities'),
        ];
    }

    /** @return \Illuminate\Support\Collection<int,Doctor> doctors of this clinic the receptionist may manage */
    public static function doctorOptionsFor(int $clinicId, ?array $allowed)
    {
        $ids = ClinicDoctor::query()->where('clinic_id', $clinicId)->where('status', 'active')->pluck('doctor_id');

        return Doctor::query()->whereIn('id', $ids)->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('full_name')->get(['id', 'full_name', 'specialization']);
    }

    private function doctorOptions(int $clinicId, ?array $allowed)
    {
        return self::doctorOptionsFor($clinicId, $allowed);
    }
}
