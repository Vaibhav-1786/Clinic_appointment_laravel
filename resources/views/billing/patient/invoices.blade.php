@extends('layouts.app')
@section('title', 'My invoices')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">My invoices</h1><div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ route('patient.billing.payments') }}">Payment history</a><a class="btn btn-outline-primary" href="{{ route('patient.insurance.index') }}">Insurance</a></div></div>
<div class="card cc-stat mb-3"><div class="card-body"><div class="small text-body-secondary">Total outstanding</div><div class="fs-3">@money($outstanding)</div></div></div>
@include('billing._filters')
@include('billing._invoice-table', ['showPatient' => false])
@endsection
