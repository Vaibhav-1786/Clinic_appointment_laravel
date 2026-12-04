<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin clinic management (Phase 3). Approval of NEW clinics happens via application review (ApplicationController); this controller manages clinics that already exist. */
class ClinicManagementController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', Clinic::class);
        $f = $request->validate(['search' => 'nullable|string|max:200', 'status' => 'nullable|in:active,inactive']);

        $clinics = Clinic::query()
            ->when(! empty($f['search']), fn ($q) => $q->where('name', 'like', '%'.$f['search'].'%'))
            ->when(! empty($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.clinics.index', ['clinics' => $clinics, 'f' => $f]);
    }

    public function show(Clinic $clinic): View
    {
        $this->authorize('view', $clinic);
        $clinic->load(['clinicDoctors.doctor', 'city', 'area', 'state']);
        $receptionists = \App\Models\Receptionist::where('clinic_id', $clinic->id)->get();

        return view('admin.clinics.show', ['clinic' => $clinic, 'receptionists' => $receptionists]);
    }

    public function update(Request $request, Clinic $clinic): RedirectResponse
    {
        $this->authorize('update', $clinic);
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'address' => 'nullable|string|max:255',
            'contact_number' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'opening_time' => 'nullable',
            'closing_time' => 'nullable',
            'status' => 'required|in:active,inactive',
        ]);

        $clinic->update($data);
        $this->audit->log($request->user()->id, 'admin', 'CLINIC_UPDATED', "clinic=#{$clinic->id}", $clinic->id);

        return back()->with('status', 'Clinic updated.');
    }
}
