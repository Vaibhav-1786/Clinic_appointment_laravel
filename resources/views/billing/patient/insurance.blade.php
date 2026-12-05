@extends('layouts.app')
@section('title', 'My insurance')
@section('content')
<x-breadcrumbs :items="[['My invoices', route('patient.billing.invoices')], ['Insurance', null]]" />
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Insurance policies</h1><a class="btn btn-primary" href="{{ route('patient.insurance.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add policy</a></div>
<p class="small text-body-secondary">Policy numbers are stored encrypted and shown masked. ClinicConnect keeps these details for your clinic's billing; it does not verify coverage with insurers or submit claims.</p>
@if ($profiles->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-shield-check fs-1" aria-hidden="true"></i><p class="mt-2">No insurance policies saved.</p></div>@else
<div class="row g-3">@foreach ($profiles as $p)<div class="col-md-6"><div class="card h-100 {{ $p->is_active ? '' : 'opacity-75' }}"><div class="card-body">
    <h2 class="h5">{{ $p->provider }} @if ($p->is_primary)<span class="badge text-bg-primary">Primary</span>@endif @unless ($p->is_active)<span class="badge text-bg-secondary">Inactive</span>@endunless</h2>
    <dl class="row small mb-2"><dt class="col-5">Policy no.</dt><dd class="col-7">{{ $p->maskedPolicyNumber() }}</dd><dt class="col-5">Type</dt><dd class="col-7">{{ $p->policy_type }}</dd>
        @if ($p->valid_until)<dt class="col-5">Valid until</dt><dd class="col-7">{{ \Illuminate\Support\Carbon::parse($p->valid_until)->format('d M Y') }}</dd>@endif
        @if ($p->coverage_percent)<dt class="col-5">Coverage</dt><dd class="col-7">{{ rtrim(rtrim($p->coverage_percent, '0'), '.') }}%</dd>@endif</dl>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="{{ route('patient.insurance.edit', $p) }}">Edit</a>
        @if ($p->is_active && ! $p->is_primary)<form method="POST" action="{{ route('patient.insurance.primary', $p) }}" data-loading>@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Make primary</button></form>@endif
        <form method="POST" action="{{ route('patient.insurance.destroy', $p) }}" data-confirm="Remove this policy?" data-loading>@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form></div>
</div></div></div>@endforeach</div>@endif
@endsection
