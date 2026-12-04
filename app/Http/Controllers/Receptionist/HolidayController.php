<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\StoreHolidayRequest;
use App\Models\Appointment;
use App\Models\ClinicHoliday;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Clinic-wide closed days (new in Milestone 4). Receptionists manage their own clinic's list only. */
class HolidayController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);

        return view('receptionist.holidays', [
            'holidays' => ClinicHoliday::query()->where('clinic_id', $ctx->clinicId)->whereDate('holiday_date', '>=', ClinicTime::today()->toDateString())->orderBy('holiday_date')->get(),
        ]);
    }

    public function store(StoreHolidayRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $d = $request->validated();
        if ($d['holiday_date'] < ClinicTime::today()->toDateString()) {
            return back()->withInput()->withErrors(['holiday_date' => 'A holiday cannot be in the past.']);
        }
        if (ClinicHoliday::query()->where('clinic_id', $ctx->clinicId)->whereDate('holiday_date', $d['holiday_date'])->exists()) {
            return back()->withInput()->withErrors(['holiday_date' => 'That date is already marked as a holiday.']);
        }
        ClinicHoliday::create(['clinic_id' => $ctx->clinicId, 'holiday_date' => $d['holiday_date'], 'reason' => $d['reason'] ?? null]);
        $this->audit->log($request->user()->id, 'receptionist', 'CLINIC_HOLIDAY_ADDED', $d['holiday_date']);

        $existing = Appointment::query()->where('clinic_id', $ctx->clinicId)->whereDate('appointment_date', $d['holiday_date'])->holdingSlot()->count();
        $msg = 'Holiday added. New bookings are blocked on that day.';
        if ($existing > 0) {
            $msg .= " {$existing} existing appointment(s) fall on that day - reschedule or cancel them.";
        }

        return back()->with('status', $msg);
    }

    public function destroy(Request $request, ClinicHoliday $holiday): RedirectResponse
    {
        abort_unless((int) $holiday->clinic_id === ActorContext::from($request)->clinicId, 403);
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }
}
