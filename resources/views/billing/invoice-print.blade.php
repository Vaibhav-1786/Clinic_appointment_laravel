@extends('layouts.app')
@section('title', 'Invoice '.$invoice->invoice_number.' (print)')
@push('head')<style>@media print { .navbar, footer, .skip-link, .d-print-none { display: none !important; } main { padding: 0 !important; } .card { border: 0 !important; } }</style>@endpush
@section('content')
<p class="d-print-none text-body-secondary small">Use your browser's Print command (Ctrl/Cmd + P) to print or save as PDF. <a href="{{ route('invoices.show', $invoice) }}">Back to invoice</a></p>
<div class="card"><div class="card-body">
    @include('billing._letterhead', ['title' => new \Illuminate\Support\HtmlString('<div class="h5 mb-0">'.($invoice->gst_applied ? 'TAX INVOICE' : 'INVOICE').'</div><div>'.e($invoice->invoice_number).'</div><div class="small">'.e($invoice->finalized_at?->format('d M Y') ?? $invoice->created_at?->format('d M Y')).'</div>'.($invoice->status === 'VOID' ? '<div class="badge text-bg-dark">VOID</div>' : ''))])
    <p class="mb-3"><strong>Billed to:</strong> {{ $invoice->appointment?->familyMember?->full_name ?? $invoice->patient->full_name }} ({{ $invoice->patient->patient_code }})<br><span class="small text-body-secondary">Visit {{ $invoice->appointment?->booking_code }} on {{ $invoice->appointment?->appointment_date?->format('d M Y') }} &middot; Dr. {{ $invoice->appointment?->doctor?->full_name }}</span></p>
    <table class="table table-sm"><caption class="visually-hidden">Invoice lines</caption><thead><tr><th scope="col">Description</th><th scope="col" class="text-end">Qty</th><th scope="col" class="text-end">Rate</th>@if ($invoice->gst_applied)<th scope="col">Tax</th>@endif<th scope="col" class="text-end">Amount</th></tr></thead>
        <tbody>@foreach ($invoice->invoiceItems as $it)<tr><td>{{ $it->description }}</td><td class="text-end">{{ $it->quantity }}</td><td class="text-end">@money($it->unit_price)</td>@if ($invoice->gst_applied)<td class="small">{{ $it->is_exempt ? 'Exempt' : rtrim(rtrim($it->tax_rate_percent, '0'), '.').'%' }}</td>@endif<td class="text-end">@money($it->line_total)</td></tr>@endforeach</tbody></table>
    <dl class="row justify-content-end"><div class="col-sm-6 col-md-5"><dl class="row mb-0">
        <dt class="col-7 fw-normal">Subtotal</dt><dd class="col-5 text-end">@money($invoice->subtotal)</dd>
        @if ((float) $invoice->discount > 0)<dt class="col-7 fw-normal">Discount</dt><dd class="col-5 text-end">&minus; @money($invoice->discount)</dd>@endif
        @if ($invoice->gst_applied)<dt class="col-7 fw-normal">Taxable value</dt><dd class="col-5 text-end">@money($invoice->taxable_amount)</dd>
            @if ($invoice->supply_type === 'INTER')<dt class="col-7 fw-normal">IGST</dt><dd class="col-5 text-end">@money($invoice->tax_igst)</dd>@else<dt class="col-7 fw-normal">CGST</dt><dd class="col-5 text-end">@money($invoice->tax_cgst)</dd><dt class="col-7 fw-normal">SGST</dt><dd class="col-5 text-end">@money($invoice->tax_sgst)</dd>@endif @endif
        <dt class="col-7 border-top pt-1">Total</dt><dd class="col-5 text-end border-top pt-1 fw-bold">@money($invoice->total_amount)</dd>
        <dt class="col-7 fw-normal">Paid</dt><dd class="col-5 text-end">@money($invoice->amount_paid)</dd>
        @if ((float) $invoice->amount_refunded > 0)<dt class="col-7 fw-normal">Refunded</dt><dd class="col-5 text-end">&minus; @money($invoice->amount_refunded)</dd>@endif
        <dt class="col-7">Balance due</dt><dd class="col-5 text-end fw-bold">@money($invoice->balance_due)</dd></dl></div></dl>
    @if ($settings->invoice_footer)<p class="small text-body-secondary mb-0">{{ $settings->invoice_footer }}</p>@endif
</div></div>
@endsection
