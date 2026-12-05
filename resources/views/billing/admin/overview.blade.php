@extends('layouts.app')
@section('title', 'Billing overview')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Billing overview</h1>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="{{ route('admin.billing.approvals') }}">Approvals @if ($pending)<span class="badge text-bg-danger">{{ $pending }}</span>@endif</a><a class="btn btn-outline-primary" href="{{ route('admin.billing.invoices') }}">All invoices</a><a class="btn btn-outline-primary" href="{{ route('admin.billing.events') }}">Audit history</a></div></div>
<form method="GET" class="row g-2 mb-3"><div class="col-md-4"><label class="form-label small mb-1" for="oc">Clinic</label><select id="oc" class="form-select" name="clinic_id" onchange="this.form.submit()"><option value="">All clinics</option>@foreach ($clinics as $c)<option value="{{ $c->id }}" @selected($clinicId === $c->id)>{{ $c->name }}</option>@endforeach</select></div><noscript><div class="col-auto d-flex align-items-end"><button class="btn btn-primary">Apply</button></div></noscript></form>
<div class="row g-3 mb-4">@foreach ([['Billed (issued, paid)', \App\Support\Money::format($billed)], ['Collected (net of refunds)', \App\Support\Money::format($collected)], ['Outstanding', \App\Support\Money::format($outstanding)], ['Discounts given', \App\Support\Money::format($discounts)]] as [$l, $v])
    <div class="col-6 col-lg-3"><div class="card cc-stat h-100"><div class="card-body"><div class="small text-body-secondary">{{ $l }}</div><div class="fs-4">{{ $v }}</div></div></div></div>@endforeach</div>
@if ($review)<div class="alert alert-danger" role="status">{{ $review }} invoice(s) are flagged for review. <a href="{{ route('admin.billing.invoices', ['review' => 1]) }}">Open them</a>.</div>@endif
<h2 class="h5">Invoices by status</h2>
<div class="d-flex flex-wrap gap-2">@foreach ($statusLabels as $k => $l)<span class="border rounded px-3 py-2"><x-invoice-status :status="$k" /> <strong class="ms-1">{{ $byStatus[$k] ?? 0 }}</strong></span>@endforeach</div>
<p class="small text-body-secondary mt-4">Figures are read-only summaries computed from invoices and the payment ledger. Tax settings are your clinic's configuration and have not been verified for compliance by ClinicConnect.</p>
@endsection
