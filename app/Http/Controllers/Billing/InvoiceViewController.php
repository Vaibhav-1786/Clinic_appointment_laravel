<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\InsuranceProfile;
use App\Models\Payment;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Billing\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Read-only invoice/receipt screens shared by all four roles. InvoicePolicy decides who sees what (403 otherwise). */
class InvoiceViewController extends Controller
{
    public function __construct(private readonly ReceiptService $receipts) {}

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorize('view', $invoice);
        $user = $request->user();
        $invoice->load(['invoiceItems', 'payments', 'clinic', 'patient', 'appointment.doctor', 'appointment.familyMember']);
        $manage = $user->can('manage', $invoice);
        $staffDetail = in_array($user->role, [User::ROLE_RECEPTIONIST, User::ROLE_ADMIN], true) || app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor($user);

        return view('billing.show', [
            'invoice' => $invoice, 'role' => $user->role, 'manage' => $manage,
            'events' => $staffDetail ? $invoice->events()->get() : collect(),
            'approvals' => $staffDetail ? $invoice->approvals()->get() : collect(),
            'showInsurance' => $user->can('viewInsurance', $invoice),
            'insurance' => $user->can('viewInsurance', $invoice) && $invoice->insurance_profile_id ? InsuranceProfile::query()->find($invoice->insurance_profile_id) : null,
            'patientPolicies' => $manage ? InsuranceProfile::query()->where('patient_id', $invoice->patient_id)->where('is_active', 1)->orderByDesc('is_primary')->get() : collect(),
            'taxCategories' => $manage ? TaxCategory::query()->where('is_active', 1)->orderBy('name')->get() : collect(),
            'settings' => BillingSetting::forClinic($invoice->clinic_id),
            'idempotencyKey' => $manage ? (string) Str::uuid() : null,
            'canDecide' => $user->can('administer', Invoice::class),
            // Consultation-fee suggestion: only for a receptionist/desk looking at an editable draft. Read fresh, shown BEFORE anything is added; adding stays a manual click.
            'suggestedFee' => $manage && $invoice->status === Invoice::DRAFT && $invoice->appointment ? app(\App\Services\Billing\InvoiceService::class)->suggestedConsultationFee($invoice->appointment) : null,
            'feeAlreadyAdded' => $invoice->invoiceItems->contains(fn ($i) => $i->source_ref === 'consultation:'.$invoice->appointment_id),
        ]);
    }

    public function print(Request $request, Invoice $invoice): View
    {
        $this->authorize('view', $invoice);
        abort_if($invoice->status === Invoice::DRAFT, 404);

        return view('billing.invoice-print', [
            'invoice' => $invoice->load(['invoiceItems', 'payments', 'clinic', 'patient', 'appointment.doctor', 'appointment.familyMember']),
            'settings' => BillingSetting::forClinic($invoice->clinic_id),
        ]);
    }

    public function receipt(Request $request, Payment $payment): View
    {
        $this->authorize('viewReceipt', $payment);

        return view('billing.receipt', $this->receipts->data($payment));
    }
}
