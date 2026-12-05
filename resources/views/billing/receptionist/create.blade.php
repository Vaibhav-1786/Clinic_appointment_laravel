@extends('layouts.app')
@section('title', 'New invoice')
@section('content')
<x-breadcrumbs :items="[['Billing', desk_route('billing.dashboard')], ['New invoice', null]]" />
<h1 class="h3">New invoice</h1>
<p class="text-body-secondary">Pick a visit that has been checked in or seen. Visits that already have an invoice are not listed, so a visit is never billed twice. No charges are added automatically.</p>
<form method="GET" class="row g-2 mb-3" role="search"><div class="col-md-6"><label class="form-label" for="q">Patient name, patient ID or booking ID</label><input id="q" class="form-control" name="q" value="{{ $term }}" maxlength="100"></div><div class="col-md-3 d-flex align-items-end"><button class="btn btn-outline-primary" type="submit">Search</button></div></form>
@if ($appointments->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-receipt-cutoff fs-1" aria-hidden="true"></i><p class="mt-2">No visits are waiting for an invoice.</p></div>
@else<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Visits without an invoice</caption><thead><tr><th scope="col">Visit</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Status</th><th scope="col" class="text-end">Action</th></tr></thead>
    <tbody>@foreach ($appointments as $a)<tr><td>{{ $a->appointment_date->format('d M Y') }} {{ substr($a->appointment_time, 0, 5) }}<br><span class="small text-body-secondary">{{ $a->booking_code }}</span></td><td>{{ $a->familyMember?->full_name ?? $a->patient->full_name }}<br><span class="small text-body-secondary">{{ $a->patient->patient_code }}</span></td><td>Dr. {{ $a->doctor->full_name }}</td><td><x-status-badge :status="$a->status" /></td>
        <td class="text-end"><form method="POST" action="{{ desk_route('billing.invoices.store') }}" data-loading>@csrf<input type="hidden" name="appointment_id" value="{{ $a->id }}"><button class="btn btn-sm btn-primary" type="submit">Create draft</button></form></td></tr>@endforeach</tbody></table></div>{{ $appointments->links() }}@endif
@endsection
