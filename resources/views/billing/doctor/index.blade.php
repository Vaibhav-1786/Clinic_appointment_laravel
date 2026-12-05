@extends('layouts.app')
@section('title', 'Billing (view only)')
@section('content')
<h1 class="h3">Billing for my appointments</h1><p class="text-body-secondary">View only. Billing is handled by the front desk.</p>
@include('billing._filters')
@include('billing._invoice-table', ['showPatient' => true])
@endsection
