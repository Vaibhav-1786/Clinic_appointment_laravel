@extends('layouts.app')
@section('title', 'Who viewed my records')
@section('content')
<h1 class="h3">Who viewed my records across clinics</h1>
<p class="text-body-secondary">Every time a doctor from another clinic opened (or was refused) your shared history. You control this in the <a href="{{ route('patient.consents.index') }}">consent vault</a>.</p>
<div class="table-responsive" tabindex="0" role="region" aria-label="Access log"><table class="table table-sm align-middle"><caption class="visually-hidden">Cross-clinic access log</caption>
<thead><tr><th scope="col">When</th><th scope="col">Doctor</th><th scope="col">From clinic</th><th scope="col">Records</th><th scope="col">Source clinic</th><th scope="col">Result</th></tr></thead><tbody>
@forelse ($logs as $l)
<tr><td class="text-nowrap">{{ $l->created_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}</td><td>Dr. {{ $l->viewerDoctor?->full_name ?? '—' }}</td><td>{{ $l->viewerClinic?->name ?? '—' }}</td><td>{{ $l->category }} ({{ $l->record_count }})</td><td>{{ $l->sourceClinic?->name ?? '—' }}</td>
<td>@if ($l->outcome === 'granted')<span class="badge text-bg-success">Viewed</span>@else<span class="badge text-bg-danger">Refused</span> <span class="small">{{ str_replace('_', ' ', (string) $l->reason) }}</span>@endif</td></tr>
@empty <tr><td colspan="6" class="text-body-secondary">No cross-clinic views yet.</td></tr>
@endforelse</tbody></table></div>
{{ $logs->links() }}
@endsection
