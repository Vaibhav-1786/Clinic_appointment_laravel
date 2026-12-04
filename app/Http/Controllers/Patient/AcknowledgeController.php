<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Appointments\BookingException;
use App\Services\Reminders\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The patient confirms attendance for one of THEIR OWN upcoming appointments (AppointmentPolicy::view decides). */
class AcknowledgeController extends Controller
{
    public function __construct(private readonly ReminderService $reminders) {}

    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('view', $appointment);
        try {
            $this->reminders->acknowledge($appointment, $request->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Thank you - your attendance is confirmed.');
    }
}
