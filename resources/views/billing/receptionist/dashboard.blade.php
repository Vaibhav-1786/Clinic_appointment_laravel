@extends('layouts.app')
@section('title', 'Billing')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Billing desk</h1>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="{{ desk_route('billing.invoices.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New invoice</a><a class="btn btn-outline-primary" href="{{ desk_route('billing.invoices.index') }}">All invoices</a><a class="btn btn-outline-primary" href="{{ desk_route('billing.payments.index') }}">Payment history</a></div></div>
<div class="row g-3 mb-4">
    @foreach ([['Collected today (net)', \App\Support\Money::format($collectedToday), 'cash-coin'], ['Outstanding balance', \App\Support\Money::format($outstanding), 'hourglass-split'], ['Open invoices', $openCount, 'receipt'], ['Draft invoices', $drafts, 'pencil-square']] as [$l, $v, $ic])
        <div class="col-6 col-lg-3"><div class="card cc-stat h-100"><div class="card-body"><div class="small text-body-secondary"><i class="bi bi-{{ $ic }} me-1" aria-hidden="true"></i>{{ $l }}</div><div class="fs-4">{{ $v }}</div></div></div></div>
    @endforeach
</div>
@if ($pendingApprovals)<div class="alert alert-warning" role="status">{{ $pendingApprovals }} of your request(s) are waiting for an administrator.</div>@endif
@if ($review)<div class="alert alert-danger" role="status">{{ $review }} legacy invoice(s) are flagged for review and are paused for payments.</div>@endif
<div class="row g-4">
    <div class="col-lg-6"><h2 class="h5">Visits ready to bill</h2>
        @if ($waiting->isEmpty())<p class="text-body-secondary">Nothing waiting. Checked-in or completed visits without an invoice appear here.</p>@else
        <ul class="list-group">@foreach ($waiting as $a)<li class="list-group-item d-flex justify-content-between align-items-center gap-2"><span>{{ $a->patient->full_name }}<br><span class="small text-body-secondary">{{ $a->booking_code }} &middot; {{ $a->appointment_date->format('d M') }} &middot; Dr. {{ $a->doctor->full_name }}</span></span>
            <form method="POST" action="{{ desk_route('billing.invoices.store') }}" data-loading>@csrf<input type="hidden" name="appointment_id" value="{{ $a->id }}"><button class="btn btn-sm btn-outline-primary" type="submit">Create invoice</button></form></li>@endforeach</ul>@endif</div>
    <div class="col-lg-6"><h2 class="h5">Recent invoices</h2>
        @if ($recent->isEmpty())<p class="text-body-secondary">No invoices yet.</p>@else
        <ul class="list-group">@foreach ($recent as $i)<li class="list-group-item d-flex justify-content-between align-items-center"><span><a href="{{ route('invoices.show', $i) }}">{{ $i->invoice_number }}</a><br><span class="small text-body-secondary">{{ $i->patient?->full_name }}</span></span><span class="text-end"><x-invoice-status :status="$i->status" /><br>@money($i->total_amount)</span></li>@endforeach</ul>@endif</div>
</div>
@endsection
