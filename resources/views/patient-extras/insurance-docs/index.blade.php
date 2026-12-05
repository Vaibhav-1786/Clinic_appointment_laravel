@extends('layouts.app')
@section('title', 'Insurance documents')
@section('content')
<h1 class="h3">Insurance documents</h1>
<x-disclaimer text="Documents are stored privately for your records and for clinic staff who handle your billing. Uploading a document does not verify your policy with the insurer or approve any claim." />
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if ($profiles->isEmpty())<div class="alert alert-secondary">Add an insurance policy first. <a href="{{ route('patient.insurance.index') }}">Add policy</a></div>@else
<form method="POST" action="{{ route('patient.insurance-docs.store') }}" enctype="multipart/form-data" class="card card-body mb-4" style="max-width:640px" data-loading>@csrf
    <div class="mb-3"><label class="form-label" for="insurance_profile_id">Policy</label><select id="insurance_profile_id" name="insurance_profile_id" class="form-select" required>@foreach ($profiles as $p)<option value="{{ $p->id }}">{{ $p->provider }}</option>@endforeach</select></div>
    <div class="mb-3"><label class="form-label" for="doc_type">Document type</label><select id="doc_type" name="doc_type" class="form-select" required>@foreach ($types as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <x-form.input name="expires_on" label="Document expiry date (optional)" type="date" />
    <div class="mb-3"><label class="form-label" for="file">File (PDF, JPG or PNG, max 5 MB)</label><input id="file" type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" required>@error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div><button class="btn btn-primary" type="submit">Upload</button></div></form>@endif
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Insurance documents</caption><thead><tr><th scope="col">Document</th><th scope="col">Type</th><th scope="col">Version</th><th scope="col">Expires</th><th scope="col">Validity</th><th></th></tr></thead><tbody>
@forelse ($docs as $d)@php($st = \App\Services\PatientExtras\InsuranceDocumentService::status($d))<tr><td>{{ $d->original_name }}<div class="small text-body-secondary">{{ $d->created_at?->format('d M Y') }} &middot; {{ $d->insuranceProfile?->provider }}</div></td><td>{{ $types[$d->doc_type] ?? $d->doc_type }}</td><td>v{{ $d->version_number }}</td><td>{{ $d->expires_on?->format('d M Y') ?? '-' }}</td><td><x-status-badge :status="strtoupper($st)" /></td><td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('insurance-docs.download', $d) }}">Download</a>
@if ($d->is_latest)<button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#rep{{ $d->id }}">Replace</button>@endif</td></tr>
@if ($d->is_latest)<tr class="collapse" id="rep{{ $d->id }}"><td colspan="6"><form method="POST" action="{{ route('patient.insurance-docs.store') }}" enctype="multipart/form-data" class="row g-2" data-loading>@csrf<input type="hidden" name="insurance_profile_id" value="{{ $d->insurance_profile_id }}"><input type="hidden" name="doc_type" value="{{ $d->doc_type }}"><input type="hidden" name="replaces" value="{{ $d->id }}"><div class="col-md-5"><label class="visually-hidden" for="rf{{ $d->id }}">New file</label><input id="rf{{ $d->id }}" type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required></div><div class="col-md-4"><label class="visually-hidden" for="re{{ $d->id }}">Expiry</label><input id="re{{ $d->id }}" type="date" name="expires_on" class="form-control"></div><div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Replace</button></div></form></td></tr>@endif
@empty<tr><td colspan="6" class="text-center text-body-secondary py-4">No documents uploaded.</td></tr>@endforelse
</tbody></table></div>{{ $docs->links() }}
@endsection
