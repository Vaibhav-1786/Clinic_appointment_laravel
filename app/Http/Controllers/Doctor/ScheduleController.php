<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\StoreBreakRequest;
use App\Http\Requests\Appointments\StoreLeaveRequest;
use App\Http\Requests\Appointments\StoreWindowRequest;
use App\Http\Requests\Appointments\UpdateDurationRequest;
use App\Models\Appointment;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\DoctorBreak;
use App\Models\DoctorLeave;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;
use App\Support\ActorContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A doctor manages ONLY their own schedule. Windows and breaks are per clinic (a doctor may belong to several);
 * the doctor must be an active member of the clinic they edit.
 */
class ScheduleController extends Controller
{
    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $doctor = Doctor::query()->findOrFail($ctx->profileId);
        $clinics = ClinicDoctor::query()->where('doctor_id', $doctor->id)->where('status', 'active')->with('clinic:id,name')->get()->pluck('clinic')->filter();

        return view('doctor.schedule.show', [
            'doctor' => $doctor,
            'clinics' => $clinics,
            'currentClinicId' => $ctx->clinicId,
            'windows' => DoctorAvailability::query()->where('doctor_id', $doctor->id)->orderBy('clinic_id')->orderBy('day_of_week')->orderBy('start_time')->get(),
            'breaks' => DoctorBreak::query()->where('doctor_id', $doctor->id)->orderBy('clinic_id')->orderBy('day_of_week')->orderBy('start_time')->get(),
            'leaves' => DoctorLeave::query()->where('doctor_id', $doctor->id)->whereDate('leave_date', '>=', ClinicTime::today()->toDateString())->orderBy('leave_date')->get(),
            'days' => self::DAYS,
            'durations' => config('clinicconnect.appointments.duration_choices'),
        ]);
    }

    public function storeWindow(StoreWindowRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        $this->assertOwnClinic($ctx->profileId, (int) $d['clinic_id']);

        $overlaps = DoctorAvailability::query()->where('doctor_id', $ctx->profileId)->where('clinic_id', $d['clinic_id'])->where('day_of_week', $d['day_of_week'])
            ->where('start_time', '<', $d['end_time'])->where('end_time', '>', $d['start_time'])->exists();
        if ($overlaps) {
            return back()->withInput()->withErrors(['start_time' => 'This window overlaps another window on the same day. Edit or remove the existing one first.'], 'window');
        }
        DoctorAvailability::create(['doctor_id' => $ctx->profileId, 'clinic_id' => $d['clinic_id'], 'day_of_week' => $d['day_of_week'], 'start_time' => $d['start_time'], 'end_time' => $d['end_time']]);
        $this->audit->log($request->user()->id, 'doctor', 'DOCTOR_AVAILABILITY_ADDED', self::DAYS[(int) $d['day_of_week']]);

        return back()->with('status', 'Working hours added.');
    }

    public function destroyWindow(Request $request, DoctorAvailability $window): RedirectResponse
    {
        abort_unless((int) $window->doctor_id === ActorContext::from($request)->profileId, 403);
        $window->delete();
        $this->audit->log($request->user()->id, 'doctor', 'DOCTOR_AVAILABILITY_REMOVED', 'window #'.$window->id);

        return back()->with('status', 'Working hours removed. Existing appointments are not affected.');
    }

    public function storeBreak(StoreBreakRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        $this->assertOwnClinic($ctx->profileId, (int) $d['clinic_id']);

        $inside = DoctorAvailability::query()->where('doctor_id', $ctx->profileId)->where('clinic_id', $d['clinic_id'])->where('day_of_week', $d['day_of_week'])
            ->where('start_time', '<=', $d['start_time'])->where('end_time', '>=', $d['end_time'])->exists();
        if (! $inside) {
            return back()->withInput()->withErrors(['start_time' => 'A break must fall inside one of your working windows for that day.'], 'break');
        }
        DoctorBreak::create(['doctor_id' => $ctx->profileId] + $d);

        return back()->with('status', 'Break added.');
    }

    public function destroyBreak(Request $request, DoctorBreak $doctorBreak): RedirectResponse
    {
        abort_unless((int) $doctorBreak->doctor_id === ActorContext::from($request)->profileId, 403);
        $doctorBreak->delete();

        return back()->with('status', 'Break removed.');
    }

    /** One row per day (doctor_leaves is a one-day table in the original). Warns when appointments already exist. */
    public function storeLeave(StoreLeaveRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $d['from_date'], ClinicTime::zone());
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $d['to_date'], ClinicTime::zone());
        if ($from->lt(ClinicTime::today())) {
            return back()->withInput()->withErrors(['from_date' => 'Leave cannot start in the past.'], 'leave');
        }
        if ($from->diffInDays($to) > 60) {
            return back()->withInput()->withErrors(['to_date' => 'Please add leave in blocks of at most 61 days.'], 'leave');
        }

        $added = 0;
        $booked = 0;
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            if (DoctorLeave::query()->where('doctor_id', $ctx->profileId)->whereDate('leave_date', $date)->exists()) {
                continue;
            }
            DoctorLeave::create(['doctor_id' => $ctx->profileId, 'leave_date' => $date, 'reason' => $d['reason'] ?? null]);
            $added++;
            $booked += Appointment::query()->where('doctor_id', $ctx->profileId)->whereDate('appointment_date', $date)->holdingSlot()->count();
        }
        $this->audit->log($request->user()->id, 'doctor', 'DOCTOR_LEAVE_ADDED', "{$d['from_date']} to {$d['to_date']}");
        $msg = "Leave added for {$added} day(s). New bookings are blocked on those days.";
        if ($booked > 0) {
            $msg .= " Note: {$booked} existing appointment(s) fall on those days - ask the clinic to reschedule or cancel them.";
        }

        return back()->with('status', $msg);
    }

    public function destroyLeave(Request $request, DoctorLeave $leave): RedirectResponse
    {
        abort_unless((int) $leave->doctor_id === ActorContext::from($request)->profileId, 403);
        $leave->delete();

        return back()->with('status', 'Leave removed.');
    }

    /** Slot length. Existing appointments keep their own end_time, so changing it can never create an overlap. */
    public function updateDuration(UpdateDurationRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        Doctor::query()->whereKey($ctx->profileId)->update(['appointment_duration_minutes' => $request->validated('duration')]);
        $this->audit->log($request->user()->id, 'doctor', 'DOCTOR_SLOT_DURATION_CHANGED', $request->validated('duration').' min');

        return back()->with('status', 'Slot length updated. Existing appointments keep their original length.');
    }

    private function assertOwnClinic(int $doctorId, int $clinicId): void
    {
        abort_unless(ClinicDoctor::query()->where('doctor_id', $doctorId)->where('clinic_id', $clinicId)->where('status', 'active')->exists(), 403, 'You are not an active member of that clinic.');
    }
}
