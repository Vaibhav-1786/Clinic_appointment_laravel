@extends('layouts.app')
@section('title', 'All invoices')
@section('content')
<x-breadcrumbs :items="[['Billing', route('admin.billing.overview')], ['Invoices', null]]" />
<h1 class="h3">All invoices</h1>
@include('billing._filters')
@include('billing._invoice-table', ['showPatient' => true, 'showClinic' => true])
@endsection
