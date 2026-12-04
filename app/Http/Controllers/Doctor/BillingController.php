<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\FiltersInvoices;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Support\ActorContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** READ-ONLY: invoices of the doctor's own appointments at the clinic they logged in to. */
class BillingController extends Controller
{
    use FiltersInvoices;

    public const STATUS_LABELS = ['DRAFT' => 'Draft', 'ISSUED' => 'Issued', 'PARTIALLY_PAID' => 'Partially paid', 'PAID' => 'Paid', 'VOID' => 'Void', 'REFUNDED' => 'Refunded (legacy)'];

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $q = Invoice::query()->where('clinic_id', $ctx->clinicId)
            ->whereIn('appointment_id', Appointment::query()->where('doctor_id', $ctx->user->doctor->id)->select('id'))->with('patient:id,full_name,patient_code');

        return view('billing.doctor.index', ['invoices' => $this->filterInvoices($q, $request)->paginate(20)->withQueryString(), 'statusLabels' => self::STATUS_LABELS, 'action' => route('doctor.billing.index')]);
    }
}
