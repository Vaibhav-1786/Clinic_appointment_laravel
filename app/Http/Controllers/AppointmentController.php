<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Appointment detail + printable slip, shared by patient / doctor / receptionist (the policy decides who sees what). */
class AppointmentController extends Controller
{
    public function show(Appointment $appointment): View
    {
        $this->authorize('view', $appointment);
        $appointment->load(['patient:id,full_name,patient_code,user_id', 'doctor:id,full_name,specialization', 'clinic:id,name', 'familyMember:id,full_name,relationship', 'statusHistory.changedBy:id,role']);

        return view('appointments.show', ['a' => $appointment]);
    }

    public function slip(Appointment $appointment): View
    {
        $this->authorize('view', $appointment);
        $appointment->load(['patient:id,full_name,patient_code', 'doctor:id,full_name,specialization', 'clinic:id,name', 'familyMember:id,full_name']);

        return view('appointments.slip', ['a' => $appointment]);
    }
}
