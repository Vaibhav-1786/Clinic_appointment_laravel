@extends('layouts.app')
@section('title', 'Invoice '.$invoice->invoice_number)
@section('content')
@php
    $listRoute = match ($role) { 'receptionist' => desk_route('billing.invoices.index'), 'patient' => route('patient.billing.invoices'), 'doctor' => app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor(auth()->user()) ? desk_route('billing.invoices.index') : route('doctor.billing.index'), default => route('admin.billing.invoices') };
    $draft = $invoice->status === 'DRAFT';
    $payable = in_array($invoice->status, ['ISSUED', 'PARTIALLY_PAID'], true) && ! $invoice->needs_review;
    $v = $invoice->version;
    $pay = fn ($p) => \App\Models\Payment::METHODS[$p->method] ?? $p->method;
@endphp
<x-breadcrumbs :items="[['Billing', $listRoute], [$invoice->invoice_number, null]]" />
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div><h1 class="h3 mb-1">Invoice {{ $invoice->invoice_number }}</h1><x-invoice-status :status="$invoice->status" />
        <span class="text-body-secondary small ms-2">{{ $invoice->clinic->name }} &middot; created {{ $invoice->created_at?->format('d M Y') }}</span></div>
    @if (! $draft)<a class="btn btn-outline-secondary" href="{{ route('invoices.print', $invoice) }}" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print invoice</a>@endif
</div>

@if ($invoice->needs_review)
    <div class="alert alert-danger" role="alert"><strong>Flagged for review.</strong> {{ $invoice->review_note }}
        @if ($canDecide)<form class="mt-2 d-flex flex-wrap gap-2" method="POST" action="{{ route('admin.billing.review', $invoice) }}" data-confirm="Clear the review flag for this invoice?">@csrf
            <label class="visually-hidden" for="rv_reason">What was checked</label><input id="rv_reason" class="form-control form-control-sm w-auto flex-grow-1" name="reason" placeholder="What did you check against the original records?" minlength="5" maxlength="255" required>
            <button class="btn btn-sm btn-outline-danger" type="submit">Clear flag</button></form>
        @else<br><span class="small">Payments and changes are paused until an administrator clears this flag.</span>@endif</div>
@endif
@if ($invoice->status === 'REFUNDED')<div class="alert alert-info" role="status">This invoice carries the <strong>Refunded</strong> status from the original application. Its refund history is preserved exactly as recorded; it is not treated as paid or void.</div>@endif
@if ($invoice->status === 'VOID')<div class="alert alert-secondary" role="status">Voided {{ $invoice->voided_at?->format('d M Y H:i') }}. Reason: {{ $invoice->void_reason ?? 'not recorded (legacy cancellation)' }}</div>@endif
@if ($invoice->discount_approval === 'PENDING')<div class="alert alert-warning" role="status">A discount of {{ $invoice->discount_type === 'PERCENT' ? $invoice->discount_value.'%' : \App\Support\Money::format($invoice->discount_value) }} is waiting for administrator approval. It is not applied to the total yet.</div>@endif

