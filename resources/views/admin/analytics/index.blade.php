@extends('layouts.app')
@section('title', 'Analytics')
@section('content')
<h1 class="h3">Analytics</h1>
<form class="row g-2 mb-3" method="GET" action="{{ route('admin.analytics.index') }}">
    <div class="col-auto"><input class="form-control form-control-sm" type="date" name="from" value="{{ $f['from'] ?? $summary['range']['from'] }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="date" name="to" value="{{ $f['to'] ?? $summary['range']['to'] }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="number" name="clinic_id" placeholder="Clinic ID" value="{{ $f['clinic_id'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="number" name="doctor_id" placeholder="Doctor ID" value="{{ $f['doctor_id'] ?? '' }}"></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Apply</button></div>
</form>
<p class="text-body-secondary small">Range: {{ $summary['range']['from'] }} to {{ $summary['range']['to'] }}</p>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card"><div class="card-body"><h2 class="h6">Appointments</h2><p class="display-6 mb-0">{{ $summary['appointments']['total'] }}</p><p class="small text-body-secondary mb-0">Completed {{ $summary['appointments']['completed'] }} · Cancelled {{ $summary['appointments']['cancelled'] }} · No-show {{ $summary['appointments']['no_show'] }}</p></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><h2 class="h6">Patients</h2><p class="display-6 mb-0">{{ $summary['patients']['total_registered'] }}</p><p class="small text-body-secondary mb-0">New {{ $summary['patients']['new_in_range'] }} · Returning {{ $summary['patients']['returning_in_range'] }}</p></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><h2 class="h6">Active clinics</h2><p class="display-6 mb-0">{{ $summary['clinics']['active_clinics'] }}</p><p class="small text-body-secondary mb-0">Doctors {{ $summary['clinics']['active_doctors'] }} · Receptionists {{ $summary['clinics']['active_receptionists'] }}</p></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><h2 class="h6">Queue</h2><p class="display-6 mb-0">{{ $summary['queue']['total_tokens'] }}</p><p class="small text-body-secondary mb-0">Avg wait: {{ $summary['queue']['average_wait_minutes'] ?? 'n/a (insufficient timestamped data)' }} min</p></div></div></div>
</div>

<h2 class="h5">Billing</h2>
<p class="text-body-secondary small">Gross charges, recorded payments and refunds are three different figures — none is claimed to be settled bank revenue.</p>
<dl class="row">
    <dt class="col-sm-3">Gross charges (invoice totals)</dt><dd class="col-sm-9">{{ number_format($summary['billing']['gross_charges_total_amount'], 2) }}</dd>
    <dt class="col-sm-3">Recorded payments</dt><dd class="col-sm-9">{{ number_format($summary['billing']['amount_recorded_paid'], 2) }}</dd>
    <dt class="col-sm-3">Refunded</dt><dd class="col-sm-9">{{ number_format($summary['billing']['amount_refunded'], 2) }}</dd>
    <dt class="col-sm-3">Outstanding balance due</dt><dd class="col-sm-9">{{ number_format($summary['billing']['outstanding_balance_due'], 2) }}</dd>
</dl>
@endsection
