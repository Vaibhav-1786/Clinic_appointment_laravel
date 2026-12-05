@extends('layouts.app')
@section('title', 'Second opinion')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Second-opinion requests</h1><a class="btn btn-primary" href="{{ route('patient.second-opinions.create') }}">New request</a></div>
<x-disclaimer text="A second opinion is a doctor's review of records you choose to share. It is not an emergency consultation. In an emergency contact your local emergency services." />
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if ($requests->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-people fs-1" aria-hidden="true"></i><p class="mt-2">No requests yet.</p></div>@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Second-opinion requests</caption><thead><tr><th scope="col">#</th><th scope="col">Doctor</th><th scope="col">Status</th><th scope="col">Sent</th><th></th></tr></thead><tbody>
@foreach ($requests as $r)<tr><td>{{ $r->id }}</td><td>Dr. {{ $r->targetDoctor?->full_name }}</td><td><x-status-badge :status="$r->status" /></td><td>{{ $r->created_at?->format('d M Y') }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('patient.second-opinions.show', $r) }}">Open</a></td></tr>@endforeach
</tbody></table></div>{{ $requests->links() }}@endif
@endsection
