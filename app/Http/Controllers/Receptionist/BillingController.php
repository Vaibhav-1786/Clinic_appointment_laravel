<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\FiltersInvoices;
use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\DiscountRequest;
use App\Http\Requests\Billing\InsuranceLinkRequest;
use App\Http\Requests\Billing\ItemRequest;
use App\Http\Requests\Billing\ReasonRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\RefundRequest;
use App\Http\Requests\Billing\VersionRequest;
use App\Models\Appointment;
use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Services\Appointments\ClinicTime;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Support\ActorContext;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

/** Receptionist billing desk. Every action: role middleware -> policy (clinic from the session + doctor scope) -> service (state rules + locking). */
class BillingController extends Controller
{
    use FiltersInvoices, HandlesBookingErrors;

    public const STATUS_LABELS = ['DRAFT' => 'Draft', 'ISSUED' => 'Issued', 'PARTIALLY_PAID' => 'Partially paid', 'PAID' => 'Paid', 'VOID' => 'Void', 'REFUNDED' => 'Refunded (legacy)'];

    public function __construct(private readonly InvoiceService $invoices, private readonly PaymentService $payments, private readonly ReceptionistScope $scope) {}

    /** Invoices of this clinic whose doctor the receptionist may manage. */
    private function scoped(ActorContext $ctx): Builder
    {
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());

