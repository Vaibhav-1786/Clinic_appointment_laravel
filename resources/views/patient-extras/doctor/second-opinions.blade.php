@extends('layouts.app')
@section('title', 'Second opinions')
@section('content')
<h1 class="h3">Second-opinion requests</h1>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if ($requests->isEmpty())<p class="text-body-secondary">No requests addressed to you.</p>@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Requests</caption><thead><tr><th scope="col">#</th><th scope="col">Patient</th><th scope="col">Status</th><th scope="col">Sent</th><th></th></tr></thead><tbody>@foreach ($requests as $r)<tr><td>{{ $r->id }}</td><td>{{ $r->patient?->full_name }}</td><td><x-status-badge :status="$r->status" /></td><td>{{ $r->created_at?->format('d M Y') }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('doctor.second-opinions.show', $r) }}">Open</a></td></tr>@endforeach</tbody></table></div>{{ $requests->links() }}@endif
@endsection
