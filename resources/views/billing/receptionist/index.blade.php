@extends('layouts.app')
@section('title', 'Invoices')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Invoices</h1><a class="btn btn-primary" href="{{ desk_route('billing.invoices.create') }}">New invoice</a></div>
@include('billing._filters')
@include('billing._invoice-table', ['showPatient' => true])
@endsection