        return Invoice::query()->where('clinic_id', $ctx->clinicId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('appointment_id', Appointment::query()->whereIn('doctor_id', $allowed)->select('id')));
    }

    private function billableAppointments(ActorContext $ctx): Builder
    {
        $allowed = $this->scope->allowedDoctorIds($ctx->desk());

        return Appointment::query()->where('clinic_id', $ctx->clinicId)->whereIn('status', InvoiceService::BILLABLE_APPOINTMENT_STATUSES)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoices')->whereColumn('invoices.appointment_id', 'appointments.id')->where('invoices.status', '!=', 'VOID'));
    }

    public function dashboard(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $base = fn () => $this->scoped($ctx);
        $today = ClinicTime::today();
        $collected = Payment::query()->whereIn('invoice_id', $base()->select('id'))->whereDate('transaction_date', $today->toDateString())->whereIn('status', ['Paid', 'Partially Paid'])->get()
            ->sum(fn ($p) => $p->kind === 'REFUND' ? -Money::toPaise($p->amount) : Money::toPaise($p->amount));
        $outstanding = $base()->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID])->get()->sum(fn ($i) => Money::toPaise($i->balance_due));

        return view('billing.receptionist.dashboard', [
            'drafts' => $base()->where('status', Invoice::DRAFT)->count(),
            'openCount' => $base()->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID])->count(),
            'outstanding' => Money::fromPaise((int) $outstanding), 'collectedToday' => Money::fromPaise((int) $collected),
            'pendingApprovals' => BillingApproval::query()->where('clinic_id', $ctx->clinicId)->where('status', 'PENDING')->where('requested_by_user_id', $ctx->user->id)->count(),
            'review' => $base()->where('needs_review', true)->count(),
            'recent' => $base()->with('patient:id,full_name,patient_code')->orderByDesc('id')->limit(8)->get(),
            'waiting' => $this->billableAppointments($ctx)->whereDate('appointment_date', '>=', $today->subDays(7)->toDateString())->with('patient:id,full_name,patient_code', 'doctor:id,full_name')->orderByDesc('appointment_date')->limit(8)->get(),
        ]);
    }

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);

        return view('billing.receptionist.index', [
            'invoices' => $this->filterInvoices($this->scoped($ctx)->with('patient:id,full_name,patient_code'), $request)->paginate(20)->withQueryString(),
            'statusLabels' => self::STATUS_LABELS, 'action' => desk_route('billing.invoices.index'),
        ]);
    }

    public function payments(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'method' => ['nullable', Rule::in(array_keys(Payment::METHODS))]]);
        $rows = Payment::query()->whereIn('invoice_id', $this->scoped($ctx)->select('id'))->with('invoice:id,invoice_number,patient_id', 'invoice.patient:id,full_name')
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('transaction_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('transaction_date', '<=', $d))
            ->when($request->query('method'), fn ($q, $m) => $q->where('method', $m))->orderByDesc('id')->paginate(25)->withQueryString();

        return view('billing.receptionist.payments', ['payments' => $rows, 'methods' => Payment::METHODS]);
    }

    public function create(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $term = trim((string) $request->query('q', ''));
        $q = $this->billableAppointments($ctx)->with('patient:id,full_name,patient_code', 'doctor:id,full_name', 'familyMember:id,full_name')
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('booking_code', 'like', $like)->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', $like)->orWhere('patient_code', 'like', $like)));
            })->orderByDesc('appointment_date')->orderByDesc('appointment_time');

        return view('billing.receptionist.create', ['appointments' => $q->paginate(15)->withQueryString(), 'term' => $term]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['appointment_id' => ['required', 'integer']]);
        $appointment = Appointment::query()->findOrFail($data['appointment_id']);
        $this->authorize('createFor', [Invoice::class, $appointment]);
        try {
            [$invoice, $created] = $this->invoices->createDraft($appointment, $request->user());
        } catch (BillingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('status', $created ? 'Draft invoice created.' : 'An invoice already exists for this appointment - opened it instead of creating a duplicate.');
    }

    public function addFee(VersionRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);

        return $this->attempt(fn () => $this->invoices->addConsultationFee($invoice, $request->user(), $request->integer('expected_version', -1) >= 0 ? $request->integer('expected_version') : null), 'Consultation fee added - check the amount.');
    }

    public function storeItem(ItemRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $d = $request->validated();

        return $this->attempt(fn () => $this->invoices->addItem($invoice, $request->user(), $d, $d['expected_version'] ?? null), 'Line added.');
    }

    public function updateItem(ItemRequest $request, Invoice $invoice, InvoiceItem $item): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $d = $request->validated();

        return $this->attempt(fn () => $this->invoices->updateItem($invoice, $item, $request->user(), $d, $d['expected_version'] ?? null), 'Line updated.');
    }

    public function destroyItem(VersionRequest $request, Invoice $invoice, InvoiceItem $item): RedirectResponse
    {
        $this->authorize('manage', $invoice);

        return $this->attempt(fn () => $this->invoices->removeItem($invoice, $item, $request->user(), $request->validated('expected_version')), 'Line removed.');
    }

    public function discount(DiscountRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $d = $request->validated();
        $result = null;
        $r = $this->attempt(function () use ($invoice, $request, $d, &$result) {
            $result = $this->invoices->setDiscount($invoice, $request->user(), $d['discount_type'], $d['discount_value'] ?? null, $d['discount_reason'] ?? null, $d['expected_version'] ?? null);
        }, 'Discount saved.');

        return $result && $result->discount_approval === 'PENDING' ? back()->with('status', 'That discount is above your limit. It was sent to an administrator and will apply once approved.') : $r;
    }

    public function supply(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $d = $request->validate(['supply_type' => ['required', Rule::in(['INTRA', 'INTER'])], 'expected_version' => ['nullable', 'integer']]);

        return $this->attempt(fn () => $this->invoices->setSupplyType($invoice, $request->user(), $d['supply_type'], $d['expected_version'] ?? null), 'Place of supply saved.');
    }

    public function issue(VersionRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);

        return $this->attempt(fn () => $this->invoices->finalize($invoice, $request->user(), $request->validated('expected_version')), 'Invoice issued. Its amounts are now locked.');
    }

    public function void(ReasonRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);

        return $this->attempt(fn () => $this->invoices->requestVoid($invoice, $request->user(), $request->validated('reason')), 'Void request sent to an administrator.');
    }

    public function insurance(InsuranceLinkRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $d = $request->validated();

        return $this->attempt(fn () => $this->invoices->linkInsurance($invoice, $request->user(), $d['insurance_profile_id'] ?? null, $d['claim_reference'] ?? null), 'Insurance details saved.');
    }

    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('manage', $invoice);
        $dup = false;
        $r = $this->attempt(function () use ($invoice, $request, &$dup) {
            [, $dup] = $this->payments->record($invoice, $request->user(), $request->validated());
        }, 'Payment recorded.');

        return $dup ? back()->with('status', 'That payment was already recorded - no second payment was created.') : $r;
    }

    public function refund(RefundRequest $request, Payment $payment): RedirectResponse
    {
        $invoice = Invoice::query()->findOrFail($payment->invoice_id);
        $this->authorize('manage', $invoice);
        $d = $request->validated();

        return $this->attempt(fn () => $this->payments->requestRefund($payment, $request->user(), $d['amount'], $d['reason']), 'Refund request sent to an administrator.');
    }
}