<div class="row g-4">
<div class="col-lg-8">
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Visit</h2>
        <dl class="row mb-0 small">
            <dt class="col-sm-3">Patient</dt><dd class="col-sm-9">{{ $invoice->appointment?->familyMember?->full_name ?? $invoice->patient->full_name }}@if ($invoice->appointment?->familyMember) <span class="text-body-secondary">(account: {{ $invoice->patient->full_name }})</span>@endif <span class="text-body-secondary">{{ $invoice->patient->patient_code }}</span></dd>
            <dt class="col-sm-3">Appointment</dt><dd class="col-sm-9"><a href="{{ route('appointments.show', $invoice->appointment_id) }}">{{ $invoice->appointment?->booking_code }}</a> &middot; {{ $invoice->appointment?->appointment_date?->format('d M Y') }} with Dr. {{ $invoice->appointment?->doctor?->full_name }}</dd>
        </dl></div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Charges</h2>
        @if ($invoice->invoiceItems->isEmpty())<p class="text-body-secondary mb-0">No charges yet.</p>@else
        <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Invoice lines</caption>
            <thead><tr><th scope="col">Description</th><th scope="col" class="text-end">Qty</th><th scope="col" class="text-end">Unit price</th><th scope="col">Tax</th><th scope="col" class="text-end">Amount</th>@if ($manage && $draft)<th scope="col" class="text-end">Actions</th>@endif</tr></thead>
            <tbody>@foreach ($invoice->invoiceItems as $it)
                <tr><td>{{ $it->description }}<br><span class="small text-body-secondary">{{ \App\Models\InvoiceItem::TYPES[$it->item_type] ?? $it->item_type }}</span></td>
                    <td class="text-end">{{ $it->quantity }}</td><td class="text-end">@money($it->unit_price)</td>
                    <td class="small">{{ $it->is_exempt ? 'Exempt' : rtrim(rtrim($it->tax_rate_percent, '0'), '.').'% '.$it->tax_category_name }}</td><td class="text-end">@money($it->line_total)</td>
                    @if ($manage && $draft)<td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#edit{{ $it->id }}" aria-expanded="false" aria-controls="edit{{ $it->id }}">Edit</button>
                        <form class="d-inline" method="POST" action="{{ desk_route('billing.items.destroy', [$invoice, $it]) }}" data-confirm="Remove this line?" data-loading>@csrf @method('DELETE')<input type="hidden" name="expected_version" value="{{ $v }}"><button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Remove {{ $it->description }}">Remove</button></form></td>@endif</tr>
                @if ($manage && $draft)<tr class="collapse" id="edit{{ $it->id }}"><td colspan="6">
                    <form method="POST" action="{{ desk_route('billing.items.update', [$invoice, $it]) }}" class="row g-2" data-loading>@csrf @method('PUT')<input type="hidden" name="expected_version" value="{{ $v }}">
                        @include('billing._item-fields', ['it' => $it, 'idp' => 'e'.$it->id])
                        <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Save line</button></div></form></td></tr>@endif
            @endforeach</tbody></table></div>@endif

        @if ($manage && $draft)
        <hr><h3 class="h6">Add a charge</h3>
        <form method="POST" action="{{ desk_route('billing.items.store', $invoice) }}" class="row g-2" data-loading>@csrf<input type="hidden" name="expected_version" value="{{ $v }}">
            @include('billing._item-fields', ['it' => null, 'idp' => 'new'])
            <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add charge</button></div></form>
        <div class="border rounded p-3 mt-3 bg-body-tertiary" data-consultation-fee-box>
            <h3 class="h6 mb-1">Consultation fee</h3>
            <p class="mb-1 small">Dr. {{ $invoice->appointment?->doctor?->full_name }} at {{ $invoice->clinic->name }}:
                @if ($suggestedFee !== null)<strong data-suggested-fee>@money($suggestedFee)</strong> <span class="text-body-secondary">(the doctor's latest saved fee)</span>
                @else<strong data-suggested-fee>Fee not available</strong> <span class="text-body-secondary">- the doctor has not set a fee for this clinic. Add a charge with the agreed amount instead.</span>@endif</p>
            @if ($feeAlreadyAdded)
                <p class="small text-body-secondary mb-0">A consultation fee is already on this invoice. Its amount is never changed automatically; edit the line above if a correction is needed.</p>
            @else
            <form method="POST" action="{{ desk_route('billing.invoices.fee', $invoice) }}" data-loading>@csrf<input type="hidden" name="expected_version" value="{{ $v }}">
                <button class="btn btn-outline-secondary btn-sm" type="submit" @disabled($suggestedFee === null)>Add consultation fee @if($suggestedFee !== null)(@money($suggestedFee))@endif to this invoice</button><span class="form-text ms-2">Only add it if the consultation took place. Nothing is added until you click; adding it twice is blocked.</span></form>
            @endif
        </div>
        @endif
    </div></div>

    @if ($manage && $draft)
    <div class="card mb-4"><div class="card-body"><h2 class="h5">Discount &amp; place of supply</h2>
        <p class="small text-body-secondary">Your limit: {{ rtrim(rtrim($settings->receptionist_discount_max_percent, '0'), '.') }}% and @money($settings->receptionist_discount_max_amount). Larger discounts need administrator approval.</p>
        <form method="POST" action="{{ desk_route('billing.discount', $invoice) }}" class="row g-2" data-loading>@csrf @method('PUT')<input type="hidden" name="expected_version" value="{{ $v }}">
            <div class="col-md-3"><label class="form-label" for="d_type">Type</label><select id="d_type" class="form-select" name="discount_type" data-discount-type><option value="NONE" @selected($invoice->discount_type === 'NONE')>No discount</option><option value="FIXED" @selected($invoice->discount_type === 'FIXED')>Fixed amount (₹)</option><option value="PERCENT" @selected($invoice->discount_type === 'PERCENT')>Percentage (%)</option></select></div>
            <div class="col-md-3"><label class="form-label" for="d_val">Value</label><input id="d_val" class="form-control" name="discount_value" inputmode="decimal" value="{{ $invoice->discount_type === 'NONE' ? '' : $invoice->discount_value }}" pattern="\d{1,8}(\.\d{1,2})?"></div>
            <div class="col-md-6"><label class="form-label" for="d_reason">Reason</label><input id="d_reason" class="form-control" name="discount_reason" maxlength="255" value="{{ $invoice->discount_reason }}"></div>
            <div class="col-12"><button class="btn btn-outline-primary" type="submit">Save discount</button></div></form>
        @if ($settings->gst_enabled)
        <form method="POST" action="{{ desk_route('billing.supply', $invoice) }}" class="row g-2 mt-2" data-loading>@csrf @method('PUT')<input type="hidden" name="expected_version" value="{{ $v }}">
            <div class="col-md-6"><label class="form-label" for="supply">Place of supply</label><select id="supply" class="form-select" name="supply_type"><option value="INTRA" @selected($invoice->supply_type === 'INTRA')>Same state (CGST + SGST)</option><option value="INTER" @selected($invoice->supply_type === 'INTER')>Different state (IGST)</option></select></div>
            <div class="col-md-6 d-flex align-items-end"><button class="btn btn-outline-primary" type="submit">Save</button></div></form>@endif
    </div></div>
    @endif

    <div class="card mb-4"><div class="card-body"><h2 class="h5">Payments</h2>
        @if ($invoice->payments->isEmpty())<p class="text-body-secondary mb-0">No payments recorded.</p>@else
        <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Payment history</caption>
            <thead><tr><th scope="col">Date</th><th scope="col">Reference</th><th scope="col">Method</th><th scope="col">Recorded as</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Receipt</th></tr></thead>
            <tbody>@foreach ($invoice->payments as $p)
                <tr><td>{{ $p->transaction_date?->format('d M Y H:i') }}</td><td>{{ $p->payment_id }}@if ($p->reference)<br><span class="small text-body-secondary">{{ $p->reference }}</span>@endif</td><td>{{ $pay($p) }}@if ($p->payer_type === 'INSURER') <span class="badge text-bg-info">Insurer</span>@endif</td>
                    <td class="small">@if ($p->verification === 'PROVIDER_VERIFIED')Provider-verified @elseif ($p->verification === 'LEGACY_UNVERIFIED')Legacy entry (not verified) @else Recorded manually @endif
                        @if ($p->kind === 'PAYMENT' && ! in_array($p->status, ['Paid', 'Partially Paid']))<br><span class="badge text-bg-secondary">{{ $p->status }} - not counted</span>@endif</td>
                    <td class="text-end @if($p->isRefund()) text-danger @endif">@if ($p->isRefund())&minus;@endif @money($p->amount)@if ($p->isRefund())<br><span class="badge text-bg-warning">Refund</span>@endif</td>
                    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('payments.receipt', $p) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Receipt</a></td></tr>
                @if ($manage && $p->kind === 'PAYMENT' && in_array($p->status, ['Paid', 'Partially Paid']) && in_array($invoice->status, ['ISSUED', 'PARTIALLY_PAID', 'PAID']))<tr><td colspan="6" class="border-0 pt-0"><details><summary class="small text-danger">Request a refund of this payment</summary>
                    <form method="POST" action="{{ desk_route('billing.refund', $p) }}" class="row g-2 mt-1" data-confirm="Send this refund request to an administrator?" data-loading>@csrf
                        <div class="col-md-3"><label class="form-label small" for="ra{{ $p->id }}">Amount (₹)</label><input id="ra{{ $p->id }}" class="form-control form-control-sm" name="amount" inputmode="decimal" value="{{ $p->amount }}" required></div>
                        <div class="col-md-7"><label class="form-label small" for="rr{{ $p->id }}">Reason</label><input id="rr{{ $p->id }}" class="form-control form-control-sm" name="reason" minlength="5" maxlength="255" required></div>
                        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-danger" type="submit">Request</button></div></form></details></td></tr>@endif
            @endforeach</tbody></table></div>@endif

        @if ($manage && $payable)
        <hr><h3 class="h6">Record a payment</h3>
        <p class="small text-body-secondary">This records money you have received. It does not charge a card or contact a bank or UPI provider.</p>
        <form method="POST" action="{{ desk_route('billing.payments.store', $invoice) }}" class="row g-2" data-loading data-payment-form data-balance="{{ $invoice->balance_due }}">@csrf<input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <div class="col-md-3"><label class="form-label" for="p_amount">Amount (₹) <span class="text-danger" aria-hidden="true">*</span></label><input id="p_amount" class="form-control" name="amount" inputmode="decimal" required pattern="\d{1,8}(\.\d{1,2})?" value="{{ old('amount') }}"><button type="button" class="btn btn-link btn-sm p-0" data-fill-balance>Pay full balance (@money($invoice->balance_due))</button></div>
            <div class="col-md-3"><label class="form-label" for="p_method">Method</label><select id="p_method" class="form-select" name="method">@foreach (\App\Models\Payment::NEW_METHODS as $m)<option value="{{ $m }}" @selected(old('method') === $m)>{{ \App\Models\Payment::METHODS[$m] }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="p_payer">Paid by</label><select id="p_payer" class="form-select" name="payer_type"><option value="PATIENT">Patient</option><option value="INSURER" @disabled(! $invoice->insurance_profile_id)>Insurer (manual entry)</option></select></div>
            <div class="col-md-3"><label class="form-label" for="p_ref">Reference <span class="text-body-secondary">(optional)</span></label><input id="p_ref" class="form-control" name="reference" maxlength="100" autocomplete="off" value="{{ old('reference') }}"><div class="form-text">UPI/bank transaction number. Never a card number.</div></div>
            <div class="col-12"><label class="form-label" for="p_notes">Note <span class="text-body-secondary">(optional)</span></label><input id="p_notes" class="form-control" name="notes" maxlength="255" value="{{ old('notes') }}"></div>
            <div class="col-12"><button class="btn btn-success" type="submit"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Record payment</button></div></form>
        @elseif ($manage && $invoice->status === 'DRAFT')<p class="small text-body-secondary mt-2 mb-0">Issue the invoice to start recording payments.</p>@endif
    </div></div>

    @if ($showInsurance)
    <div class="card mb-4"><div class="card-body"><h2 class="h5">Insurance</h2>
        @if ($insurance)<p class="mb-1"><strong>{{ $insurance->provider }}</strong> &middot; policy {{ $insurance->maskedPolicyNumber() }}@if ($insurance->coverage_percent) &middot; {{ rtrim(rtrim($insurance->coverage_percent, '0'), '.') }}% coverage recorded @endif</p>
            @if ($invoice->insurance_claim_reference)<p class="mb-1 small">Claim reference (recorded manually): {{ $invoice->insurance_claim_reference }}</p>@endif
            <p class="small text-body-secondary mb-0">ClinicConnect does not verify coverage with the insurer or submit claims. Insurer payments are entered by hand.</p>
        @else<p class="text-body-secondary mb-0">No insurance attached.</p>@endif
        @if ($manage && $invoice->status !== 'VOID' && $invoice->status !== 'REFUNDED')
        <form method="POST" action="{{ desk_route('billing.insurance', $invoice) }}" class="row g-2 mt-2" data-loading>@csrf @method('PUT')
            <div class="col-md-6"><label class="form-label" for="i_prof">Policy</label><select id="i_prof" class="form-select" name="insurance_profile_id"><option value="">None</option>@foreach ($patientPolicies as $pp)<option value="{{ $pp->id }}" @selected($invoice->insurance_profile_id === $pp->id)>{{ $pp->provider }} ({{ $pp->maskedPolicyNumber() }})</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="i_claim">Claim reference</label><input id="i_claim" class="form-control" name="claim_reference" maxlength="100" value="{{ $invoice->insurance_claim_reference }}"></div>
            <div class="col-12"><button class="btn btn-outline-primary btn-sm" type="submit">Save insurance</button></div></form>@endif
    </div></div>
    @endif

    @if ($events->isNotEmpty())
    <div class="card mb-4"><div class="card-body"><h2 class="h5">History</h2>
        <ol class="list-unstyled small mb-0">@foreach ($events as $e)<li class="py-1 border-bottom"><strong>{{ ucwords(strtolower(str_replace('_', ' ', $e->event_type))) }}</strong>@if ($e->from_status || $e->to_status) ({{ $e->from_status ?? '-' }} &rarr; {{ $e->to_status ?? '-' }})@endif @if ($e->amount !== null) &middot; @money($e->amount)@endif
            <span class="text-body-secondary">&middot; {{ $e->actor_role ?? 'system' }} &middot; {{ $e->created_at?->format('d M Y H:i') }}</span>@if ($e->detail)<br><span class="text-body-secondary">{{ $e->detail }}</span>@endif</li>@endforeach</ol></div></div>
    @endif
</div>

<div class="col-lg-4"><div class="card position-sticky" style="top:1rem"><div class="card-body">
    <h2 class="h5">Summary</h2>
    <dl class="row mb-2">
        <dt class="col-7 fw-normal">Subtotal</dt><dd class="col-5 text-end">@money($invoice->subtotal)</dd>
        <dt class="col-7 fw-normal">Discount</dt><dd class="col-5 text-end">&minus; @money($invoice->discount)</dd>
        @if ($invoice->gst_applied)
            <dt class="col-7 fw-normal">Taxable value</dt><dd class="col-5 text-end">@money($invoice->taxable_amount)</dd>
            <dt class="col-7 fw-normal">Exempt value</dt><dd class="col-5 text-end">@money($invoice->exempt_amount)</dd>
            @if ($invoice->supply_type === 'INTER')<dt class="col-7 fw-normal">IGST</dt><dd class="col-5 text-end">@money($invoice->tax_igst)</dd>
            @else<dt class="col-7 fw-normal">CGST</dt><dd class="col-5 text-end">@money($invoice->tax_cgst)</dd><dt class="col-7 fw-normal">SGST</dt><dd class="col-5 text-end">@money($invoice->tax_sgst)</dd>@endif
        @endif
        <dt class="col-7 border-top pt-2">Grand total</dt><dd class="col-5 text-end border-top pt-2 fw-bold">@money($invoice->total_amount)</dd>
        <dt class="col-7 fw-normal">Paid</dt><dd class="col-5 text-end">@money($invoice->amount_paid)</dd>
        @if ((float) $invoice->amount_refunded > 0)<dt class="col-7 fw-normal">Refunded</dt><dd class="col-5 text-end">&minus; @money($invoice->amount_refunded)</dd>@endif
        <dt class="col-7">Balance due</dt><dd class="col-5 text-end fw-bold {{ in_array($invoice->status, ['ISSUED', 'PARTIALLY_PAID']) ? 'text-danger' : '' }}">@money($invoice->balance_due)</dd>
    </dl>
    @if (! $invoice->gst_applied)<p class="small text-body-secondary mb-2">No GST is charged on this invoice.</p>@endif
    @if ($manage && $draft)
        <form method="POST" action="{{ desk_route('billing.issue', $invoice) }}" data-confirm="Issue this invoice? Its amounts will be locked and can only be corrected by voiding it." data-loading>@csrf<input type="hidden" name="expected_version" value="{{ $v }}"><button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Issue invoice</button></form>
    @endif
    @if ($manage && in_array($invoice->status, ['DRAFT', 'ISSUED']) && ! $invoice->needs_review)
        <details class="mt-3"><summary class="small text-danger">Request to void this invoice</summary>
            <form method="POST" action="{{ desk_route('billing.void', $invoice) }}" class="mt-2" data-confirm="Send a void request to an administrator?" data-loading>@csrf
                <label class="form-label small" for="v_reason">Reason</label><input id="v_reason" class="form-control form-control-sm mb-2" name="reason" minlength="5" maxlength="255" required><button class="btn btn-sm btn-outline-danger" type="submit">Send request</button></form></details>
    @endif
    @if ($approvals->isNotEmpty())<hr><h3 class="h6">Approval requests</h3><ul class="list-unstyled small mb-0">@foreach ($approvals as $a)<li class="mb-2"><x-invoice-status :status="$a->status" /> {{ ucfirst(strtolower($a->type)) }}@if ($a->amount) @money($a->amount)@endif<br><span class="text-body-secondary">{{ $a->request_reason }}</span>@if ($a->decision_reason)<br><span class="text-body-secondary">Decision: {{ $a->decision_reason }}</span>@endif</li>@endforeach</ul>@endif
</div></div></div>
</div>
@push('scripts')@endpush
@endsection
