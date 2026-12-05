@extends('layouts.app')
@section('title', 'Consent vault')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Consent vault</h1><a class="btn btn-primary" href="{{ route('patient.consents.create') }}">Grant new consent</a></div>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<p class="text-body-secondary">Each consent covers one purpose, one recipient and specific kinds of information. Withdrawing it stops future access; the history is kept.</p>
@if ($consents->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-shield-check fs-1" aria-hidden="true"></i><p class="mt-2">You have not granted any consent.</p></div>@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Your consents</caption><thead><tr><th scope="col">Purpose</th><th scope="col">Recipient</th><th scope="col">Shares</th><th scope="col">Expires</th><th scope="col">Status</th><th></th></tr></thead><tbody>
@foreach ($consents as $c)<tr><td>{{ \App\Services\PatientExtras\ConsentService::PURPOSES[$c->purpose] ?? $c->purpose }}</td><td>Dr. {{ $c->doctor?->full_name ?? 'removed' }}</td><td class="small">{{ $c->data_categories }}</td><td>{{ $c->expires_at?->format('d M Y') ?? 'No expiry' }}</td><td><x-status-badge :status="$c->effectiveState()" /></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('patient.consents.show', $c) }}">Details</a></td></tr>@endforeach
</tbody></table></div>{{ $consents->links() }}@endif
@endsection
