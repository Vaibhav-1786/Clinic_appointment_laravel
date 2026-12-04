<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\FiltersInvoices;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Patients see only their own non-draft invoices and payments (scoped by the logged-in patient's id, never by a request parameter). */
class BillingController extends Controller
{
    use FiltersInvoices;

    public const STATUS_LABELS = ['ISSUED' => 'Issued', 'PARTIALLY_PAID' => 'Partially paid', 'PAID' => 'Paid', 'VOID' => 'Void', 'REFUNDED' => 'Refunded (legacy)'];

    public function invoices(Request $request): View
    {
        $pid = $request->user()->patient->id;
        $own = fn () => Invoice::query()->where('patient_id', $pid)->where('status', '!=', Invoice::DRAFT);
        $outstanding = $own()->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID])->get()->sum(fn ($i) => Money::toPaise($i->balance_due));

        return view('billing.patient.invoices', [
            'invoices' => $this->filterInvoices($own()->with('clinic:id,name', 'appointment:id,booking_code,appointment_date'), $request)->paginate(15)->withQueryString(),
            'statusLabels' => self::STATUS_LABELS, 'outstanding' => Money::fromPaise((int) $outstanding), 'action' => route('patient.billing.invoices'),
        ]);
    }

    public function payments(Request $request): View
    {
        $pid = $request->user()->patient->id;
        $rows = Payment::query()->whereIn('invoice_id', Invoice::query()->where('patient_id', $pid)->where('status', '!=', Invoice::DRAFT)->select('id'))
            ->with('invoice:id,invoice_number')->orderByDesc('id')->paginate(20);

        return view('billing.patient.payments', ['payments' => $rows]);
    }
}
