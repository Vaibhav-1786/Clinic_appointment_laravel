@extends('layouts.app')
@section('title', 'Insurance documents')
@section('content')
<h1 class="h4">Insurance documents - {{ $patient->full_name }}</h1>
<x-disclaimer text="Stored copies uploaded by the patient. They are not verified with the insurer." />
@forelse ($docs as $d)@php($st = \App\Services\PatientExtras\InsuranceDocumentService::status($d))<div class="d-flex justify-content-between align-items-center border-bottom py-2"><span>{{ $d->original_name }} <span class="small text-body-secondary">expires {{ $d->expires_on?->format('d M Y') ?? '-' }}</span></span><span><x-status-badge :status="strtoupper($st)" /> <a class="btn btn-sm btn-outline-primary" href="{{ route('insurance-docs.download', $d) }}">Download</a></span></div>@empty<p class="text-body-secondary">No documents.</p>@endforelse
@endsection
