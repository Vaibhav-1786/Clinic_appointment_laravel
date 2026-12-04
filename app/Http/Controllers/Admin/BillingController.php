<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersInvoices;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\DecisionRequest;
use App\Http\Requests\Billing\ReasonRequest;
use App\Models\BillingApproval;
use App\Models\Clinic;
use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\Payment;
use App\Services\Billing\ApprovalService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Administrator billing: read-only review, approval decisions and review clearing. (The Admin Billing Settings UI was removed; stored settings are still read by the invoice and receipt services.) Admin never records payments or edits lines. */
class BillingController extends Controller
{
    use FiltersInvoices, HandlesBookingErrors;

    public const STATUS_LABELS = ['DRAFT' => 'Draft', 'ISSUED' => 'Issued', 'PARTIALLY_PAID' => 'Partially paid', 'PAID' => 'Paid', 'VOID' => 'Void', 'REFUNDED' => 'Refunded (legacy)'];

    public function __construct(private readonly ApprovalService $approvals) {}

    public function overview(Request $request): View
    {
        $this->authorize('administer', Invoice::class);
        $clinicId = $request->integer('clinic_id') ?: null;
        $inv = fn () => Invoice::query()->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId));
        $byStatus = $inv()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $live = $inv()->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID, Invoice::PAID])->get();
        $pay = Payment::query()->whereIn('invoice_id', $inv()->select('id'))->whereIn('status', ['Paid', 'Partially Paid'])->get();

        return view('billing.admin.overview', [
            'clinics' => Clinic::query()->orderBy('name')->get(['id', 'name']), 'clinicId' => $clinicId, 'byStatus' => $byStatus, 'statusLabels' => self::STATUS_LABELS,
            'billed' => Money::fromPaise((int) $live->sum(fn ($i) => Money::toPaise($i->total_amount))),
            'discounts' => Money::fromPaise((int) $live->sum(fn ($i) => Money::toPaise($i->discount))),
            'outstanding' => Money::fromPaise((int) $live->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID])->sum(fn ($i) => Money::toPaise($i->balance_due))),
            'collected' => Money::fromPaise((int) $pay->sum(fn ($p) => $p->kind === 'REFUND' ? -Money::toPaise($p->amount) : Money::toPaise($p->amount))),
            'pending' => BillingApproval::query()->where('status', 'PENDING')->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))->count(),
            'review' => $inv()->where('needs_review', true)->count(),
        ]);
    }

    public function invoices(Request $request): View
    {
        $this->authorize('administer', Invoice::class);
        $q = Invoice::query()->with('patient:id,full_name,patient_code', 'clinic:id,name')->when($request->integer('clinic_id') ?: null, fn ($q, $c) => $q->where('clinic_id', $c));

        return view('billing.admin.invoices', ['invoices' => $this->filterInvoices($q, $request)->paginate(25)->withQueryString(), 'statusLabels' => self::STATUS_LABELS,
            'clinics' => Clinic::query()->orderBy('name')->get(['id', 'name']), 'action' => route('admin.billing.invoices')]);
    }

    public function approvals(Request $request): View
    {
        $this->authorize('administer', Invoice::class);
        $status = in_array($request->query('status'), ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'], true) ? $request->query('status') : 'PENDING';

        return view('billing.admin.approvals', ['approvals' => BillingApproval::query()->where('status', $status)->with('invoice:id,invoice_number,total_amount,discount,clinic_id', 'requester:id,email', 'decider:id,email')->orderByDesc('id')->paginate(20)->withQueryString(), 'status' => $status]);
    }

    public function decide(DecisionRequest $request, BillingApproval $approval): RedirectResponse
    {
        $this->authorize('administer', Invoice::class);
        $d = $request->validated();

        return $this->attempt(fn () => $this->approvals->decide($approval, $request->user(), $d['decision'] === 'approve', $d['reason'] ?? null), 'Decision recorded.');
    }

    public function clearReview(ReasonRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('administer', Invoice::class);
        return $this->attempt(fn () => $this->approvals->clearReview($invoice, $request->user(), $request->validated('reason')), 'Review flag cleared and recorded.');
    }

    public function events(Request $request): View
    {
        $this->authorize('administer', Invoice::class);
        $request->validate(['type' => ['nullable', 'string', 'max:40'], 'q' => ['nullable', 'string', 'max:50']]);
        $q = InvoiceEvent::query()->with('invoice:id,invoice_number')->when($request->query('type'), fn ($q, $t) => $q->where('event_type', $t))
            ->when($request->query('q'), fn ($q, $n) => $q->whereIn('invoice_id', Invoice::query()->where('invoice_number', 'like', '%'.addcslashes($n, '%_\\').'%')->select('id')))->orderByDesc('id');

        return view('billing.admin.events', ['events' => $q->paginate(40)->withQueryString(), 'types' => InvoiceEvent::query()->distinct()->orderBy('event_type')->pluck('event_type')]);
    }
}
