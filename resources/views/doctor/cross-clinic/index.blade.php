@extends('layouts.app')
@section('title', 'Shared patient history')
@section('content')
<h1 class="h3">Shared patient history from other clinics</h1>
<p class="text-body-secondary">You can open a patient's history from other clinics only while that patient has given you an active consent. Every view is recorded and visible to the patient.</p>
<div class="table-responsive" tabindex="0" role="region" aria-label="Consents shared with you"><table class="table align-middle"><caption class="visually-hidden">Active consents</caption>
<thead><tr><th scope="col">Patient</th><th scope="col">Shared categories</th><th scope="col">Valid until</th><th scope="col"></th></tr></thead><tbody>
@forelse ($consents as $c)
<tr><td>{{ $c->patient?->full_name }} <small class="text-body-secondary">{{ $c->patient?->patient_code }}</small></td>
<td>{{ implode(', ', array_map(fn ($k) => \App\Services\PatientExtras\ConsentService::CATEGORIES[$k] ?? $k, $c->categories())) }}</td>
<td>{{ $c->expires_at?->format('d M Y H:i') ?? 'Until withdrawn' }}</td>
<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('doctor.cross-clinic.show', $c) }}">Open history</a></td></tr>
@empty <tr><td colspan="4" class="text-body-secondary">No patient has shared their records with you.</td></tr>
@endforelse</tbody></table></div>
@endsection
