<?php

namespace App\Http\Controllers;

use App\Models\Prescription;
use App\Services\AuditLogger;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read/print a prescription. Who may open it is decided by PrescriptionPolicy (patient: own non-draft; doctor: own; receptionist: clinic + scope; admin: never). */
class PrescriptionViewController extends Controller
{
    public function __construct(private readonly PrescriptionService $service, private readonly AuditLogger $audit) {}

    public function show(Request $request, Prescription $prescription): View
    {
        return $this->render($request, $prescription, 'prescriptions.show');
    }

    public function print(Request $request, Prescription $prescription): View
    {
        return $this->render($request, $prescription, 'prescriptions.print');
    }

    private function render(Request $request, Prescription $prescription, string $view): View
    {
        $this->authorize('view', $prescription);
        $prescription->load(['prescriptionItems', 'doctor:id,full_name,specialization', 'clinic:id,name', 'patient:id,full_name,patient_code,dob,gender']);
        if ($request->user()->role !== 'patient') {
            $this->audit->log($request->user()->id, $request->user()->role, 'PRESCRIPTION_VIEWED', "prescription_id={$prescription->id}");
        }

        return view($view, ['rx' => $prescription, 'integrity' => $this->service->verifyIntegrity($prescription), 'snapshot' => $prescription->interaction_snapshot]);
    }
}
