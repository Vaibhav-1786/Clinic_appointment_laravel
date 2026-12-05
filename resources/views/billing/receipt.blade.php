@extends('layouts.app')
@section('title', ($payment->isRefund() ? 'Refund voucher ' : 'Receipt ').$payment->receipt_number)
@push('head')<style>@media print { .navbar, footer, .skip-link, .d-print-none { display: none !important; } main { padding: 0 !important; } .card { border: 0 !important; } }</style>@endpush
@section('content')
<p class="d-print-none text-body-secondary small">Use your browser's Print command (Ctrl/Cmd + P) to print or save as PDF. <a href="{{ route('invoices.show', $invoice) }}">Back to invoice</a></p>
<div class="card mx-auto" style="max-width:720px"><div class="card-body">
    @include('billing._letterhead', ['title' => new \Illuminate\Support\HtmlString('<div class="h5 mb-0">'.($payment->isRefund() ? 'REFUND VOUCHER' : 'PAYMENT RECEIPT').'</div><div>'.e($payment->receipt_number).'</div><div class="small">'.e($payment->transaction_date?->format('d M Y H:i')).'</div>')])
    <dl class="row mb-3">
        <dt class="col-sm-4">Received from</dt><dd class="col-sm-8">{{ $invoice->appointment?->familyMember?->full_name ?? $invoice->patient->full_name }} ({{ $invoice->patient->patient_code }})@if ($payment->payer_type === 'INSURER') <span class="small">- paid by insurer (manual entry)</span>@endif</dd>
        <dt class="col-sm-4">Invoice</dt><dd class="col-sm-8">{{ $invoice->invoice_number }} &middot; total @money($invoice->total_amount)</dd>
        <dt class="col-sm-4">Payment reference</dt><dd class="col-sm-8">{{ $payment->payment_id }}@if ($payment->reference) &middot; {{ $payment->reference }}@endif</dd>
        <dt class="col-sm-4">Method</dt><dd class="col-sm-8">{{ \App\Models\Payment::METHODS[$payment->method] ?? $payment->method }}</dd>
        <dt class="col-sm-4">{{ $payment->isRefund() ? 'Amount refunded' : 'Amount received' }}</dt><dd class="col-sm-8 fs-4 fw-bold mb-0">@money($payment->amount)</dd>
    </dl>
    <dl class="row border-top pt-2 mb-2">
        <dt class="col-sm-4 fw-normal">Paid to date (net)</dt><dd class="col-sm-8">@money($paidToDate)</dd>
        <dt class="col-sm-4">Balance after this entry</dt><dd class="col-sm-8 fw-bold">@money($balanceAfter) @if ($fullySettledAtThisPoint)<span class="badge text-bg-success ms-1">Invoice fully paid at this point</span>@elseif ((float) $balanceAfter > 0)<span class="badge text-bg-warning ms-1">Part payment - balance outstanding</span>@endif</dd>
        @if ($invoice->gst_applied)<dt class="col-sm-4 fw-normal">Tax on invoice</dt><dd class="col-sm-8">@if ($invoice->supply_type === 'INTER')IGST @money($invoice->tax_igst)@else CGST @money($invoice->tax_cgst) + SGST @money($invoice->tax_sgst)@endif</dd>@endif
    </dl>
    <p class="small text-body-secondary mb-0">
        @if ($payment->verification === 'LEGACY_UNVERIFIED')Imported from the original system; the payment was not verified by ClinicConnect.
        @elseif ($payment->verification === 'PROVIDER_VERIFIED')Verified with the payment provider.
        @else Recorded manually by clinic staff; not verified with a bank or payment provider.@endif
        @if ($payment->isRefund()) Reason: {{ $payment->notes }}@endif</p>
    @if ($settings->invoice_footer)<p class="small mb-0 mt-2">{{ $settings->invoice_footer }}</p>@endif
</div></div>
@endsection
