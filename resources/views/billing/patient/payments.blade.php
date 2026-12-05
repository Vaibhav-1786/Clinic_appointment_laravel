@extends('layouts.app')
@section('title', 'My payments')
@section('content')
<x-breadcrumbs :items="[['My invoices', route('patient.billing.invoices')], ['Payments', null]]" />
<h1 class="h3">My payment history</h1>
@if ($payments->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-cash-coin fs-1" aria-hidden="true"></i><p class="mt-2">No payments yet.</p></div>@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Payments</caption><thead><tr><th scope="col">Date</th><th scope="col">Payment ref.</th><th scope="col">Invoice</th><th scope="col">Method</th><th scope="col" class="text-end">Amount</th><th scope="col"><span class="visually-hidden">Receipt</span></th></tr></thead>
    <tbody>@foreach ($payments as $p)<tr><td>{{ $p->transaction_date?->format('d M Y H:i') }}</td><td>{{ $p->payment_id }}</td><td><a href="{{ route('invoices.show', $p->invoice_id) }}">{{ $p->invoice?->invoice_number }}</a></td><td>{{ \App\Models\Payment::METHODS[$p->method] ?? $p->method }}@if ($p->isRefund()) <span class="badge text-bg-warning">Refund</span>@endif</td><td class="text-end">{{ $p->isRefund() ? '−' : '' }}@money($p->amount)</td><td><a href="{{ route('payments.receipt', $p) }}" target="_blank" rel="noopener">Print receipt</a></td></tr>@endforeach</tbody></table></div>{{ $payments->links() }}@endif
@endsection
