<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Reminders\ReminderService;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Reminder management: escalation tasks, reminder history/status and delivery failures. Receptionists act; doctors read their own patients'. */
class ReminderController extends Controller
{
    public function __construct(private readonly ReminderService $reminders, private readonly NotificationDispatcher $dispatcher, private readonly ReceptionistScope $scope) {}

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $appts = Appointment::query()->where('clinic_id', $ctx->clinicId);
        if ($ctx->role === User::ROLE_DOCTOR) {
            $appts->where('doctor_id', $ctx->profileId);
        } else {
            $allowed = $this->scope->allowedDoctorIds($ctx->desk());
            $appts->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed));
        }
        $ids = (clone $appts)->select('id');
        $with = ['appointment:id,appointment_date,appointment_time,booking_code,status,doctor_id,patient_id', 'appointment.patient:id,full_name', 'appointment.doctor:id,full_name'];

        $tasks = AppointmentReminder::query()->where('kind', 'ESCALATION')->whereIn('appointment_id', $ids)->whereIn('task_status', ['OPEN', 'CALLED'])->with($with)->orderBy('id')->get();
        $history = AppointmentReminder::query()->whereIn('appointment_id', $ids)->with($with)->orderByDesc('id')->paginate(15)->withQueryString();
        $refIds = $history->getCollection()->pluck('id');
        $deliveries = NotificationDelivery::query()->where('subject_type', 'reminder')->whereIn('subject_id', $refIds)->orderBy('id')->get()->groupBy('subject_id');
        $failed = NotificationDelivery::query()->where('subject_type', 'reminder')->where('status', 'FAILED')
            ->whereIn('subject_id', AppointmentReminder::query()->whereIn('appointment_id', $ids)->select('id'))->orderByDesc('id')->limit(20)->get();

        return view('staff.reminders', ['tasks' => $tasks, 'history' => $history, 'deliveries' => $deliveries, 'failed' => $failed, 'role' => $ctx->role]);
    }

    public function updateTask(Request $request, AppointmentReminder $reminder): RedirectResponse
    {
        $this->authorize('manage', $reminder);
        $v = $request->validate(['status' => ['required', 'in:CALLED,RESOLVED'], 'note' => ['nullable', 'string', 'max:255']]);
        try {
            $this->reminders->updateTask($reminder, $v['status'], $v['note'] ?? null, $request->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Task updated.');
    }

    /** Re-arm a failed e-mail for another round of retries. */
    public function retry(Request $request, AppointmentReminder $reminder): RedirectResponse
    {
        $this->authorize('manage', $reminder);
        $n = $this->dispatcher->retryFailed('reminder', [$reminder->id]);

        return back()->with($n > 0 ? 'status' : 'error', $n > 0 ? 'The e-mail will be retried shortly.' : 'There is no failed delivery to retry.');
    }
}
